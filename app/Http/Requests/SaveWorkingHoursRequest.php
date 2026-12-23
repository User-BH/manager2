<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\HasWeekSchedule;
use Illuminate\Validation\Validator;

/** ساعاتِ کاریِ مجتمع در آیین‌نامه (۱۶/۱۰). */
class SaveWorkingHoursRequest extends BaseFormRequest
{
    use HasWeekSchedule;

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [...$this->weekRules('days'), 'note' => ['nullable', 'string', 'max:500']];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['days' => 'روزهای کاری', 'days.*.from' => 'ساعتِ شروع', 'days.*.to' => 'ساعتِ پایان', 'note' => 'توضیح'];
    }

    /** @return array<int, callable> */
    public function after(): array
    {
        return [fn (Validator $validator) => $this->checkWeek($validator, 'days')];
    }

    /** @return array<int, array{from: string, to: string}> */
    public function days(): array
    {
        return $this->week('days');
    }
}
