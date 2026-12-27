<?php

namespace App\Support;

/** مبلغ به حروف برای فاکتور و رسید؛ فقط عددِ صحیحِ نامنفی. */
final class PersianWords
{
    private const ONES = ['', 'یک', 'دو', 'سه', 'چهار', 'پنج', 'شش', 'هفت', 'هشت', 'نه', 'ده', 'یازده', 'دوازده', 'سیزده', 'چهارده', 'پانزده', 'شانزده', 'هفده', 'هجده', 'نوزده'];

    private const TENS = [2 => 'بیست', 'سی', 'چهل', 'پنجاه', 'شصت', 'هفتاد', 'هشتاد', 'نود'];

    private const HUNDREDS = ['', 'صد', 'دویست', 'سیصد', 'چهارصد', 'پانصد', 'ششصد', 'هفتصد', 'هشتصد', 'نهصد'];

    private const SCALES = ['', 'هزار', 'میلیون', 'میلیارد', 'هزار میلیارد', 'میلیون میلیارد'];

    public static function of(int $number): string
    {
        if ($number === 0) {
            return 'صفر';
        }

        $parts = [];
        for ($scale = 0; $number > 0; $scale++, $number = intdiv($number, 1000)) {
            $group = $number % 1000;
            if ($group > 0) {
                // «هزار»، نه «یک هزار»
                $parts[] = $scale === 1 && $group === 1 ? 'هزار' : trim(self::group($group).' '.self::SCALES[$scale]);
            }
        }

        return implode(' و ', array_reverse($parts));
    }

    private static function group(int $n): string
    {
        $words = [self::HUNDREDS[intdiv($n, 100)]];
        $n %= 100;
        if ($n >= 20) {
            array_push($words, self::TENS[intdiv($n, 10)], self::ONES[$n % 10]);
        } else {
            $words[] = self::ONES[$n];
        }

        return implode(' و ', array_filter($words));
    }
}
