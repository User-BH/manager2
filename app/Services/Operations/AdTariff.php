<?php

namespace App\Services\Operations;

use App\Models\AdSpace;
use App\Support\Jalali;
use Carbon\CarbonImmutable;
use Morilog\Jalali\CalendarUtils;

/**
 * تعرفه‌ی یک جا از فضای تبلیغاتی («جزئیات ۶»، بندِ ۱). یک قیمت هست: «قیمت هر جا برای چند روز». روزانه، ماهانه و مبلغِ قرارداد همه از
 * همان حساب می‌شوند، پس ۱۵ میلیون برای ۳۰ روز یعنی ماهی دقیقاً ۱۵ میلیون.
 */
final class AdTariff
{
    /** ماه در تعرفه ۳۰ روز است؛ ماهِ شمسیِ ۳۱روزه گران‌تر نمی‌شود */
    public const MONTH = 30;

    /** بهای چند روزِ یک جا، گرد به ده ریال */
    public static function for(AdSpace $space, int $days): ?int
    {
        return $space->price_rial === null || ! $space->period_days ? null : self::share($space->price_rial, $days, $space->period_days);
    }

    /**
     * مبلغِ یک قرارداد: ماه‌های کاملِ شمسی هر کدام ۳۰ روز، و روزهای مانده تا سقفِ یک ماه. بازه‌ای درست به اندازه‌ی مدتِ قیمت، خودِ قیمت است.
     * همین حساب در مرورگر هم هست (`quote` در adParts.tsx).
     */
    public static function amount(AdSpace $space, string $startsOn, string $endsOn): ?int
    {
        $days = (int) CarbonImmutable::parse($startsOn)->diffInDays(CarbonImmutable::parse($endsOn)) + 1;
        if ($days < 1) {
            return null;
        }
        if ($days === $space->period_days) {
            return $space->price_rial;
        }
        $months = 0;
        while (self::addMonths($startsOn, $months + 1) <= CarbonImmutable::parse($endsOn)->addDay()->toDateString()) {
            $months++;
        }
        $rest = (int) CarbonImmutable::parse($months === 0 ? $startsOn : self::addMonths($startsOn, $months))->diffInDays(CarbonImmutable::parse($endsOn)) + 1;

        return self::for($space, $months * self::MONTH + min(self::MONTH, max(0, $rest)));
    }

    private static function share(int $price, int $days, int $period): int
    {
        return (int) round($price * $days / $period / 10) * 10;
    }

    /** همان روز در چند ماهِ شمسیِ بعد؛ روزی که آن ماه ندارد آخرین روزش می‌شود */
    private static function addMonths(string $iso, int $months): string
    {
        [$gy, $gm, $gd] = array_map('intval', explode('-', $iso));
        [$year, $month, $day] = CalendarUtils::toJalali($gy, $gm, $gd);
        [$year, $month] = array_map('intval', explode('-', Jalali::shiftPeriod(sprintf('%04d-%02d', $year, $month), $months)));
        $last = $month <= 6 ? 31 : ($month < 12 || CalendarUtils::isLeapJalaliYear($year) ? 30 : 29);

        return vsprintf('%04d-%02d-%02d', CalendarUtils::toGregorian($year, $month, min($day, $last)));
    }
}
