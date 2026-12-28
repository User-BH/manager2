<?php

namespace App\Support\Information;

use App\Support\Digits;

/**
 * شماره‌ی واحد = عدد + حرف (مرحلهٔ ۱۶ · فاز ۵؛ سندهای «واحد»: «واحد 5ب»، دو ورودیِ جدا).
 *
 * شمارشِ «چند واحدِ متمایز» و «چند نفر روی یک واحد» از همین کلید است؛ پس «۵ ب»، «5ب» و «05ب» باید یکی باشند، و «ك» و «ي» ِ
 * عربی همان «ک» و «ی».
 */
final class UnitNumber
{
    public const MAX_DIGITS = 6;

    /** «ب»، «A»، «شرقی»، «شمالی»: تا هشت حرفِ فارسی یا انگلیسی */
    public const SUFFIX = '/^[آابپتثجچحخدذرزژسشصضطظعغفقکگلمنوهیA-Za-z]{1,8}$/u';

    public static function compose(int|string $digits, ?string $suffix): string
    {
        $letters = self::suffix($suffix);

        // «5ب» ولی «2 شرقی»: واژه‌ی کامل چسبیده به عدد خوانا نیست؛ `key` هر دو شکل را یکی می‌بیند
        return ltrim((string) $digits, '0').(mb_strlen($letters) > 3 ? ' ' : '').$letters;
    }

    public static function suffix(mixed $value): string
    {
        $text = preg_replace('/[\s\x{200c}\-]+/u', '', is_string($value) ? $value : '') ?? '';

        return mb_strtoupper(strtr($text, ['ك' => 'ک', 'ي' => 'ی', 'ة' => 'ه']));
    }

    /** کلیدِ مقایسه‌ی هر شماره‌ای، حتی آن‌چه مدیر آزاد نوشته («QR-1»، «A-2») */
    public static function key(string $number): string
    {
        return ltrim(self::suffix((string) Digits::toLatin($number)), '0');
    }

    /** @return array{digits: string, suffix: string}|null null یعنی شکلش «عدد + حرف» نیست */
    public static function parse(string $number): ?array
    {
        if (preg_match('/^(\d{1,'.self::MAX_DIGITS.'})(\D{0,8})$/u', self::key($number), $m) !== 1) {
            return null;
        }

        return ['digits' => $m[1], 'suffix' => $m[2]];
    }
}
