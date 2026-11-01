<?php

namespace App\Http\Requests;

/**
 * ردِ هزینه‌ی مدیرِ فرعی با دلیل (۱۴/۱؛ سندِ مدیر ۱۰.۳، بندِ ۵: «نتیجه و دلیلِ تصمیم ثبت شود»).
 */
class RejectExpenseRequest extends BaseFormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'min:3', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['reason' => 'دلیلِ رد'];
    }
}
