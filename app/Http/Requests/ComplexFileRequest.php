<?php

namespace App\Http\Requests;

use App\Services\Messenger\AttachmentPolicy;
use App\Services\Operations\ComplexFiles;
use App\Support\Jalali;
use Closure;
use Illuminate\Http\UploadedFile;

/** تصویر، ویدیو یا سندِ یک رکوردِ مجتمع با توضیح (۱۶/۱۰) — پسوند و محتوا با هم سنجیده می‌شوند. */
class ComplexFileRequest extends BaseFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'max:'.max(ComplexFiles::LIMITS), function (string $attribute, mixed $value, Closure $fail): void {
                $kind = $value instanceof UploadedFile ? AttachmentPolicy::kindOf($value) : null;
                $limit = ComplexFiles::LIMITS[$kind ?? ''] ?? null;
                if ($limit === null) {
                    $fail('این نوعِ فایل پذیرفته نیست؛ تصویر، ویدیو، PDF یا سندِ آفیس بفرستید.');
                } elseif ($value instanceof UploadedFile && $value->getSize() > $limit * 1024) {
                    $fail('حجمِ این فایل بیش از '.Jalali::digits((string) intdiv($limit, 1024)).' مگابایت است.');
                }
            }],
            'description' => ['nullable', 'string', 'max:255'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['file' => 'فایل', 'description' => 'توضیح'];
    }
}
