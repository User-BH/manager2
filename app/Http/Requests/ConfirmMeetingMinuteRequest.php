<?php

namespace App\Http\Requests;

/** تأییدِ یک نسخه‌ی مشخص با کدِ پیامکی (تصمیمِ د-۷، واحد ۸۱). */
class ConfirmMeetingMinuteRequest extends BaseFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'version' => ['required', 'integer', 'min:1'],
            'code' => ['required', 'string', 'digits:6'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['version' => 'نسخه', 'code' => 'کدِ تأیید'];
    }
}
