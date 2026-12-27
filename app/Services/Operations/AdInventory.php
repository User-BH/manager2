<?php

namespace App\Services\Operations;

use App\Models\AdBooking;
use App\Models\AdSpace;
use App\Support\Jalali;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * ظرفیتِ فضاهای تبلیغاتی («جزئیات ۳»، بندِ ۱۹): در یک روز چند تبلیغ همزمان روی یک فضاست، کِی جای خالی دارد و چند درصدش فروخته
 * شده. دو قراردادی که روز یا ساعتِ نمایششان جداست هم‌زمان نیستند و از یک جا استفاده می‌کنند.
 */
final class AdInventory
{
    /** قرارداد در این روز (میلادی) نمایش دارد؟ قراردادِ لغوشده تا روزِ لغوش نمایش داشته است. */
    public static function showsOn(AdBooking $booking, string $date): bool
    {
        return $booking->starts_on->toDateString() <= $date && self::lastDay($booking) >= $date
            && ($booking->show_weekdays === null || in_array(CarbonImmutable::parse($date)->dayOfWeek, $booking->show_weekdays, true));
    }

    /** آخرین روزی که واقعاً نمایش داشته یا دارد */
    public static function lastDay(AdBooking $booking): string
    {
        $end = $booking->ends_on->toDateString();
        if ($booking->cancelled_at === null) {
            return $end;
        }

        return min($end, $booking->cancelled_at->copy()->setTimezone(Jalali::zone())->subDay()->toDateString());
    }

    /**
     * بیشترین شمارِ تبلیغِ همزمان در یک روز.
     *
     * @param  Collection<int, AdBooking>  $bookings
     */
    public static function used(Collection $bookings, string $date): int
    {
        $shown = $bookings->filter(fn (AdBooking $b) => self::showsOn($b, $date));

        // بیشینه همیشه در لحظه‌ی شروعِ یکی از آن‌هاست
        return (int) $shown->map(fn (AdBooking $at) => $shown->filter(fn (AdBooking $b) => self::from($b) <= self::from($at) && self::to($b) > self::from($at))->count())->max();
    }

    /**
     * نخستین روزی که با این قراردادها از ظرفیت می‌گذرد، در بازه‌ی خودِ `$booking`.
     *
     * @param  Collection<int, AdBooking>  $others
     */
    public static function overflow(AdBooking $booking, Collection $others, int $capacity): ?string
    {
        $near = $others->filter(fn (AdBooking $b) => self::meets($booking, $b));
        if ($near->count() < $capacity) {
            return null;
        }
        $from = max($booking->starts_on->toDateString(), (string) $near->min(fn (AdBooking $b) => $b->starts_on->toDateString()));
        $to = min($booking->ends_on->toDateString(), (string) $near->max(fn (AdBooking $b) => $b->ends_on->toDateString()));
        for ($day = CarbonImmutable::parse($from); $day->toDateString() <= $to; $day = $day->addDay()) {
            $date = $day->toDateString();
            if (self::showsOn($booking, $date) && self::used($near->concat([$booking]), $date) > $capacity) {
                return $date;
            }
        }

        return null;
    }

    /**
     * جای خالیِ یک فضا از امروز: پرشده‌ی امروز، نخستین روزِ آزاد و درصدِ فروخته‌ی سی روزِ پیش رو.
     *
     * @param  Collection<int, AdBooking>  $live
     * @return array{usedToday: int, freeFrom: string|null, sold30: int, freeDays30: int}
     */
    public static function outlook(AdSpace $space, Collection $live): array
    {
        $today = ServiceSchedule::today();
        $usedToday = $sold = 0;
        $freeFrom = null;
        // یک سالِ پیش رو؛ پس از آخرین قرارداد همیشه جا هست
        for ($i = 0; $i < 366 && ($i < 30 || $freeFrom === null); $i++) {
            $date = $today->addDays($i)->toDateString();
            $used = min($space->capacity, self::used($live, $date));
            $usedToday = $i === 0 ? $used : $usedToday;
            $sold += $i < 30 ? $used : 0;
            if ($used < $space->capacity) {
                $freeFrom ??= $date;
            }
        }
        $all = 30 * $space->capacity;

        return ['usedToday' => $usedToday, 'freeFrom' => $freeFrom, 'sold30' => (int) round($sold * 100 / $all), 'freeDays30' => $all - $sold];
    }

    /** بهای یک روزِ یک جا: تعرفه‌ی روزانه، یا یک‌سی‌ام ِ ماهانه */
    public static function dailyRate(AdSpace $space): ?int
    {
        return $space->daily_rial ?? ($space->monthly_rial === null ? null : intdiv($space->monthly_rial, 30));
    }

    private static function meets(AdBooking $a, AdBooking $b): bool
    {
        return $a->starts_on->toDateString() <= $b->ends_on->toDateString() && $b->starts_on->toDateString() <= $a->ends_on->toDateString()
            && ($a->show_weekdays === null || $b->show_weekdays === null || array_intersect($a->show_weekdays, $b->show_weekdays) !== [])
            && self::from($a) < self::to($b) && self::from($b) < self::to($a);
    }

    private static function from(AdBooking $booking): string
    {
        return $booking->show_from ?? '00:00';
    }

    private static function to(AdBooking $booking): string
    {
        return $booking->show_to ?? '24:00';
    }
}
