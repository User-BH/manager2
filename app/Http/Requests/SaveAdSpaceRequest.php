<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\RialAmounts;
use App\Models\AdSpace;
use Illuminate\Validation\Rule;

/** فضای تبلیغاتی (۱۶/۱۱). رزرو فرمِ خودش را دارد (`SaveAdBookingRequest`). */
class SaveAdSpaceRequest extends BaseFormRequest
{
    use RialAmounts;

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'kind' => ['sometimes', 'string', Rule::in(array_keys(AdSpace::KINDS))],
            'code' => ['nullable', 'string', 'max:20'],
            'location' => ['nullable', 'string', 'max:150'],
            'floor' => ['nullable', 'string', 'max:60'],
            'width_cm' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'height_cm' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'is_lit' => ['sometimes', 'boolean'],
            'capacity' => ['sometimes', 'integer', 'min:1', 'max:50'],
            'description' => ['nullable', 'string', 'max:3000'],
            'daily_rial' => $this->rial(),
            'monthly_rial' => $this->rial(),
            'is_active' => ['required', 'boolean'],
            // چند جا از همین ظرفیت مالِ واحدهای مجتمع است؛ بقیه مالِ بیرون
            'unit_places' => ['sometimes', 'integer', 'min:0', 'lte:capacity'],
            'price_rial' => [...$this->rial(), Rule::requiredIf($this->integer('unit_places') > 0)],
            'period_days' => ['nullable', 'integer', 'between:1,730', Rule::requiredIf($this->integer('unit_places') > 0)],
            'unit_limit' => ['sometimes', 'integer', 'between:1,50'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['name' => 'نام فضا', 'kind' => 'نوع فضا', 'code' => 'کد فضا', 'location' => 'محل قرارگیری', 'floor' => 'طبقه', 'width_cm' => 'عرض', 'height_cm' => 'ارتفاع', 'is_lit' => 'نور', 'capacity' => 'ظرفیت',
            'daily_rial' => 'تعرفه‌ی روزانه', 'description' => 'توضیحات', 'monthly_rial' => 'تعرفه‌ی ماهانه', 'is_active' => 'وضعیت',
            'unit_places' => 'جاهای واحدها', 'price_rial' => 'قیمت هر جا', 'period_days' => 'مدت نمایش', 'unit_limit' => 'سقف هر واحد'];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['*.multiple_of' => 'مبلغ به ریال باید مضرب ۱۰ باشد.', 'unit_places.lte' => 'جاهای واحدها از تعداد کل جاها بیشتر است.', 'price_rial.required' => 'قیمت هر جا را بنویسید.', 'period_days.required' => 'بنویسید تبلیغ چند روز می‌ماند.'];
    }
}
