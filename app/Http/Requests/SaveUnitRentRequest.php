<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\RialAmounts;

/** «تعیین اجاره‌بها» ِ یک واحد (۱۶/۹): فقط مبلغِ ماهانه، به ریال. */
class SaveUnitRentRequest extends BaseFormRequest
{
    use RialAmounts;

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'amount_rial' => $this->rial(),
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['amount_rial' => 'مبلغ اجاره'];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['amount_rial.multiple_of' => 'مبلغ به ریال باید مضرب ۱۰ باشد.'];
    }
}
