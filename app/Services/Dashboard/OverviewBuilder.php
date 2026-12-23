<?php

namespace App\Services\Dashboard;

use App\Enums\CaseKind;
use App\Enums\IncidentStatus;
use App\Models\Amenity;
use App\Models\AmenityBooking;
use App\Models\Complex;
use App\Models\GuardShift;
use App\Models\Incident;
use App\Models\User;
use App\Services\Operations\CaseDesk;
use App\Services\Operations\OperationsDesk;
use App\Services\Operations\ServiceSchedule;
use App\Support\Jalali;
use Throwable;

/**
 * پایه‌ی کارت‌های نمای کلی (۱۴/۱۱؛ سندِ مدیر ۳، سندِ واحد ۹–۱۰).
 *
 * هر کارت جدا ساخته می‌شود: خطای یک بخش به همان کارت محدود می‌ماند و هرگز صفر یا عددِ کهنه نمی‌شود (سندِ مدیر ۳.۴).
 * اعداد از همان منابعِ canonical ِ صفحه‌ی مقصد می‌آیند؛ این لایه منبعِ مالیِ مستقل نیست.
 */
abstract class OverviewBuilder
{
    public const READY = 'ready';

    public const DENIED = 'denied';

    public const PLAN = 'plan';

    public const SETUP = 'setup';

    public const FAILED = 'failed';

    public function __construct(
        protected readonly OperationsDesk $desk,
        protected readonly ServiceSchedule $schedule,
        protected readonly CaseDesk $cases,
    ) {}

    /**
     * @param  list<array{label: string, value: string, tone?: string}>  $lines
     * @param  list<array{title: string, meta?: string|null, to?: string|null}>  $items
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    protected function card(string $key, string $title, ?string $to, array $lines = [], array $items = [], array $extra = []): array
    {
        return ['key' => $key, 'title' => $title, 'state' => self::READY, 'to' => $to, 'message' => null, 'lines' => $lines, 'items' => $items, ...$extra];
    }

    /** @return array<string, mixed> */
    protected function notice(string $key, string $title, string $state, string $message, ?string $to = null): array
    {
        return $this->card($key, $title, $to, [], [], ['state' => $state, 'message' => $message]);
    }

    /** @var list<string>|null نماهایی که کاربر در «تنظیمات داشبورد» روشن گذاشته (۱۶/۵)؛ null یعنی همه */
    private ?array $only = null;

    /** @param  list<string>  $keys  بقیه اصلاً ساخته نمی‌شوند — نه کوئری، نه پاسخ */
    public function only(array $keys): static
    {
        $copy = clone $this;
        $copy->only = $keys;

        return $copy;
    }

    protected function wanted(string $key): bool
    {
        return $this->only === null || in_array($key, $this->only, true);
    }

    /**
     * @param  callable(): array<string, mixed>  $build
     * @return array<string, mixed>|null null = کاربر این نما را پنهان کرده
     */
    protected function guarded(string $key, string $title, callable $build): ?array
    {
        if (! $this->wanted($key)) {
            return null;
        }
        try {
            return $build();
        } catch (Throwable $e) {
            report($e);

            return $this->notice($key, $title, self::FAILED, 'این بخش الان بارگذاری نشد. صفحه را دوباره باز کنید.');
        }
    }

    protected function money(Complex $complex, float $amount): string
    {
        return Jalali::money($amount).' '.$complex->currencyLabel();
    }

    protected function count(int $number): string
    {
        return Jalali::digits($number);
    }

    /**
     * سرویس‌های امروز و هفت روزِ آینده، از همان تقویمِ مشترک.
     *
     * @return array<string, mixed>
     */
    protected function servicesCard(Complex $complex): array
    {
        $today = ServiceSchedule::today();
        $events = collect($this->schedule->events($complex, $today, $today->addDays(7)))->where('kind', 'service')->values();
        $todayCount = $events->where('date', $today->toDateString())->count();

        return $this->card('services', 'سرویس‌های دوره‌ای', '/services', [
            ['label' => 'امروز', 'value' => $this->count($todayCount)],
            ['label' => 'هفت روزِ آینده', 'value' => $this->count($events->count() - $todayCount)],
        ], $events->take(3)->map(fn (array $e) => [
            'title' => (string) $e['title'],
            'meta' => Jalali::date((string) $e['date']).($e['time'] ? ' · '.substr((string) $e['time'], 0, 5) : ''),
        ])->all());
    }

