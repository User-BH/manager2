<?php

namespace App\Http\Requests;

/** لغوِ رزرو؛ دلیل اختیاری است و وقتی مدیر لغو می‌کند به رزروکننده می‌رسد. */
class CancelBookingRequest extends BaseFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['reason' => ['nullable', 'string', 'max:200']];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['reason' => 'دلیل'];
    }
}
