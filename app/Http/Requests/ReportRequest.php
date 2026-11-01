<?php

namespace App\Http\Requests;

use App\Enums\ExpenseType;
use App\Enums\IncomeType;
use App\Services\Finance\ReportCenter;
use Illuminate\Validation\Rule;

/**
 * فیلترهای مرکزِ گزارش (۱۴/۳؛ سندِ مدیر ۱۷.۲) — همه سمتِ سرور؛ همان‌ها برای PDF و Excel.
 */
class ReportRequest extends BaseFormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::in(array_keys(ReportCenter::TYPES))],
            'from' => ['required', 'date'],
            'to' => ['required', 'date', 'after_or_equal:from'],
            'kind' => ['nullable', Rule::in([...array_column(ExpenseType::cases(), 'value'), ...array_column(IncomeType::cases(), 'value')])],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['type' => 'نوعِ گزارش', 'from' => 'از تاریخ', 'to' => 'تا تاریخ', 'kind' => 'نوع'];
    }
}