    /**
     * شیفتِ جاری و شیفت‌های پیشِ رو. شماره فقط اگر مدیر برای ساکنان باز گذاشته باشد (سندِ واحد ۹.۸).
     *
     * @return array<string, mixed>
     */
    protected function guardCard(Complex $complex, bool $seesPhone): array
    {
        $now = ServiceSchedule::stored(ServiceSchedule::local(now()));
        $shifts = GuardShift::query()->where('complex_id', $complex->id)->where('status', GuardShift::SCHEDULED)
            ->where('ends_at', '>=', $now)->with('guardMember:id,name,phone,show_phone')
            ->orderBy('starts_at')->limit(4)->get();
        $current = $shifts->first(fn (GuardShift $s) => $s->starts_at->lte($now));
        $guard = $current?->guardMember;
        $phone = $guard && ($seesPhone || $guard->show_phone) ? $guard->phone : null;

        return $this->card('guards', 'نگهبانی', '/guards', [
            ['label' => 'شیفتِ جاری', 'value' => $guard->name ?? 'شیفتی ثبت نشده'],
            ...($phone ? [['label' => 'تماس', 'value' => $phone]] : []),
        ], $shifts->reject(fn (GuardShift $s) => $current !== null && $s->id === $current->id)->take(2)->map(function (GuardShift $s) {
            $start = ServiceSchedule::local($s->starts_at);

            return ['title' => $s->guardMember->name ?? '—', 'meta' => Jalali::date($start->toDateString()).' · '.$start->format('H:i')];
        })->values()->all());
    }

    /**
     * خسارات یا شکایات، فقط از مرزِ دیدنِ `CaseDesk::visible`؛ موردِ خصوصیِ واحدِ دیگر این‌جا شمرده هم نمی‌شود.
     *
     * @return array<string, mixed>
     */
    protected function casesCard(CaseKind $kind, Complex $complex, User $user, bool $manager): array
    {
        $visible = $this->cases->visible($kind, $complex, $user);
        $counts = (clone $visible)->reorder()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $line = fn (string $label, IncidentStatus $s) => ['label' => $label, 'value' => $this->count((int) ($counts[$s->value] ?? 0)), 'to' => $kind->path().'/list?status='.$s->value];

        return $this->card($kind->value.'s', $kind->title(), $kind->path(), [
            $line($manager ? 'جدید' : 'ثبت‌شده', IncidentStatus::Registered),
            $line('در حال بررسی', IncidentStatus::UnderReview),
            $line('حل‌شده', IncidentStatus::Resolved),
        ], $visible->latest('id')->limit(2)->get()->map(fn (Incident $i) => [
            'title' => $i->title,
            'meta' => $i->status->label(),
            'to' => $kind->path().'/'.$i->id,
        ])->all());
    }

    /**
     * رزروِ مشاعات (۱۶/۱۰): برای مدیر رزروهای پیشِ روی همه، برای واحد رزروهای خودش.
     *
     * @return array<string, mixed>
     */
    protected function amenitiesCard(Complex $complex, User $user, bool $manager): array
    {
        $upcoming = AmenityBooking::query()->where('complex_id', $complex->id)->where('status', AmenityBooking::BOOKED)->where('starts_at', '>', now())
            ->when(! $manager, fn ($q) => $q->where('user_id', $user->id));

        return $this->card('amenities', 'رزرو مشاعات', '/amenities', [
            ['label' => 'مشاعِ قابلِ رزرو', 'value' => $this->count(Amenity::query()->where('complex_id', $complex->id)->where('is_active', true)->whereNull('removed_at')->count())],
            ['label' => $manager ? 'رزروِ پیشِ رو' : 'رزروهای شما', 'value' => $this->count((clone $upcoming)->count())],
        ], $upcoming->with(['amenity', 'user:id,name'])->orderBy('starts_at')->limit(2)->get()->map(fn (AmenityBooking $b) => [
            'title' => $b->amenity->name ?? '—',
            'meta' => implode(' · ', array_filter([$manager ? $b->user?->name : null, Jalali::dateTime($b->starts_at)])),
            'to' => $manager ? '/amenities/manage/'.$b->amenity_id : '/amenities/mine',
        ])->all());
    }
}
