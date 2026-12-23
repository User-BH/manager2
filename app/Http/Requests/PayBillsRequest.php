<?php

namespace App\Http\Requests;

/** پرداختِ یکجای چند صورت‌حساب (۱۶/۸). مالکیتِ هر قبض را `BillPolicy::pay` می‌سنجد؛ مبلغ از کلاینت خوانده نمی‌شود. */
class PayBillsRequest extends BaseFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'bill_ids' => ['required', 'array', 'min:1', 'max:50'],
            'bill_ids.*' => ['integer', 'distinct'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['bill_ids' => 'صورت‌حساب‌ها', 'bill_ids.*' => 'صورت‌حساب'];
    }
}
