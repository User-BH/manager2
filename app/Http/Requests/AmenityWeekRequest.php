<?php

namespace App\Http\Requests;

/** هفته‌ای از نوبت‌ها که صفحه‌ی رزرو نشان می‌دهد؛ گذشته و دورتر از سقفِ رزرو در کنترلر به امروز می‌چسبد. */
class AmenityWeekRequest extends BaseFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['from' => ['nullable', 'date_format:Y-m-d']];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['from' => 'تاریخ'];
    }
}
