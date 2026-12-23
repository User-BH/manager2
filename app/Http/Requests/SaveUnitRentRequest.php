<?php

namespace App\Http\Requests;

use App\Models\Complex;

/** «تعیین اجاره‌بها» ِ یک واحد (۱۶/۹): مبلغ به ریال و مدتِ اجاره. */
class SaveUnitRentRequest extends BaseFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $complex = $this->currentComplex();

        return [
            'amount_rial' => ['nullable', 'integer', 'min:10000', 'max:1000000000000',
                // مجتمعِ تومانی قبضِ کسری ندارد
                ...($complex instanceof Complex && $complex->currency !== 'rial' ? ['multiple_of:10'] : [])],
            'starts_on' => ['nullable', 'date_format:Y-m-d'],
            'ends_on' => ['nullable', 'date_format:Y-m-d', ...($this->filled('starts_on') ? ['after:starts_on'] : [])],
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['amount_rial' => 'مبلغ اجاره', 'starts_on' => 'شروع اجاره', 'ends_on' => 'پایان اجاره', 'note' => 'توضیحات'];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['amount_rial.multiple_of' => 'مبلغ به ریال باید مضربِ ۱۰ باشد.', 'ends_on.after' => 'پایان اجاره باید پس از شروع آن باشد.'];
    }
}
