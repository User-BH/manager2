<?php

namespace App\Http\Requests;

/** فرمِ «تاریخچه» ِ پرداخت‌ها (۱۶/۸): ماه و سالِ شمسی، و روز اگر خواسته شود. */
class PaymentHistoryRequest extends BaseFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'period' => ['nullable', 'string', 'regex:/^1[34]\d{2}-(0[1-9]|1[0-2])$/'],
            'day' => ['nullable', 'integer', 'min:1', 'max:31'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['period' => 'ماه', 'day' => 'روز'];
    }
}
