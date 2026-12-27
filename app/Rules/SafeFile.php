<?php

namespace App\Rules;

use App\Services\Security\FileInspector;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;

/** فایلِ گفت‌وگوی تیکت («جزئیات ۳»، بندِ ۵): اندازه، نوع، و بازرسیِ درونِ فایل (`FileInspector`). */
final class SafeFile implements ValidationRule
{
    /** هر پیام */
    public const MAX_FILES = 5;

    public const MAX_KB = 4096;

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $value instanceof UploadedFile || ! $value->isValid()) {
            $fail('فایل کامل نرسید؛ دوباره بفرستید.');

            return;
        }
        // اندازه پیش از خواندنِ محتوا
        $problem = $value->getSize() > self::MAX_KB * 1024 ? 'حجم هر فایل حداکثر ۴ مگابایت است.' : FileInspector::problem($value);
        if ($problem !== null) {
            $fail('«'.str_replace(['<', '>', ':'], '', $value->getClientOriginalName()).'»: '.$problem);
        }
    }
}
