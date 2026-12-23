<?php

namespace App\Support;

/**
 * ایمیلِ ورود — یک قاعده برای ثبت، ورود و سقفِ نرخ (مرحلهٔ ۱۶ · فاز ۴؛ همتای `EMAIL_PATTERN` در `validation.ts`).
 *
 * همیشه حروفِ کوچک و بی فاصله ذخیره و مقایسه می‌شود؛ بی این، `Ali@x.ir` و `ali@x.ir` دو حساب می‌شدند و کلیدِ سقفِ نرخ با
 * عوض‌کردنِ بزرگیِ یک حرف دور می‌خورد.
 */
final class EmailAddress
{
    public const PATTERN = '/^[a-z0-9._%+\-]+@[a-z0-9\-]+(\.[a-z0-9\-]+)*\.[a-z]{2,}$/';

    public const MAX = 190;

    public static function normalize(mixed $value): mixed
    {
        return is_string($value) ? strtolower(trim(Digits::toLatin($value))) : $value;
    }

    /** برای لاگ و اعلان: `al***@example.com` — نشانیِ کامل هرگز در حسابرسی نمی‌نشیند */
    public static function mask(string $email): string
    {
        [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');

        return substr($local, 0, 2).'***@'.$domain;
    }

    /** @return list<string> */
    public static function rules(): array
    {
        return ['required', 'string', 'max:'.self::MAX, 'email:rfc', 'regex:'.self::PATTERN];
    }
}
