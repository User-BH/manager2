<?php

namespace App\Http\Requests;

use Carbon\CarbonImmutable;
use Illuminate\Validation\Validator;

/** برنامه‌ی شیفتِ یک بازه (۱۴/۶؛ سندِ مدیر ۱۹.۲) — حداکثر ۶۲ روز؛ پایانِ پیش از شروع یعنی شیفتِ شب. */
class PlanShiftsRequest extends BaseFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'weekdays' => ['nullable', 'array', 'max:7'],
            'weekdays.*' => ['integer', 'between:0,6'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'different:start_time'],
            'post' => ['nullable', 'string', 'max:120'],
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }

    /** @return array<int, callable> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isEmpty() && CarbonImmutable::parse((string) $this->input('from'))->diffInDays(CarbonImmutable::parse((string) $this->input('to'))) > 62) {
                $validator->errors()->add('to', 'بازه‌ی برنامه حداکثر ۶۲ روز است.');
            }
        }];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['from' => 'از تاریخ', 'to' => 'تا تاریخ', 'weekdays' => 'روزهای هفته', 'start_time' => 'ساعتِ شروع', 'end_time' => 'ساعتِ پایان', 'post' => 'پست', 'note' => 'توضیح'];
    }
}
