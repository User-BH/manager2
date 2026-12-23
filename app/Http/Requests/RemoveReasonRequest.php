<?php

namespace App\Http\Requests;

/** دلیلِ حذفِ یک ردیفِ مالی؛ خودِ ردیف با همین دلیل در تاریخچه می‌ماند. */
class RemoveReasonRequest extends BaseFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'min:3', 'max:255']];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['reason' => 'دلیل'];
    }
}
