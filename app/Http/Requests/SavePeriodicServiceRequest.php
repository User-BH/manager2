<?php

namespace App\Http\Requests;

use App\Enums\ServiceCategory;
use App\Models\PeriodicService;
use App\Support\Jalali;
use App\Support\Phone;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** سرویسِ دوره‌ای و برنامه‌اش (۱۴/۶؛ سندِ مدیر ۱۸.۱–۱۸.۲، سندِ واحد ۶۲) — برنامه در سرور معتبر است، نه فقط در فرم. */
class SavePeriodicServiceRequest extends BaseFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'min:2', 'max:120'],
            'category' => ['required', Rule::enum(ServiceCategory::class)],
            'category_other' => ['nullable', 'string', 'max:60', 'required_if:category,'.ServiceCategory::Other->value],
            'description' => ['nullable', 'string', 'max:1000'],
            'provider_company' => ['nullable', 'string', 'max:120'],
            'contact_name' => ['nullable', 'string', 'max:120'],
            'contact_phone' => ['required', 'regex:'.Phone::CONTACT],
            // نشانیِ سایت یا هر پیوندِ دیگرِ همین سرویس؛ فقط http و https تا `javascript:` پیوند نشود
            'link' => ['nullable', 'url:http,https', 'max:500'],
            // آنچه واحدها می‌بینند («جزئیات ۳»، بندِ ۱۵)
            'visible_to_units' => ['sometimes', 'boolean'],
            'show_phone' => ['sometimes', 'boolean'],
            'show_link' => ['sometimes', 'boolean'],
            'show_company' => ['sometimes', 'boolean'],
            'show_cost' => ['sometimes', 'boolean'],
            'location' => ['nullable', 'string', 'max:120'],
            'repeat' => ['required', Rule::in(PeriodicService::REPEATS)],
            'weekdays' => ['required_if:repeat,weekly', 'nullable', 'array', 'max:7'],
            'weekdays.*' => ['integer', 'between:0,6'],
            'every_days' => ['required_if:repeat,every_days', 'nullable', 'integer', 'between:1,365'],
            'dates' => ['required_if:repeat,dates', 'nullable', 'array', 'max:'.PeriodicService::MAX_DATES],
            'dates.*' => ['date_format:Y-m-d', 'distinct'],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'start_time' => ['required', 'date_format:H:i'],
            'duration_minutes' => ['nullable', 'integer', 'between:1,1440'],
            'admin_note' => ['nullable', 'string', 'max:500'],
            'estimated_cost' => ['nullable', 'numeric', 'min:0'],
            'contract_ends_on' => ['nullable', 'date_format:Y-m-d'],
            'attachment' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:4096'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['title' => 'عنوان', 'category' => 'نوع', 'category_other' => 'نوع سرویس', 'description' => 'توضیحات', 'provider_company' => 'شرکت', 'contact_name' => 'نام مسئول', 'contact_phone' => 'شماره‌ی تماس', 'link' => 'لینک اینترنتی', 'visible_to_units' => 'نمایش به واحدها', 'show_phone' => 'نمایش شماره', 'show_link' => 'نمایش لینک', 'show_company' => 'نمایش شرکت', 'show_cost' => 'نمایش هزینه', 'location' => 'مکان', 'repeat' => 'تکرار', 'weekdays' => 'روزهای هفته', 'every_days' => 'فاصله‌ی روزها', 'dates' => 'روزهای انتخابی', 'dates.*' => 'روز انتخابی', 'start_date' => 'تاریخ شروع', 'end_date' => 'تاریخ پایان', 'start_time' => 'ساعت', 'duration_minutes' => 'مدت', 'admin_note' => 'یادداشت مدیر', 'estimated_cost' => 'هزینه‌ی برآوردی', 'contract_ends_on' => 'پایان قرارداد', 'attachment' => 'پیوست'];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['category_other.required_if' => 'نوع سرویس را بنویسید.', 'dates.required_if' => 'روزها را انتخاب کنید.', 'dates.*.distinct' => 'یک روز دو بار انتخاب شده است.'];
    }

    protected function prepareForValidation(): void
    {
        if ($this->filled('contact_phone')) {
            $this->merge(['contact_phone' => Phone::normalize((string) $this->input('contact_phone'))]);
        }
        // آغاز و پایانِ روزهای انتخابی همان اولین و آخرینِ آن‌هاست
        $dates = $this->input('dates');
        if ($this->input('repeat') === PeriodicService::DATES && is_array($dates) && $dates !== [] && array_filter($dates, 'is_string') === $dates) {
            sort($dates);
            $this->merge(['dates' => $dates, 'start_date' => $dates[0], 'end_date' => $dates[count($dates) - 1]]);
        }
        // «example.com» هم پیوند است
        $link = trim((string) $this->input('link'));
        if ($link !== '' && ! preg_match('/^[a-z][a-z0-9+.-]*:/i', $link)) {
            $this->merge(['link' => 'https://'.$link]);
        }
    }

    /** @return array<int, callable> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            // ماهانه روی روزی که هر ماهِ شمسی دارد
            if ($validator->errors()->isEmpty() && $this->input('repeat') === PeriodicService::MONTHLY && (int) Jalali::date((string) $this->input('start_date'), 'j') > 29) {
                $validator->errors()->add('start_date', 'برای تکرار ماهانه روزی تا ۲۹ ماه شمسی انتخاب کنید.');
            }
        }];
    }

    /** @return array<string, mixed> ستون‌های برنامه؛ فیلدهای بی‌ربط به تکرارِ انتخابی پاک می‌شوند */
    public function fields(): array
    {
        $data = $this->safe()->except(['attachment']);

        return [
            ...$data,
            'category_other' => $data['category'] === ServiceCategory::Other->value ? $data['category_other'] : null,
            'weekdays' => $data['repeat'] === PeriodicService::WEEKLY ? array_values(array_map('intval', $data['weekdays'] ?? [])) : null,
            'every_days' => $data['repeat'] === PeriodicService::EVERY_DAYS ? $data['every_days'] : null,
            'dates' => $data['repeat'] === PeriodicService::DATES ? $data['dates'] : null,
        ];
    }
}
