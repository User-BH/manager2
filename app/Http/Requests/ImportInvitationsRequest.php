<?php

namespace App\Http\Requests;

/** فایلِ شماره‌ها برای دعوت (۱۶/۶). محتوا را `PhoneSheet` می‌سنجد؛ این‌جا فقط نوع و حجم. */
class ImportInvitationsRequest extends BaseFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        // csv ِ ساده را سرور `text/plain` می‌بیند، پس پسوند هم سنجیده می‌شود
        return ['file' => ['required', 'file', 'max:2048', 'mimes:xlsx,xls,csv,txt', 'extensions:xlsx,xls,csv']];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['file' => 'فایلِ شماره‌ها'];
    }
}
