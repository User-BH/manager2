<?php

namespace App\Http\Requests;

/** پیام در گفت‌وگوی حادثه یا شکایت: متن، یا تگ‌های آماده‌ی مدیر، یا هر دو (۱۶/۱۰). */
class CaseMessageRequest extends BaseFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'body' => ['nullable', 'string', 'max:2000', 'required_without:tags'],
            'tags' => ['nullable', 'array', 'max:5'],
            'tags.*' => ['string', 'distinct', 'max:60'],
            'member_id' => ['nullable', 'integer'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['body' => 'متن', 'tags' => 'پاسخ‌های آماده', 'member_id' => 'گیرنده'];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['body.required_without' => 'متن را بنویسید یا یک پاسخِ آماده انتخاب کنید.'];
    }
}
