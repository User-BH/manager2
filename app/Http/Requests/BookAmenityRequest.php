<?php

namespace App\Http\Requests;

/** انتخابِ یک نوبت: روز و ساعتِ شروع؛ پایان، ظرفیت و سقف‌ها را سرور می‌داند. */
class BookAmenityRequest extends BaseFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:yesterday'],
            'time' => ['required', 'date_format:H:i'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['date' => 'روز', 'time' => 'ساعت'];
    }
}
