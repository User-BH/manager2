<?php

namespace App\Http\Requests;

/**
 * حذفِ قبض یا اجاره‌بها؛ دلیل اختیاری است («جزئیات ۲»، بندهای ۱۳ و ۱۴).
 */
class VoidBillRequest extends BaseFormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['reason' => ['nullable', 'string', 'max:255']];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['reason' => 'دلیل حذف'];
    }
}
