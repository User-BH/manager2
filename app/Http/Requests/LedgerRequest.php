<?php

namespace App\Http\Requests;

use App\Support\Jalali;

/** فیلترهای فهرست و گزارشِ هزینه و درآمد (۱۶/۹). */
class LedgerRequest extends BaseFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $month = 'regex:/^1[34]\d{2}-(0[1-9]|1[0-2])$/';

        return [
            // سالِ تنها یعنی همه‌ی ماه‌های همان سال
            'period' => ['nullable', 'string', 'regex:/^1[34]\d{2}(-(0[1-9]|1[0-2]))?$/'],
            'from' => ['nullable', 'string', $month],
            'to' => ['nullable', 'string', $month],
            'q' => ['nullable', 'string', 'max:100'],
            'type' => ['nullable', 'string', 'max:24'],
            'removed' => ['nullable', 'boolean'],
        ];
    }

    /** @return array{period: string|null, q: string|null, type: string|null, removed: bool} */
    public function filters(): array
    {
        return ['period' => $this->validated('period'), 'q' => $this->validated('q'), 'type' => $this->validated('type'), 'removed' => $this->boolean('removed')];
    }

    /** @return array{0: string, 1: string} */
    public function range(): array
    {
        $to = $this->validated('to') ?? $this->validated('from') ?? Jalali::currentPeriod();

        return [$this->validated('from') ?? $to, $to];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['period' => 'ماه', 'from' => 'از ماه', 'to' => 'تا ماه', 'q' => 'جستجو', 'type' => 'دسته‌بندی'];
    }
}
