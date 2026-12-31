<?php

namespace App\Http\Requests;

use App\Services\Platform\PlatformAudience;
use Illuminate\Validation\Rule;

/** کمپینِ پیامکِ عمومی (۱۴/۸؛ سندِ سوپر ادمین ۳۴–۳۵، د-۸): تعدادِ تأییدشده باید با شمارشِ همان لحظه یکی باشد. */
class SendPlatformSmsRequest extends BaseFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'message' => ['required', 'string', 'min:5', 'max:700'],
            'audience' => ['required', Rule::in(PlatformAudience::VALUES)],
            'complex_id' => ['nullable', 'required_if:audience,complex,manager', 'integer', 'exists:complexes,id'],
            'scheduled_at' => ['nullable', 'date', 'after:now'],
            'confirm_count' => ['required', 'integer', 'min:1'],
            'not_promotional' => ['accepted'],
            'client_key' => ['nullable', 'string', 'max:64'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['message' => 'متن', 'audience' => 'مخاطب', 'complex_id' => 'مجتمع', 'scheduled_at' => 'زمان ارسال', 'confirm_count' => 'تعداد تأییدشده', 'not_promotional' => 'تأیید غیر تبلیغاتی بودن', 'client_key' => 'کلید درخواست'];
    }
}
