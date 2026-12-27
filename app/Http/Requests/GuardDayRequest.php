<?php

namespace App\Http\Requests;

/** «شیفت‌های امروز و آینده»: نگهبان‌های یک روز («جزئیات ۳»، بندِ ۱۸)؛ بی تاریخ یعنی امروز. */
class GuardDayRequest extends BaseFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['date' => ['nullable', 'date_format:Y-m-d', 'after:2000-01-01', 'before:2100-01-01']];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['date' => 'تاریخ'];
    }
}
