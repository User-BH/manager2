<?php

namespace App\Http\Requests;

use App\Models\BillBatch;
use App\Support\Jalali;
use Illuminate\Validation\Rule;

/** فیلترهای گزارشِ قبوض (۱۶/۸): از ماه تا ماه، و وضعیتِ پرداخت — همان‌ها برای صفحه، PDF و Excel. */
class BillReportRequest extends BaseFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $month = 'regex:/^1[34]\d{2}-(0[1-9]|1[0-2])$/';

        return [
            'from' => ['nullable', 'string', $month],
            'to' => ['nullable', 'string', $month],
            'state' => ['nullable', Rule::in(['paid', 'unpaid'])],
            'kind' => ['nullable', Rule::in([BillBatch::BILL, BillBatch::RENT])],
        ];
    }

    /** @return array{from: string, to: string, state: string|null, kind: string|null} */
    public function filters(): array
    {
        $to = $this->validated('to') ?? $this->validated('from') ?? Jalali::currentPeriod();

        return ['from' => $this->validated('from') ?? $to, 'to' => $to, 'state' => $this->validated('state'), 'kind' => $this->validated('kind')];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['from' => 'از ماه', 'to' => 'تا ماه', 'state' => 'وضعیت پرداخت', 'kind' => 'نوع گزارش'];
    }
}
