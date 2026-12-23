<?php

namespace App\Services\Dashboard;

use App\Enums\IncidentStatus;
use App\Models\Complex;
use App\Models\GuardShift;
use App\Models\Incident;
use App\Models\User;
use App\Services\Finance\FundLedger;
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
        protected readonly FundLedger $ledger,
        protected readonly OperationsDesk $desk,
        protected readonly ServiceSchedule $schedule,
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
     * حادثه‌ها فقط از مرزِ دیدنِ `OperationsDesk::visible`؛ حادثه‌ی خصوصیِ واحدِ دیگر این‌جا شمرده هم نمی‌شود.
     *
     * @return array<string, mixed>
     */
    protected function incidentsCard(Complex $complex, User $user, bool $manager): array
    {
        $counts = $this->desk->visible($complex, $user)->reorder()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $of = fn (IncidentStatus $s) => (int) ($counts[$s->value] ?? 0);

        $lines = [
            ['label' => $manager ? 'جدید' : 'ثبت‌شده', 'value' => $this->count($of(IncidentStatus::Registered)), 'to' => '/incidents?status='.IncidentStatus::Registered->value],
            ['label' => 'در حال بررسی', 'value' => $this->count($of(IncidentStatus::UnderReview)), 'to' => '/incidents?status='.IncidentStatus::UnderReview->value],
            ['label' => 'حل‌شده', 'value' => $this->count($of(IncidentStatus::Resolved)), 'to' => '/incidents?status='.IncidentStatus::Resolved->value],
        ];
        $latest = $this->desk->visible($complex, $user)->latest('id')->limit(2)->get();

        return $this->card('incidents', 'خسارات و حوادث', '/incidents', $lines, $latest->map(fn (Incident $i) => [
            'title' => $i->title,
            'meta' => $i->status->label(),
            'to' => '/incidents/'.$i->id,
        ])->all());
    }

    /**
     * @param  array{in: array<string, mixed>|null, out: array<string, mixed>|null}  $moves
     * @return list<array{title: string, meta: string}>
     */
    protected function fundItems(array $moves, Complex $complex, bool $detailed): array
    {
        $items = [];
        foreach (['in' => 'آخرین ورودی', 'out' => 'آخرین خروجی'] as $key => $title) {
            $line = $moves[$key];
            if ($line !== null) {
                $items[] = [
                    'title' => $title.': '.$this->money($complex, (float) $line['amount']),
                    'meta' => ($detailed ? (string) $line['label'] : self::publicKind((string) $line['kind'])).' · '.Jalali::date($line['at']),
                ];
            }
        }

        return $items;
    }

    /** برچسبِ عمومیِ ردیفِ صندوق: شماره‌ی واحدِ پرداخت‌کننده و دلیلِ دستیِ مدیر به ساکن نمی‌رسد */
    private static function publicKind(string $kind): string
    {
        return match ($kind) {
            'payment' => 'پرداختِ قبض',
            'income' => 'درآمد',
            'expense' => 'هزینه',
            'refund' => 'بازپرداخت',
            default => 'ردیفِ صندوق',
        };
    }
}
