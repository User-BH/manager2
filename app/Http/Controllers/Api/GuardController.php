<?php

namespace App\Http\Controllers\Api;

use App\Enums\ManagerPermission;
use App\Http\Controllers\Controller;
use App\Http\Requests\GuardDayRequest;
use App\Http\Requests\RateServiceRequest;
use App\Http\Requests\SaveGuardRequest;
use App\Models\ComplexGuard;
use App\Models\GuardPerson;
use App\Models\GuardRating;
use App\Services\Operations\GuardRoster;
use App\Services\Operations\OperationsDesk;
use App\Services\Operations\ServiceSchedule;
use App\Support\Audit;
use App\Support\Jalali;
use App\Support\Uploads;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * نگهبانی (۱۴/۶؛ سندِ مدیر ۱۹، سندِ واحد ۶۶–۷۰؛ «جزئیات ۳»، بندِ ۱۸). دیدن برای هر عضو: کارت‌های فعال با همه‌ی جزئیات، نوبتِ بعدی و
 * اینکه الان شیفت است یا نه؛ شماره‌ی هر نفر فقط اگر مدیر برای ساکنان باز گذاشته. شیفت‌ها از برنامه‌ی کارت محاسبه می‌شوند
 * (`GuardRoster`) و فقط با ویرایشِ همان کارت عوض می‌شوند.
 */
class GuardController extends Controller
{
    public function __construct(private readonly OperationsDesk $desk, private readonly GuardRoster $roster) {}

    public function index(Request $request): JsonResponse
    {
        $complex = $this->requireComplex();
        $manage = $this->desk->canManage($complex, $request->user(), ManagerPermission::Guards);

        $guards = ComplexGuard::query()->where('complex_id', $complex->id)
            ->whereNull('removed_at')->when(! $manage, fn ($q) => $q->where('is_active', true))
            ->with('people')->withAvg('ratings', 'score')->withCount('ratings')
            ->orderByDesc('is_active')->orderBy('name')->limit(200)->get();
        $outlook = $this->roster->outlook($complex);
        $mine = GuardRating::query()->where('user_id', $request->user()->id)->where('period', Jalali::currentPeriod())
            ->whereIn('complex_guard_id', $guards->modelKeys())->pluck('score', 'complex_guard_id');

        return response()->json([
            'guards' => $guards->map(fn (ComplexGuard $g) => [
                'id' => $g->id,
                'name' => $g->name,
                'people' => $this->people($g, $manage),
                'company' => $g->company,
                'title' => $g->title,
                'note' => $g->note,
                'isActive' => $g->is_active,
                'employedFrom' => $g->employed_from?->toDateString(),
                'employedTo' => $g->employed_to?->toDateString(),
                'employment' => $g->employed_from && $g->employed_to ? 'از '.Jalali::longDate($g->employed_from).' تا '.Jalali::longDate($g->employed_to) : null,
                'shiftPattern' => $g->shift_pattern,
                'shiftWeekdays' => $g->shift_weekdays,
                'shiftStart' => $g->shift_start?->toDateString(),
                'shiftGap' => $g->shift_gap,
                'shiftFrom' => $g->shift_from,
                'shiftTo' => $g->shift_to,
                'shiftLabel' => GuardRoster::label($g),
                'onShiftUntil' => isset($outlook[$g->id]['now']) ? self::moment($outlook[$g->id]['now']['end']) : null,
                'next' => isset($outlook[$g->id]['next']) ? self::shift($outlook[$g->id]['next']) : null,
                'ratingAverage' => $g->getAttribute('ratings_avg_score') !== null ? round((float) $g->getAttribute('ratings_avg_score'), 1) : null,
                'ratingPercent' => $g->getAttribute('ratings_avg_score') !== null ? (int) round((float) $g->getAttribute('ratings_avg_score') * 20) : null,
                'ratingCount' => (int) $g->getAttribute('ratings_count'),
                'myScore' => $mine[$g->id] ?? null,
            ])->values(),
            'can' => ['manage' => $manage, 'rate' => in_array($request->user()->role->value, ['owner', 'tenant'], true), 'report' => in_array($request->user()->role->value, ['owner', 'tenant'], true)],
        ]);
    }

    /** نگهبان‌های یک روز؛ فقط دیدن */
    public function day(GuardDayRequest $request): JsonResponse
    {
        $complex = $this->requireComplex();
        $manage = $this->desk->canManage($complex, $request->user(), ManagerPermission::Guards);
        $date = $request->validated('date');
        $day = $date === null ? ServiceSchedule::today() : CarbonImmutable::parse($date, Jalali::zone());

        return response()->json([
            'date' => $day->toDateString(),
            'dateLabel' => Jalali::longDate($day->toDateString()),
            'shifts' => array_map(fn (array $shift): array => [
                'guardId' => $shift['guard']->id,
                'people' => $this->people($shift['guard'], $manage),
                'title' => $shift['guard']->title,
                'note' => $shift['guard']->note,
                ...self::shift($shift),
            ], $this->roster->between($complex, $day, $day)),
        ]);
    }

    public function store(SaveGuardRequest $request): JsonResponse
    {
        $complex = $this->requireComplex();
        $guard = new ComplexGuard([...$request->card(), 'created_by' => $request->user()->id]);
        DB::transaction(function () use ($guard, $complex, $request): void {
            $guard->forceFill(['complex_id' => $complex->id])->save();
            $this->desk->saveGuardPeople($guard, $request->people());
            $this->desk->log($complex, 'guard', $guard->id, $request->user(), 'ثبت نگهبان');
        });
        Audit::log('guard.created', 'ثبت نگهبان', $guard);

        return response()->json(['message' => 'نگهبانی ثبت شد و شیفت‌هایش روی تقویم می‌نشیند.', 'id' => $guard->id], 201);
    }

