<?php

namespace App\Http\Requests;

/** زمان‌بندیِ صدورِ خودکارِ اجاره‌بها (۱۶/۹). روزِ ۳۰ و ۳۱ در ماهِ کوتاه‌تر همان روزِ آخر است. */
class SaveRentScheduleRequest extends RentTermsRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            ...$this->terms(), ...$this->targets(),
            'is_active' => ['required', 'boolean'],
            'day' => ['required', 'integer', 'min:1', 'max:31'],
            'due_days' => ['required', 'integer', 'min:0', 'max:90'],
        ];
    }
}
