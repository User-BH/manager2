<?php

namespace App\Http\Requests\Concerns;

use Illuminate\Validation\Validator;

/**
 * «در چه روزهایی و در آن روزها در چه ساعاتی» — ساعاتِ کاریِ آیین‌نامه و برنامه‌ی مشاع (۱۶/۱۰). کلیدِ روز همان `dayOfWeek` ِ
 * Carbon است (یکشنبه ۰)؛ روزی که نیامده بسته است.
 */
trait HasWeekSchedule
{
    /** @return array<string, mixed> */
    protected function weekRules(string $field): array
    {
        return [
            $field => ['required', 'array', 'min:1', 'max:7'],
            $field.'.*' => ['array:from,to'],
            $field.'.*.from' => ['required', 'date_format:H:i'],
            $field.'.*.to' => ['required', 'date_format:H:i'],
        ];
    }

    protected function checkWeek(Validator $validator, string $field): void
    {
        foreach ((array) $this->input($field) as $day => $hours) {
            if (! in_array((string) $day, ['0', '1', '2', '3', '4', '5', '6'], true)) {
                $validator->errors()->add($field, 'روزِ هفته معتبر نیست.');
            } elseif (is_array($hours) && ($hours['to'] ?? '') <= ($hours['from'] ?? '')) {
                $validator->errors()->add($field, 'ساعتِ پایانِ هر روز باید پس از شروعش باشد.');
            }
        }
    }

    /** @return array<int, array{from: string, to: string}> */
    protected function week(string $field): array
    {
        $week = [];
        foreach ((array) $this->validated($field) as $day => $hours) {
            $week[(int) $day] = ['from' => $hours['from'], 'to' => $hours['to']];
        }
        ksort($week);

        return $week;
    }
}
