<?php

namespace App\Http\Requests;

use App\Services\Messenger\ThreadCleanup;

/** حذفِ چند پیامِ انتخاب‌شده از یک گفت‌وگو («جزئیات ۶»، بندِ ۲)؛ حقِ حذفِ هر کدام را `MessageActions` می‌سنجد. */
class DeleteMessagesRequest extends BaseFormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'message_ids' => ['required', 'array', 'min:1', 'max:'.ThreadCleanup::MAX_SELECTED],
            'message_ids.*' => ['integer', 'min:1', 'distinct'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['message_ids' => 'پیام‌های انتخابی'];
    }
}
