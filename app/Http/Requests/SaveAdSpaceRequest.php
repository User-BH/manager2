<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\RialAmounts;

/** فضای تبلیغاتی (۱۶/۱۱). رزرو فرمِ خودش را دارد (`SaveAdBookingRequest`). */
class SaveAdSpaceRequest extends BaseFormRequest
{
    use RialAmounts;

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'location' => ['nullable', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:3000'],
            'monthly_rial' => $this->rial(),
            'is_active' => ['required', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['name' => 'نام فضا', 'location' => 'محل قرارگیری', 'description' => 'توضیحات', 'monthly_rial' => 'تعرفه‌ی ماهانه', 'is_active' => 'وضعیت'];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['*.multiple_of' => 'مبلغ به ریال باید مضربِ ۱۰ باشد.'];
    }
}