    public function update(SaveGuardRequest $request, ComplexGuard $guard): JsonResponse
    {
        $complex = $this->requireComplex();
        $before = GuardRoster::label($guard);
        DB::transaction(function () use ($guard, $complex, $request, $before): void {
            // برنامه‌ی تازه جای شیفت‌های دستیِ پیشین می‌نشیند؛ گذشته می‌ماند
            if ($guard->shift_pattern === null) {
                $this->desk->cancelShiftsAhead($guard, 'برنامه‌ی تازه‌ی نگهبانی');
            }
            $guard->update($request->card());
            $this->desk->saveGuardPeople($guard, $request->people());
            $changed = $before !== null && $before !== GuardRoster::label($guard);
            $this->desk->log($complex, 'guard', $guard->id, $request->user(), $changed ? 'تغییر برنامه‌ی شیفت' : 'ویرایش نگهبان', $changed ? 'قبل از این: '.$before : null);
        });
        Audit::log('guard.updated', 'ویرایش نگهبان', $guard);

        return response()->json(['message' => 'نگهبانی به‌روز شد.']);
    }

    /** غیرفعال‌سازی به‌جای حذف؛ تا فعال شدنِ دوباره شیفتی ندارد */
    public function active(Request $request, ComplexGuard $guard): JsonResponse
    {
        $active = $request->boolean('active');
        $guard->forceFill(['is_active' => $active, 'deactivated_at' => $active ? null : now()])->save();
        $this->desk->log($this->requireComplex(), 'guard', $guard->id, $request->user(), $active ? 'فعال‌شدن' : 'غیرفعال‌شدن');

        return response()->json(['message' => $active ? 'نگهبان فعال شد.' : 'نگهبان غیرفعال شد و تا فعال شدن دوباره شیفتی ندارد.']);
    }

    /** حذف (۱۶/۱۰): از فهرست و دفترچه‌ی تلفن می‌رود و شیفت‌های پیشِ رویش لغو می‌شوند؛ گذشته و امتیازها می‌مانند */
    public function destroy(Request $request, ComplexGuard $guard): JsonResponse
    {
        $complex = $this->requireComplex();
        $this->desk->removeGuard($complex, $guard, $request->user());
        Audit::log('guard.removed', 'حذف نگهبان', $guard);

        return response()->json(['message' => 'نگهبانی حذف شد و شیفتی روی تقویم ندارد.']);
    }

    /** امتیازِ این ماه؛ همان قاعده‌ی سرویس: یک ردیف برای هر حساب، ثبتِ دوباره همان را عوض می‌کند */
    public function rate(RateServiceRequest $request, ComplexGuard $guard): JsonResponse
    {
        abort_unless($guard->is_active, 422, 'این نگهبان دیگر فعال نیست.');

        $rating = GuardRating::query()->firstOrNew(['complex_guard_id' => $guard->id, 'user_id' => $request->user()->id, 'period' => Jalali::currentPeriod()]);
        $rating->fill($request->validated());
        $rating->forceFill(['complex_id' => $guard->complex_id])->save();

        return response()->json(['message' => 'امتیاز شما ثبت شد.']);
    }

    /** امتیازها با نام و نظر، و تاریخچه — فقط مدیر */
    public function details(ComplexGuard $guard): JsonResponse
    {
        return response()->json([
            'ratings' => GuardRating::query()->where('complex_guard_id', $guard->id)->with('user:id,name')->latest('id')->limit(50)->get()
                ->map(fn (GuardRating $r) => ['id' => $r->id, 'name' => $r->user?->name, 'score' => $r->score, 'comment' => $r->comment, 'period' => Jalali::periodLabel($r->period)])->values(),
            'history' => $this->desk->history('guard', $guard->id, true),
        ]);
    }

    public function photo(GuardPerson $guardPerson): Response
    {
        abort_if($guardPerson->photo_path === null, 404);

        return Uploads::serveAttachment($guardPerson->photo_path, 'image');
    }

    /** @return list<array<string, mixed>> نفراتِ کارت؛ شماره‌ی بسته برای ساکن اصلاً در پاسخ نیست */
    private function people(ComplexGuard $guard, bool $manage): array
    {
        return $guard->people->map(fn (GuardPerson $p): array => [
            'id' => $p->id,
            'name' => $p->name,
            'phone' => $manage || $p->show_phone ? $p->phone : null,
            'photoUrl' => $p->photo_path ? '/api/v1/guard-people/'.$p->id.'/photo?v='.substr(md5($p->photo_path), 0, 8) : null,
            ...($manage ? ['showPhone' => $p->show_phone] : []),
        ])->values()->all();
    }

    /**
     * @param  array{guard: ComplexGuard, start: CarbonImmutable, end: CarbonImmutable}  $shift
     * @return array{date: string, dateLabel: string, startTime: string, endTime: string, endsNextDay: bool, isNow: bool}
     */
    private static function shift(array $shift): array
    {
        $now = CarbonImmutable::now(Jalali::zone());

        return [
            'date' => $shift['start']->toDateString(),
            'dateLabel' => Jalali::longDate($shift['start']->toDateString()),
            'startTime' => $shift['start']->format('H:i'),
            'endTime' => $shift['end']->format('H:i'),
            'endsNextDay' => ! $shift['end']->isSameDay($shift['start']),
            'isNow' => $shift['start']->lte($now) && $shift['end']->gt($now),
        ];
    }

    private static function moment(CarbonImmutable $at): string
    {
        return $at->isSameDay(CarbonImmutable::now(Jalali::zone())) ? $at->format('H:i') : 'فردا '.$at->format('H:i');
    }
}
