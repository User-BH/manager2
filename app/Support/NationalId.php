<?php

namespace App\Support;

use Closure;

/**
 * کدِ ملیِ ایران با رقمِ کنترلی — همتای `isValidNationalId` در `validation.ts` (مرحلهٔ ۱۶ · فاز ۴).
 *
 * تا پیش از این سرور فقط «۱۰ رقم» را می‌سنجید و رقمِ کنترلی را به مرورگر می‌سپرد؛ درخواستِ مستقیمِ API هر عددی را
 * می‌پذیرفت، در حالی که از این فاز کدِ ملی شرطِ بازشدنِ داشبورد است.
 */
final class NationalId
{
    public static function isValid(mixed $value): bool
    {
        if (! is_string($value) || preg_match('/^\d{10}$/', $value) !== 1 || preg_match('/^(\d)\1{9}$/', $value) === 1) {
            return false;
        }

        $sum = 0;
        for ($i = 0; $i < 9; $i++) {
            $sum += (int) $value[$i] * (10 - $i);
        }
        $remainder = $sum % 11;

        return (int) $value[9] === ($remainder < 2 ? $remainder : 11 - $remainder);
    }

    public static function rule(): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail): void {
            if (! self::isValid($value)) {
                $fail('کد ملی معتبر نیست.');
            }
        };
    }
}
