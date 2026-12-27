<?php

namespace App\Services\Operations;

use App\Models\Complex;
use App\Models\ComplexGuard;
use App\Models\GuardShift;
use App\Support\Jalali;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Morilog\Jalali\Jalalian;

/**
 * شیفت‌های نگهبانی («جزئیات ۳»، بندِ ۱۸): از تاریخِ استخدام و الگوی روزهای هر کارت **محاسبه** می‌شوند، نه ذخیره — مثلِ نمونه‌های
 * سرویس. پس شیفت خودش روی تقویم است، ویرایشِ کارت همه‌ی روزهای بعد را عوض می‌کند و هیچ شیفتی جا نمی‌ماند.
 *
 * کارتِ پیش از این بند تا وقتی الگو ندارد با شیفت‌های دستیِ خودش (`guard_shifts`) می‌آید. همه‌ی ساعت‌ها به وقتِ تهران‌اند؛
 * پایانِ پیش از شروع (یا برابرِ آن) یعنی روزِ بعد.
 */
final class GuardRoster
{
    /** تا کی دنبالِ نوبتِ بعدی می‌گردیم: دورترین فاصله‌ی دو نوبت ۶۰ روز در میان است */
    private const HORIZON = 62;

    /**
     * شیفت‌هایی که در این بازه **شروع** می‌شوند، به ترتیبِ زمان.
     *
     * @return list<array{guard: ComplexGuard, start: CarbonImmutable, end: CarbonImmutable}>
     */
    public function between(Complex $complex, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $guards = ComplexGuard::query()->where('complex_id', $complex->id)->where('is_active', true)->whereNull('removed_at')->with('people')->get();
        $manual = GuardShift::query()->where('complex_id', $complex->id)->where('status', GuardShift::SCHEDULED)
            ->whereIn('complex_guard_id', $guards->whereNull('shift_pattern')->modelKeys())
            ->whereBetween('starts_at', [ServiceSchedule::stored($from->startOfDay()), ServiceSchedule::stored($to->endOfDay())])
            ->get()->groupBy('complex_guard_id');

        $shifts = [];
        foreach ($guards as $guard) {
            foreach ($manual[$guard->id] ?? [] as $shift) {
                $shifts[] = ['guard' => $guard, 'start' => ServiceSchedule::local($shift->starts_at), 'end' => ServiceSchedule::local($shift->ends_at)];
            }
            for ($day = $from->startOfDay(); $day->lte($to); $day = $day->addDay()) {
                if ($this->worksOn($guard, $day)) {
                    $shifts[] = ['guard' => $guard, ...$this->hours($guard, $day)];
                }
            }
        }
        usort($shifts, fn (array $a, array $b): int => [$a['start'], $a['guard']->id] <=> [$b['start'], $b['guard']->id]);

        return $shifts;
    }

    /**
     * شیفتِ همین لحظه و نوبتِ بعدیِ هر کارت.
     *
     * @return array<int, array{now: array{guard: ComplexGuard, start: CarbonImmutable, end: CarbonImmutable}|null, next: array{guard: ComplexGuard, start: CarbonImmutable, end: CarbonImmutable}|null}>
     */
    public function outlook(Complex $complex): array
    {
        $now = CarbonImmutable::now(Jalali::zone());
        $found = [];
        foreach ($this->between($complex, $now->subDay(), $now->addDays(self::HORIZON)) as $shift) {
            $row = $found[$shift['guard']->id] ?? ['now' => null, 'next' => null];
            if ($shift['start']->lte($now) && $shift['end']->gt($now)) {
                $row['now'] = $shift;
            } elseif ($shift['start']->gt($now)) {
                $row['next'] ??= $shift;
            }
            $found[$shift['guard']->id] = $row;
        }

        return $found;
    }

    public function worksOn(ComplexGuard $guard, CarbonImmutable $day): bool
    {
        $date = $day->toDateString();
        if ($guard->shift_pattern === null || $guard->employed_from === null || $guard->employed_to === null
            || $date < $guard->employed_from->toDateString() || $date > $guard->employed_to->toDateString()) {
            return false;
        }

        return match ($guard->shift_pattern) {
            'odd' => self::dayOfMonth($day) % 2 === 1,
            'even' => self::dayOfMonth($day) % 2 === 0,
            'weekdays' => in_array($day->dayOfWeek, array_map('intval', $guard->shift_weekdays ?? []), true),
            // «۳ روز در میان»: امروز سرِ کار، سه روز نه، روزِ بعدش دوباره
            'interval' => $guard->shift_start !== null && $date >= $guard->shift_start->toDateString()
                && (int) CarbonImmutable::parse($guard->shift_start->toDateString(), $day->getTimezone())->diffInDays($day->startOfDay()) % ((int) $guard->shift_gap + 1) === 0,
            default => false,
        };
    }

    /** «روزهای فرد ماه، ۰۸:۰۰ تا ۲۰:۰۰» */
    public static function label(ComplexGuard $guard): ?string
    {
        $days = match ($guard->shift_pattern) {
            'odd' => 'روزهای فرد ماه',
            'even' => 'روزهای زوج ماه',
            'weekdays' => implode('، ', array_values(array_filter(ServiceSchedule::WEEKDAYS, fn (int $day): bool => in_array($day, array_map('intval', $guard->shift_weekdays ?? []), true), ARRAY_FILTER_USE_KEY))),
            'interval' => Jalali::digits((string) $guard->shift_gap).' روز در میان، از '.Jalali::date($guard->shift_start?->toDateString()),
            default => null,
        };

        return $days === null ? null : $days.'، '.Jalali::digits($guard->shift_from.' تا '.$guard->shift_to);
    }

    /** @return array{start: CarbonImmutable, end: CarbonImmutable} */
    private function hours(ComplexGuard $guard, CarbonImmutable $day): array
    {
        $start = $day->setTimeFromTimeString((string) $guard->shift_from);
        $end = $day->setTimeFromTimeString((string) $guard->shift_to);

        return ['start' => $start, 'end' => $end->lte($start) ? $end->addDay() : $end];
    }

    private static function dayOfMonth(CarbonImmutable $day): int
    {
        return (int) Jalalian::fromCarbon(Carbon::instance($day))->getDay();
    }
}
