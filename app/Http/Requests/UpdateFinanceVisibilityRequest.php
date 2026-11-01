<?php

namespace App\Http\Requests;

use App\Services\Finance\FinanceVisibility;
use Illuminate\Validation\Rule;

/**
 * سیاستِ نمایشِ مالی به ساکنان (۱۴/۳؛ سندِ مدیر ۱۴.۴ و ۱۵.۳).
 */
class UpdateFinanceVisibilityRequest extends BaseFormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'expenses' => ['required', Rule::in(FinanceVisibility::LEVELS)],
            'incomes' => ['required', Rule::in(FinanceVisibility::LEVELS)],
            'fund' => ['required', Rule::in(FinanceVisibility::LEVELS)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['expenses' => 'هزینه‌ها', 'incomes' => 'درآمدها', 'fund' => 'صندوق'];
    }
}
