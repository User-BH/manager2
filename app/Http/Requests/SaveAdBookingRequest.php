<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\RialAmounts;
use App\Support\Phone;

/** رزروِ فضای تبلیغاتی (۱۶/۱۱): برند، تماس، مبلغ و بازه. روی‌هم‌افتادن را `AdSpaceDesk` زیرِ قفل می‌سنجد. */
class SaveAdBookingRequest extends BaseFormRequest
{
    use RialAmounts;

    protected function prepareForValidation(): void
    {
        foreach (['brand', 'contact_name'] as $field) {
            if (is_string($this->input($field))) {
                $this->merge([$field => strtr($this->input($field), ['ي' => 'ی', 'ى' => 'ی', 'ك' => 'ک'])]);
            }
        }
        if ($this->filled('contact_phone')) {
            $this->merge(['contact_phone' => Phone::normalize((string) $this->input('contact_phone'))]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'brand' => ['required', 'string', 'min:2', 'max:120'],
            'contact_name' => ['nullable', 'string', 'max:120'],
            'contact_phone' => ['required', 'regex:/^\d{3,15}$/'],
            'amount_rial' => $this->rial(),
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['brand' => 'نام برند', 'contact_name' => 'نام رابط', 'contact_phone' => 'شماره تماس', 'amount_rial' => 'مبلغ', 'starts_on' => 'تاریخ شروع', 'ends_on' => 'تاریخ پایان', 'note' => 'توضیحات'];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['*.multiple_of' => 'مبلغ به ریال باید مضربِ ۱۰ باشد.', 'ends_on.after_or_equal' => 'تاریخ پایان نباید پیش از شروع باشد.'];
    }
}
