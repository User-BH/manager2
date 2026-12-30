<?php

namespace App\Services\Assistant\Understanding;

use App\Services\Assistant\Dashboard\Words;
use App\Services\Operations\ServiceSchedule;
use App\Support\Digits;
use App\Support\Jalali;

/**
 * یک خانه از ردیفِ صفحه: نوشته‌ای که به کاربر نشان داده می‌شود و مقداری که با آن مرتب، جمع و مقایسه می‌شود. `$spec` همان
 * «کلید|قالب» ِ ستون‌های `catalog.php` است.
 */
final class Values
{
    private const MONTHS = ['فروردین' => 1, 'اردیبهشت' => 2, 'خرداد' => 3, 'تیر' => 4, 'مرداد' => 5, 'شهریور' => 6, 'مهر' => 7, 'ابان' => 8, 'اذر' => 9, 'دی' => 10, 'بهمن' => 11, 'اسفند' => 12];

    /** @param  array<string, mixed>  $row */
    public static function show(array $row, string $spec, int $length = 200): ?string
    {
        [$key, $format] = [...explode('|', $spec, 2), 'text'];
        $value = data_get($row, $key);
        if ($value === null || $value === '' || $value === []) {
            return null;
        }

        $text = match ($format) {
            'money' => Jalali::money($value).' ریال',
            // عددی که صفحه خودش نوشته: «۵۰۰,۰۰۰»
            'rial' => Jalali::digits((string) $value).' ریال',
            'count' => Jalali::digits(is_numeric($value) ? number_format((float) $value) : (string) $value),
            'area' => Jalali::digits((string) $value).' متر',
            'floor' => match (true) {
                (int) $value === 0 => 'همکف',
                (int) $value < 0 => 'منفی '.Jalali::digits((string) abs((int) $value)),
                default => Jalali::digits((string) $value),
            },
            'percent' => Jalali::digits((string) $value).'٪',
            'bool' => $value ? 'بله' : 'خیر',
            'hours' => self::hours((array) $value),
            'active' => $value ? 'فعال است' : 'فعال نیست',
            'date' => Jalali::dateTime((string) $value),
            'day' => Jalali::longDate((string) $value),
            'names' => Jalali::digits(implode('، ', array_map(fn (mixed $v): string => is_array($v) ? (string) ($v['label'] ?? $v['name'] ?? '') : (string) $v, (array) $value))),
            'phones' => implode('، ', array_filter(array_map(fn (mixed $v): string => is_array($v) && filled($v['phone'] ?? null) ? $v['name'].' '.Jalali::digits($v['phone']) : '', (array) $value))),
            // نشانیِ اینترنتی با رقمِ لاتین می‌ماند
            default => is_scalar($value) ? (preg_match('#^https?://#', (string) $value) === 1 ? (string) $value : Jalali::digits((string) $value)) : '',
        };
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));

        return $text === '' ? null : (mb_strlen($text) > $length ? mb_substr($text, 0, $length - 1).'…' : $text);
    }

    /**
     * ساعت‌های هفته، روزهای هم‌ساعت با هم: «هر روز ۰۸:۰۰ تا ۲۲:۰۰».
     *
     * @param  array<int|string, mixed>  $week
     */
    private static function hours(array $week): string
    {
        $groups = [];
        foreach ($week as $day => $slots) {
            $said = implode(' و ', array_map(fn (array $slot): string => ($slot['from'] ?? '').' تا '.($slot['to'] ?? ''), array_values(array_filter((array) $slots, is_array(...)))));
            if ($said !== '') {
                $groups[$said][] = ServiceSchedule::WEEKDAYS[(int) $day] ?? '';
            }
        }

        return Jalali::digits(implode('؛ ', array_map(fn (string $said, array $days): string => (count($days) === 7 ? 'هر روز' : implode('، ', $days)).' '.$said, array_keys($groups), $groups)));
    }

    /** @param  array<string, mixed>  $row */
    public static function number(array $row, string $spec): ?float
    {
        $value = data_get($row, explode('|', $spec)[0]);
        if (is_string($value)) {
            $value = str_replace([',', '٬', '٫'], ['', '', '.'], (string) Digits::toLatin($value));
        }

        return is_numeric($value) ? (float) $value : null;
    }

    /**
     * تاریخِ قابلِ مقایسه: «۱۴۰۵/۱۰/۰۸ ۱۲:۳۰»، «پنج‌شنبه ۱۰ دی ۱۴۰۵»، «2026-12-31» و «1405-10» همه به شکلِ «1405/10/08 12:30».
     *
     * @param  array<string, mixed>  $row
     */
    public static function moment(array $row, string $spec): ?string
    {
        $value = data_get($row, explode('|', $spec)[0]);
        if (! is_scalar($value) || $value === '' || is_bool($value)) {
            return null;
        }
        $text = Words::letters((string) $value);
        if (preg_match('/^(1[34]\d{2}) (\d{1,2})(?: (\d{1,2}))?(?: (\d{1,2}:\d{2}))?/', $text, $m) === 1) {
            return trim(sprintf('%s/%02d/%02d %s', $m[1], $m[2], $m[3] ?? 1, $m[4] ?? ''));
        }
        if (preg_match('/^2\d{3}-\d{2}-\d{2}/', (string) $value) === 1) {
            return (string) Digits::toLatin(Jalali::date((string) $value, preg_match('/\d{2}:\d{2}/', (string) $value) === 1 ? 'Y/m/d H:i' : 'Y/m/d'));
        }
        if (preg_match('/(\d{1,2}) ('.implode('|', array_keys(self::MONTHS)).') (1[34]\d{2})/u', $text, $m) === 1) {
            return sprintf('%s/%02d/%02d', $m[3], self::MONTHS[$m[2]], $m[1]);
        }
        if (preg_match('/('.implode('|', array_keys(self::MONTHS)).') (1[34]\d{2})/u', $text, $m) === 1) {
            return sprintf('%s/%02d/01', $m[2], self::MONTHS[$m[1]]);
        }

        return null;
    }
}
