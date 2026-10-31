<?php

namespace App\Support;

/**
 * شماره‌ی شبا (IBAN ِ ایران) — قالب و رقمِ کنترلِ ISO 13616 (۲۰۲۶-۱۰-۳۱، تسهیمِ وجوه).
 *
 * شبا مقصدِ واقعیِ پولِ ساکنان است؛ یک رقمِ جابه‌جا یعنی پولی که به حسابِ دیگری می‌رود یا در بانک برگشت می‌خورد. پس
 * رقمِ کنترل (mod 97) سمتِ سرور سنجیده می‌شود، نه فقط طول. این اثباتِ «مالِ همین مدیر بودن» نیست — آن کارِ استعلامِ
 * بانکی است که بعداً اضافه می‌شود.
 */
final class Iban
{
    /** «IR» + ۲۴ رقم؛ فاصله، خط تیره و رقمِ فارسی پذیرفته و یکدست می‌شوند. */
    public static function normalize(?string $value): string
    {
        $value = strtoupper(Digits::toLatin((string) $value));
        $value = (string) preg_replace('/[\s\-]/u', '', $value);

        // کاربرِ ایرانی اغلب فقط ۲۴ رقم را می‌نویسد
        return preg_match('/^\d{24}$/', $value) === 1 ? 'IR'.$value : $value;
    }

    public static function valid(?string $value): bool
    {
        $iban = self::normalize($value);

        if (preg_match('/^IR\d{24}$/', $iban) !== 1) {
            return false;
        }

        // ISO 13616: چهار نویسه‌ی اول به آخر، حرف‌ها به عدد (A=10 … Z=35)، باقی‌مانده‌ی تقسیم بر ۹۷ باید ۱ باشد
        $rearranged = substr($iban, 4).substr($iban, 0, 4);
        $numeric = '';
        foreach (str_split($rearranged) as $char) {
            $numeric .= ctype_alpha($char) ? (string) (ord($char) - 55) : $char;
        }

        $remainder = 0;
        foreach (str_split($numeric, 7) as $chunk) {
            $remainder = (int) ($remainder.$chunk) % 97;
        }

        return $remainder === 1;
    }

    /** نمایشِ پوشیده برای گزارش‌ها و پاسخ‌های غیرِ مالک: «IR12 **** **** 3456» */
    public static function masked(string $iban): string
    {
        return substr($iban, 0, 4).' **** **** '.substr($iban, -4);
    }
}
