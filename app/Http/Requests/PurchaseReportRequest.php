<?php

namespace App\Http\Requests;

use App\Services\System\PurchaseLedger;
use App\Support\Jalali;
use Illuminate\Validation\Rule;

/** بازه و فیلترهای «خریدها» (۱۶/۱۲): ماه (`1405-10`) یا سال (`1405`) ِ شمسی. */
class PurchaseReportRequest extends BaseFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            // ۱۳۹۰ تا ۱۴۹۹: بیرون از این، تبدیلِ تقویم معنا ندارد
            'period' => ['nullable', 'string', 'regex:/^1[34]\d{2}(-(0[1-9]|1[0-2]))?$/'],
            'kind' => ['nullable', Rule::in(array_keys(PurchaseLedger::KINDS))],
            'state' => ['nullable', Rule::in(array_keys(PurchaseLedger::STATES))],
            'search' => ['nullable', 'string', 'max:80'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function period(): string
    {
        return $this->validated('period') ?? Jalali::currentPeriod();
    }

    /** @return array{kind: string|null, state: string|null, search: string|null} */
    public function filters(): array
    {
        return ['kind' => $this->validated('kind'), 'state' => $this->validated('state'), 'search' => $this->validated('search')];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['period' => 'بازه', 'kind' => 'نوع خرید', 'state' => 'وضعیت پرداخت', 'search' => 'جست‌وجو', 'page' => 'صفحه'];
    }
}
