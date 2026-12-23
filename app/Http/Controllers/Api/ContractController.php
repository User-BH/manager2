<?php

namespace App\Http\Controllers\Api;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\DescribeFileRequest;
use App\Http\Requests\SaveContractTermsRequest;
use App\Http\Requests\SaveFolderRequest;
use App\Http\Requests\ShelfFileRequest;
use App\Models\ComplexMembership;
use App\Models\ContractTerm;
use App\Models\Unit;
use App\Models\User;
use App\Services\Documents\ContractDesk;
use App\Services\Documents\ContractShelves;
use App\Services\Operations\ComplexFiles;
use App\Support\Audit;
use App\Support\Jalali;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use stdClass;
use Symfony\Component\HttpFoundation\Response;

/**
 * قراردادها (۱۶/۱۱؛ «تجاری - مدیر» و «تجاری - واحد»، مدیریت ۲) — فقط تجاری و پلنِ پیشرفته.
 *
 * جدولِ افراد و مبالغ با مدیرِ اصلی است. پوشه و فایلِ هر سه قفسه یک مسیر دارد و مجوزش را `ContractShelves::open` در هر درخواست، از جمله
 * دانلود، می‌سنجد؛ فایل نشانیِ عمومی ندارد.
 */
class ContractController extends Controller
{
    public function __construct(private readonly ContractDesk $contracts, private readonly ContractShelves $shelves) {}

