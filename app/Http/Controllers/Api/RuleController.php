<?php

namespace App\Http\Controllers\Api;

use App\Enums\ComplexType;
use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Http\Requests\ComplexFileRequest;
use App\Http\Requests\SaveRuleRequest;
use App\Http\Requests\SaveWorkingHoursRequest;
use App\Models\Complex;
use App\Models\ComplexFile;
use App\Models\RuleEntry;
use App\Services\Operations\ComplexFiles;
use App\Services\Operations\OperationsDesk;
use App\Services\Operations\ServiceSchedule;
use App\Support\Audit;
use App\Support\Jalali;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * آیین‌نامه و مقررات (۱۶/۱۰؛ سندهای مدیر و واحد). همه‌ی اعضا همان را می‌بینند که مدیرِ اصلی نوشته: قوانینِ مهم و ساعاتِ کاری
 * به‌صورتِ بیلبورد، و پست‌ها با متن، تصویر، ویدیو و PDF. نوشتن فقط با مدیرِ اصلی است.
 */
class RuleController extends Controller
{
    private const MAX_RULES = 60;

    public function __construct(private readonly OperationsDesk $desk) {}

    public function index(Request $request): JsonResponse
    {
        $complex = $this->requireComplex();
        $live = fn (string $kind) => RuleEntry::query()->where('complex_id', $complex->id)->where('kind', $kind)->whereNull('removed_at');

        $rules = $live(RuleEntry::RULE)->orderBy('id')->limit(self::MAX_RULES)->get();
        $posts = $live(RuleEntry::POST)->latest('id')->paginate(10);
        // ساعاتِ کاری فقط برای مجتمعِ تجاری است («جزئیات ۱»، بندِ ۱۱)
        $hours = $complex->type === ComplexType::Commercial ? $live(RuleEntry::HOURS)->first() : null;
        $files = ComplexFiles::of($complex, ComplexFile::RULE, [...$rules->modelKeys(), ...collect($posts->items())->pluck('id')->all()]);

        return response()->json([
            'hours' => $hours === null ? null : ['days' => $this->days($hours), 'week' => (object) ($hours->hours ?? []), 'note' => $hours->body, 'updatedAt' => Jalali::date($hours->updated_at)],
            'rules' => $rules->map(fn (RuleEntry $r) => $this->present($r, $files))->values(),
            'data' => collect($posts->items())->map(fn (RuleEntry $r) => $this->present($r, $files))->values(),
            'meta' => ['currentPage' => $posts->currentPage(), 'lastPage' => $posts->lastPage(), 'total' => $posts->total()],
            'can' => ['manage' => (bool) $request->user()?->isAdmin()],
        ]);
    }

    public function store(SaveRuleRequest $request): JsonResponse
    {
        $complex = $this->requireComplex();
        $data = $request->validated();

        $entry = DB::transaction(function () use ($complex, $data, $request): RuleEntry {
            Complex::query()->whereKey($complex->id)->lockForUpdate()->first();
            if ($data['kind'] === RuleEntry::RULE && RuleEntry::query()->where('complex_id', $complex->id)->where('kind', RuleEntry::RULE)->whereNull('removed_at')->count() >= self::MAX_RULES) {
                throw DomainException::invalid('حداکثر '.Jalali::digits((string) self::MAX_RULES).' قانون؛ قانون‌های کهنه را حذف یا در یک قانون جمع کنید.', 'rules.limit');
            }
            $entry = new RuleEntry;
            $entry->forceFill([...$data, 'complex_id' => $complex->id, 'created_by' => $request->user()->id])->save();
            $this->desk->log($complex, 'rule', $entry->id, $request->user(), 'ثبت');

            return $entry;
        }, attempts: 3);
        Audit::log('rules.created', 'ثبت در آیین‌نامه', $entry);

        return response()->json(['message' => $data['kind'] === RuleEntry::RULE ? 'قانون ثبت شد.' : 'پست منتشر شد.', 'id' => $entry->id], 201);
    }

    public function update(SaveRuleRequest $request, int $entry): JsonResponse
    {
        $complex = $this->requireComplex();
        $row = $this->find($complex, $entry);
        $before = $row->title;
        $row->forceFill($request->safe()->only(['title', 'body']))->save();
        $this->desk->log($complex, 'rule', $row->id, $request->user(), 'ویرایش', $before === $row->title ? null : 'عنوان قبلی: '.$before);
        Audit::log('rules.updated', 'ویرایش آیین‌نامه', $row);

        return response()->json(['message' => 'تغییرات ذخیره شد.']);
    }

    public function destroy(Request $request, int $entry): JsonResponse
    {
        $complex = $this->requireComplex();
        $row = $this->find($complex, $entry);
        $row->forceFill(['removed_at' => now()])->save();
        $this->desk->log($complex, 'rule', $row->id, $request->user(), 'حذف');
        Audit::log('rules.removed', 'حذف از آیین‌نامه', $row);

        return response()->json(['message' => 'حذف شد.']);
    }

