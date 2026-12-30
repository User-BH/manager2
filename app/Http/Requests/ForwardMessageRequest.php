<?php

namespace App\Http\Requests;

use App\Services\Messenger\ThreadCleanup;

/**
 * هدایتِ یک پیام به گفت‌وگوی مسیر (مرحلهٔ ۱۰ · فاز ۱۰؛ بندِ ۵۲).
 *
 * فقط شناسه‌ی پیامِ مبدأ؛ متن، پیوست و نامِ نویسنده از خودِ پیام خوانده می‌شوند، نه از درخواست. `client_id` همان
 * تکرارناپذیریِ ارسال است.
 */
class ForwardMessageRequest extends BaseFormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'message_id' => ['required_without:message_ids', 'prohibits:message_ids', 'integer', 'min:1'],
            // هدایتِ چند پیامِ انتخاب‌شده («جزئیات ۶»، بندِ ۲)
            'message_ids' => ['array', 'min:1', 'max:'.ThreadCleanup::MAX_SELECTED],
            'message_ids.*' => ['integer', 'min:1', 'distinct'],
            // در چند پیام شماره‌ی هر پیام به آن افزوده می‌شود و ستون ۴۰ نویسه است
            'client_id' => ['nullable', 'string', $this->has('message_ids') ? 'max:36' : 'max:40'],
        ];
    }
}
