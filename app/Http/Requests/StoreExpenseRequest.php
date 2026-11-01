<?php

namespace App\Http\Requests;

use App\Enums\ChargeRuleType;
use App\Enums\ExpenseType;
use Illuminate\Validation\Rule;

/**
 * ثبتِ هزینه‌ی مجتمع.
 *
 * از `Api/FinanceController.php::storeExpense()` بیرون کشیده شد (R9b). قواعد کلمه‌به‌کلمه همان‌اند؛ این
 * جابه‌جایی عمداً رفتار را عوض نمی‌کند.
 */
class StoreExpenseRequest extends BaseFormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:150'],
            'amount' => ['required', 'numeric', 'min:0'],
            'category' => ['required', 'in:owner,tenant'],
            'period' => ['required', 'string', 'max:7'],
            'split_method' => ['nullable', 'in:'.implode(',', array_column(ChargeRuleType::cases(), 'value'))],
            // ۱۴/۲ (سندِ مدیر ۱۱.۱): نوعِ هزینه؛ «سایر» شرح می‌خواهد
            'expense_type' => ['nullable', Rule::in(array_column(ExpenseType::cases(), 'value'))],
            'description' => ['nullable', 'required_if:expense_type,other', 'string', 'max:255'],
            // ۱۴/۲ (۱۱.۲–۱۱.۶): واحدهای انتخابی، معاف با دلیل، و سهمِ سفارشی — سنجشِ مجتمع و جمع در `ExpenseSplit`
            'target_units' => ['nullable', 'array', 'max:2000'],
            'target_units.*' => ['integer', 'min:1'],
            'exempt' => ['nullable', 'array', 'max:2000'],
            'exempt.*.unit_id' => ['required', 'integer', 'min:1'],
            'exempt.*.reason' => ['required', 'string', 'min:3', 'max:150'],
            'shares' => ['nullable', 'required_if:split_method,custom', 'array', 'max:2000'],
            'shares.*.unit_id' => ['required', 'integer', 'min:1'],
            'shares.*.amount' => ['required', 'numeric', 'min:0'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'title' => 'عنوان', 'amount' => 'مبلغ', 'category' => 'دسته', 'period' => 'دوره', 'expense_type' => 'نوعِ هزینه',
            'description' => 'شرح', 'exempt.*.reason' => 'دلیلِ معافیت', 'shares' => 'سهمِ واحدها',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['description.required_if' => 'برای هزینه‌ی «سایر» شرح بنویسید.'];
    }
}
