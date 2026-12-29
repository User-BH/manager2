<?php

namespace App\Support;

class Phone
{
    /** شماره‌ی تماسِ کاری پس از `normalize`: موبایلِ ایرانی، تلفنِ ثابت با کدِ شهر، یا ثابتِ هشت‌رقمیِ بی کد («جزئیات ۵»، بندِ ۶) */
    public const CONTACT = '/^(?:09\d{9}|0[1-8]\d{9}|[1-9]\d{7})$/';

    /**
     * Normalise an Iranian mobile number to the canonical 09xxxxxxxxx form.
     * Accepts Persian/Arabic digits, spaces, +98 / 0098 / 98 prefixes.
     * Returns the cleaned string (best effort) so validation can judge it.
     */
    public static function normalize(?string $raw): string
    {
        if ($raw === null) {
            return '';
        }

        // Convert Persian (۰-۹) and Arabic (٠-٩) digits to ASCII.
        $persian = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
        $arabic = ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'];
        $raw = str_replace($persian, range(0, 9), $raw);
        $raw = str_replace($arabic, range(0, 9), $raw);

        // Keep digits only.
        $digits = preg_replace('/\D+/', '', $raw);

        // Strip country code variants to a leading 0.
        if (str_starts_with($digits, '0098')) {
            $digits = '0'.substr($digits, 4);
        } elseif (str_starts_with($digits, '98') && strlen($digits) === 12) {
            $digits = '0'.substr($digits, 2);
        } elseif (str_starts_with($digits, '9') && strlen($digits) === 10) {
            $digits = '0'.$digits;
        }

        return $digits;
    }

    /**
     * نسخه‌ی پوشیده برای نمایش به کسی که شماره را خودش نداده (ورود با نام کاربری، ۱۳/۱): ۰۹۱۲•••۰۰۰۱.
     */
    public static function mask(string $phone): string
    {
        $digits = self::normalize($phone);

        return strlen($digits) < 8 ? '•••' : substr($digits, 0, 4).'•••'.substr($digits, -4);
    }

    /** A valid Iranian mobile looks like 09 followed by 9 digits. */
    public static function isValidMobile(?string $raw): bool
    {
        return (bool) preg_match('/^09\d{9}$/', self::normalize($raw));
    }
}