    public function hours(SaveWorkingHoursRequest $request): JsonResponse
    {
        $complex = $this->requireComplex();
        if ($complex->type !== ComplexType::Commercial) {
            throw DomainException::invalid('ساعات کاری فقط برای مجتمع تجاری ثبت می‌شود.', 'rules.hours_commercial_only');
        }
        DB::transaction(function () use ($complex, $request): void {
            // یک ردیف برای هر مجتمع؛ قفل تا دو ذخیره‌ی هم‌زمان دو ردیف نسازند
            Complex::query()->whereKey($complex->id)->lockForUpdate()->first();
            $row = RuleEntry::query()->where('complex_id', $complex->id)->where('kind', RuleEntry::HOURS)->first() ?? new RuleEntry;
            $row->forceFill([
                'complex_id' => $complex->id, 'kind' => RuleEntry::HOURS, 'title' => 'ساعات کاری', 'hours' => $request->days(),
                'body' => $request->validated('note'), 'created_by' => $row->created_by ?? $request->user()->id, 'removed_at' => null,
            ])->save();
            $this->desk->log($complex, 'rule', $row->id, $request->user(), 'ذخیره‌ی ساعات کاری');
        }, attempts: 3);

        return response()->json(['message' => 'ساعات کاری ذخیره شد.']);
    }

    public function clearHours(Request $request): JsonResponse
    {
        $complex = $this->requireComplex();
        $row = RuleEntry::query()->where('complex_id', $complex->id)->where('kind', RuleEntry::HOURS)->whereNull('removed_at')->firstOrFail();
        $row->forceFill(['removed_at' => now()])->save();
        $this->desk->log($complex, 'rule', $row->id, $request->user(), 'برداشتن ساعات کاری');

        return response()->json(['message' => 'ساعات کاری برداشته شد.']);
    }

    public function addFile(ComplexFileRequest $request, int $entry): JsonResponse
    {
        $complex = $this->requireComplex();
        $row = $this->find($complex, $entry);
        if (ComplexFile::query()->where('owner_type', ComplexFile::RULE)->where('owner_id', $row->id)->whereNull('removed_at')->count() >= RuleEntry::MAX_FILES) {
            throw DomainException::invalid('هر مورد حداکثر '.Jalali::digits((string) RuleEntry::MAX_FILES).' فایل دارد. برای افزودن، یکی از فایل‌های قبلی را حذف کنید.', 'files.limit');
        }
        $file = ComplexFiles::add($complex, ComplexFile::RULE, $row->id, $request->file('file'), $request->validated('description'), $request->user());
        $this->desk->log($complex, 'rule', $row->id, $request->user(), 'افزودن فایل «'.$file->name.'»');

        return response()->json(['message' => 'فایل اضافه شد.'], 201);
    }

    public function removeFile(Request $request, int $file): JsonResponse
    {
        $complex = $this->requireComplex();
        $row = ComplexFiles::find($complex, ComplexFile::RULE, $file);
        ComplexFiles::remove($row);
        $this->desk->log($complex, 'rule', $row->owner_id, $request->user(), 'حذف فایل «'.$row->name.'»');

        return response()->json(['message' => 'فایل حذف شد.']);
    }

    /** فایلِ قانونی که هنوز منتشر است؛ حذفِ قانون فایل‌هایش را هم از دسترس می‌برد */
    public function file(int $file): Response
    {
        $complex = $this->requireComplex();
        $row = ComplexFiles::find($complex, ComplexFile::RULE, $file);
        $this->find($complex, $row->owner_id);

        return ComplexFiles::serve($row);
    }

    private function find(Complex $complex, int $id): RuleEntry
    {
        return RuleEntry::query()->where('complex_id', $complex->id)->whereIn('kind', [RuleEntry::RULE, RuleEntry::POST])->whereNull('removed_at')->findOrFail($id);
    }

    /**
     * @param  Collection<int, \Illuminate\Database\Eloquent\Collection<int, ComplexFile>>  $files
     * @return array<string, mixed>
     */
    private function present(RuleEntry $entry, Collection $files): array
    {
        return [
            'id' => $entry->id,
            'kind' => $entry->kind,
            'title' => $entry->title,
            'body' => $entry->body,
            'publishedAt' => Jalali::dateTime($entry->created_at),
            'files' => ($files[$entry->id] ?? collect())->map(fn (ComplexFile $f) => ComplexFiles::present($f, '/api/v1/rules/files'))->values(),
        ];
    }

    /** @return list<array{day: int, label: string, from: string|null, to: string|null}> هر هفت روز از شنبه؛ نبودِ ساعت یعنی تعطیل */
    private function days(RuleEntry $hours): array
    {
        return array_map(fn (int $day, string $label) => [
            'day' => $day, 'label' => $label, 'from' => $hours->hours[$day]['from'] ?? null, 'to' => $hours->hours[$day]['to'] ?? null,
        ], array_keys(ServiceSchedule::WEEKDAYS), ServiceSchedule::WEEKDAYS);
    }
}
