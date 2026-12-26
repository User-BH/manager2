<?php

namespace App\Rules;

use App\Services\Messenger\AttachmentPolicy;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;

/**
 * سندِ مالی: رسیدِ پرداخت و فایلِ قبض («جزئیات ۲»، بندهای ۱۴ و ۱۶) — تصویر، PDF، ورد، اکسل و پاورپوینت. پسوند و محتوا با هم
 * سنجیده می‌شوند (`AttachmentPolicy`)؛ `mimes` ِ لاراول فایلِ آفیسِ واقعی را zip یا OLE می‌خواند و رد می‌کرد.
 */
final class DocumentFile implements ValidationRule
{
    /** هر رسید یا قبض چند فایل */
    public const MAX_FILES = 5;

    public const MAX_KB = 4096;

    /** همان `DOCUMENT_EXTENSIONS` ِ `shared/lib/upload.ts` */
    public const EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp', 'pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx'];

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $value instanceof UploadedFile || ! $value->isValid()) {
            $fail('فایل کامل نرسید؛ دوباره بفرستید.');
        } elseif (! in_array(strtolower($value->getClientOriginalExtension()), self::EXTENSIONS, true) || AttachmentPolicy::kindOf($value) === null) {
            $fail('فقط تصویر، PDF، ورد، اکسل و پاورپوینت پذیرفته می‌شود.');
        } elseif ($value->getSize() > self::MAX_KB * 1024) {
            $fail('حجم هر فایل حداکثر ۴ مگابایت است.');
        }
    }
}
