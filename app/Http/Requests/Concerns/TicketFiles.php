<?php

namespace App\Http\Requests\Concerns;

use App\Rules\SafeFile;
use Illuminate\Http\UploadedFile;

/** فایل‌های یک پیامِ تیکت: `attachments[]`؛ تبی که با نسخه‌ی قبلی باز مانده هنوز تک‌فایلِ `attachment` می‌فرستد */
trait TicketFiles
{
    /** @return array<string, mixed> */
    protected function fileRules(): array
    {
        return [
            'attachments' => ['nullable', 'array', 'max:'.SafeFile::MAX_FILES],
            'attachments.*' => ['file', new SafeFile],
            'attachment' => ['nullable', 'file', new SafeFile],
        ];
    }

    /** @return list<UploadedFile> */
    public function files(): array
    {
        return array_values(array_filter([...(array) $this->file('attachments', []), $this->file('attachment')]));
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['attachments.max' => 'هر پیام حداکثر ۵ فایل می‌گیرد.', 'body.required_without_all' => 'متن پیام را بنویسید یا فایل بگذارید.'];
    }
}