    /** جدولِ افراد با جست‌وجوی نام، موبایل و شماره‌ی واحد */
    public function people(Request $request): JsonResponse
    {
        $complex = $this->requireComplex();
        $term = $request->query('q');
        $page = $this->contracts->people($complex, is_string($term) ? mb_substr($term, 0, 60) : '');
        $rents = ContractTerm::query()->where('complex_id', $complex->id)->whereIn('user_id', array_map(fn (stdClass $r) => $r->id, $page->items()))
            ->whereNotNull('rent_rial')->get(['user_id', 'rent_rial'])->groupBy('user_id');

        return response()->json([
            'data' => array_map(fn (stdClass $r): array => [
                'id' => (int) $r->id,
                'name' => $r->name,
                'phone' => $r->phone,
                'unit' => $r->unit_number !== null ? 'واحد '.Jalali::digits((string) $r->unit_number) : null,
                'relation' => UserRole::from((string) $r->role)->label(),
                'ended' => $r->status === ComplexMembership::ENDED,
                'rentRial' => isset($rents[$r->id]) ? (int) $rents[$r->id]->sum('rent_rial') : null,
            ], $page->items()),
            'meta' => ['currentPage' => $page->currentPage(), 'lastPage' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    /** یک نفر با مبالغِ قراردادِ هر واحدش */
    public function person(int $person): JsonResponse
    {
        $complex = $this->requireComplex();
        $user = $this->member($person);
        $terms = ContractTerm::query()->where('complex_id', $complex->id)->where('user_id', $user->id)->get()->keyBy(fn (ContractTerm $t) => $t->unit_id ?? 0);

        return response()->json([
            'person' => ['id' => $user->id, 'name' => $user->name, 'phone' => $user->phone],
            'units' => array_map(fn (array $unit): array => [...$unit, 'terms' => $this->terms($terms->get($unit['unitId'] ?? 0))], $this->contracts->units($complex, $user)),
        ]);
    }

    public function saveTerms(SaveContractTermsRequest $request, int $person): JsonResponse
    {
        $complex = $this->requireComplex();
        $user = $this->member($person);
        $unitId = $request->validated('unit_id') !== null ? (int) $request->validated('unit_id') : null;
        if (! in_array($unitId, array_column($this->contracts->units($complex, $user), 'unitId'), true)) {
            throw ValidationException::withMessages(['unit_id' => 'این واحد مالِ همین نفر نیست.']);
        }
        $unit = $unitId !== null ? Unit::query()->where('complex_id', $complex->id)->findOrFail($unitId) : null;
        $fed = $this->contracts->save($complex, $user, $unit, $request->terms(), $request->user());

        return response()->json(['message' => $fed ? 'مبالغِ قرارداد ثبت شد و جدولِ اجاره‌بهای واحد '.Jalali::digits($unit->unit_number ?? '').' هم به‌روز شد.' : 'مبالغِ قرارداد ثبت شد.']);
    }

    public function shelf(Request $request, string $shelf): JsonResponse
    {
        $complex = $this->requireComplex();
        $open = $this->shelves->open($complex, $request->user(), $shelf);
        $folder = $request->integer('folder');

        return response()->json($this->shelves->listing($complex, $open, $folder > 0 ? $folder : null, '/api/v1/contracts/shelves/'.$shelf.'/files'));
    }

    public function createFolder(SaveFolderRequest $request, string $shelf): JsonResponse
    {
        $complex = $this->requireComplex();
        $parent = $request->validated('parent_id');
        $folder = $this->shelves->createFolder($complex, $this->shelves->open($complex, $request->user(), $shelf), $request->validated('name'), $parent !== null ? (int) $parent : null, $request->user());

        return response()->json(['message' => 'پوشه ساخته شد.', 'id' => $folder->id], 201);
    }

    public function renameFolder(SaveFolderRequest $request, string $shelf, int $folder): JsonResponse
    {
        $complex = $this->requireComplex();
        $this->shelves->renameFolder($complex, $this->shelves->open($complex, $request->user(), $shelf), $folder, $request->validated('name'));

        return response()->json(['message' => 'نامِ پوشه عوض شد.']);
    }

    public function removeFolder(Request $request, string $shelf, int $folder): JsonResponse
    {
        $complex = $this->requireComplex();
        $open = $this->shelves->open($complex, $request->user(), $shelf);
        $files = $this->shelves->removeFolder($complex, $open, $folder);
        $this->audit($open, 'contract.folder.removed', 'حذفِ پوشه‌ی قراردادها', ['folder' => $folder, 'files' => $files]);

        return response()->json(['message' => $files > 0 ? 'پوشه و '.Jalali::digits((string) $files).' فایلِ درونش حذف شد.' : 'پوشه حذف شد.']);
    }

    public function addFile(ShelfFileRequest $request, string $shelf): JsonResponse
    {
        $complex = $this->requireComplex();
        $folder = $request->validated('folder_id');
        $file = $this->shelves->addFile($complex, $this->shelves->open($complex, $request->user(), $shelf), $folder !== null ? (int) $folder : null, $request->file('file'), $request->validated('description'), $request->user());

        return response()->json(['message' => 'فایل اضافه شد.', 'id' => $file->id], 201);
    }

    public function describeFile(DescribeFileRequest $request, string $shelf, int $file): JsonResponse
    {
        $complex = $this->requireComplex();
        $this->shelves->file($complex, $this->shelves->open($complex, $request->user(), $shelf), $file)->forceFill(['description' => $request->validated('description')])->save();

        return response()->json(['message' => 'توضیح ذخیره شد.']);
    }

    public function removeFile(Request $request, string $shelf, int $file): JsonResponse
    {
        $complex = $this->requireComplex();
        $open = $this->shelves->open($complex, $request->user(), $shelf);
        ComplexFiles::remove($this->shelves->file($complex, $open, $file));
        $this->audit($open, 'contract.file.removed', 'حذفِ فایلِ قرارداد', ['file' => $file]);

        return response()->json(['message' => 'فایل حذف شد.']);
    }

    public function file(Request $request, string $shelf, int $file): Response
    {
        $complex = $this->requireComplex();

        return ComplexFiles::serve($this->shelves->file($complex, $this->shelves->open($complex, $request->user(), $shelf), $file));
    }

    /** مالک یا مستأجرِ همین مجتمع، رفته هم؛ بقیه «نیست» */
    private function member(int $id): User
    {
        $complex = $this->requireComplex();
        abort_unless(ComplexMembership::query()->where('complex_id', $complex->id)->where('user_id', $id)->whereIn('role', [UserRole::Owner->value, UserRole::Tenant->value])->exists(), 404);

        return User::withoutGlobalScopes()->findOrFail($id);
    }

    /**
     * لاگِ ممیزی را مدیر می‌بیند؛ کارِ واحد با پوشه‌های خصوصی‌اش در آن نمی‌آید.
     *
     * @param  array{0: string, 1: int}  $shelf
     * @param  array<string, mixed>  $details
     */
    private function audit(array $shelf, string $action, string $label, array $details): void
    {
        if ($shelf[0] !== ContractShelves::MINE) {
            Audit::log($action, $label, null, $details);
        }
    }

    /** @return array<string, mixed>|null */
    private function terms(?ContractTerm $term): ?array
    {
        return $term === null ? null : [
            'rentRial' => $term->rent_rial,
            'increaseRial' => $term->increase_rial,
            'extras' => $term->extras ?? [],
            'startsOn' => $term->starts_on?->toDateString(),
            'endsOn' => $term->ends_on?->toDateString(),
            'note' => $term->note,
            'history' => array_reverse($term->revisions ?? []),
        ];
    }
}
