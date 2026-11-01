<?php

namespace App\Http\Requests;

/**
 * تأیید یا ردِ برداشتِ مدیرِ فرعی (۱۴/۳؛ د-۳) — رد دلیل می‌خواهد.
 */
class DecideFundEntryRequest extends BaseFormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'approve' => ['required', 'boolean'],
            'note' => ['required_if:approve,false', 'nullable', 'string', 'min:3', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['approve' => 'تصمیم', 'note' => 'دلیلِ رد'];
    }
}
