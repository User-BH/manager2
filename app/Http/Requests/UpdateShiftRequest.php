<?php

namespace App\Http\Requests;

/** تغییرِ یک شیفت (۱۴/۶؛ سندِ واحد ۶۸). */
class UpdateShiftRequest extends BaseFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'date' => ['required', 'date_format:Y-m-d'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'different:start_time'],
            'post' => ['nullable', 'string', 'max:120'],
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['date' => 'تاریخ', 'start_time' => 'ساعتِ شروع', 'end_time' => 'ساعتِ پایان', 'post' => 'پست', 'note' => 'توضیح'];
    }
}
