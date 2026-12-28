<?php

namespace App\Http\Requests;

use App\Rules\DocumentFile;
use Illuminate\Http\UploadedFile;

/** پیوست‌های اطلاعیه («جزئیات ۴»، بندِ ۱۲): تا سه فایل، نوع از محتوا. */
class AnnouncementFilesRequest extends BaseFormRequest
{
    public const MAX_FILES = 3;

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'files' => ['required', 'array', 'min:1', 'max:'.self::MAX_FILES],
            'files.*' => ['required', new DocumentFile],
        ];
    }

    /** @return list<UploadedFile> */
    public function uploads(): array
    {
        return array_values(array_filter((array) $this->file('files'), fn ($f) => $f instanceof UploadedFile));
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['files.max' => 'هر اطلاعیه حداکثر سه فایل دارد.'];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['files' => 'فایل‌ها'];
    }
}
