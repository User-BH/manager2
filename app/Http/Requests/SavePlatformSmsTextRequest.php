<?php

namespace App\Http\Requests;

/** متنِ آماده‌ی پیامکِ عمومی (۱۴/۸، د-۸). */
class SavePlatformSmsTextRequest extends BaseFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'min:2', 'max:120'],
            'body' => ['required', 'string', 'min:5', 'max:700'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['title' => 'عنوان', 'body' => 'متن'];
    }
}
