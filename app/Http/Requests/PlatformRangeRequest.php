<?php

namespace App\Http\Requests;

/** بازه‌ی نمای کلی و گزارش (۱۴/۹؛ سند ۶). */
class PlatformRangeRequest extends BaseFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'range' => ['nullable', 'in:today,7d,30d,month,year,custom'],
            'from' => ['nullable', 'required_if:range,custom', 'date_format:Y-m-d'],
            'to' => ['nullable', 'required_if:range,custom', 'date_format:Y-m-d', 'after_or_equal:from'],
            'format' => ['nullable', 'in:xlsx,pdf'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['range' => 'بازه', 'from' => 'از تاریخ', 'to' => 'تا تاریخ', 'format' => 'قالب'];
    }
}
