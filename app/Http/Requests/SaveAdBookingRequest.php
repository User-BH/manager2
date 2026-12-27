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
            'contract_no' => ['nullable', 'string', 'max:40'],
            'contact_name' => ['nullable', 'string', 'max:120'],
            'contact_phone' => ['required', 'regex:/^\d{3,15}$/'],
            'amount_rial' => $this->rial(),
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on', $this->withinFiveYears(...)],
            // هر روز یا روزهای برگزیده‌ی هفته، و تمام‌روز یا یک بازه‌ی ساعت
            'show_weekdays' => ['nullable', 'array', 'min:1', 'max:7'],
            'show_weekdays.*' => ['integer', 'between:0,6', 'distinct'],
            'show_from' => ['nullable', 'date_format:H:i', 'required_with:show_to'],
            'show_to' => ['nullable', 'date_format:H:i', 'required_with:show_from', 'after:show_from'],
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['brand' => 'نام برند', 'contract_no' => 'شماره‌ی قرارداد', 'show_weekdays' => 'روزهای نمایش', 'show_from' => 'شروع نمایش', 'show_to' => 'پایان نمایش', 'contact_name' => 'نام رابط', 'contact_phone' => 'شماره تماس', 'amount_rial' => 'مبلغ', 'starts_on' => 'تاریخ شروع', 'ends_on' => 'تاریخ پایان', 'note' => 'توضیحات'];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['*.multiple_of' => 'مبلغ به ریال باید مضرب ۱۰ باشد.', 'show_to.after' => 'پایان نمایش باید بعد از شروع آن باشد.', 'ends_on.after_or_equal' => 'تاریخ پایان نباید قبل از شروع باشد.'];
    }

    /** سنجشِ ظرفیت روز به روز است؛ قراردادِ بی‌انتها آن را سنگین می‌کند و تاریخش هم به احتمالِ زیاد اشتباه است */
    private function withinFiveYears(string $attribute, mixed $value, \Closure $fail): void
    {
        $start = strtotime((string) $this->input('starts_on'));
        if ($start !== false && strtotime((string) $value) > strtotime('+5 years', $start)) {
            $fail('مدت قرارداد بیشتر از پنج سال نمی‌شود.');
        }
    }
}
