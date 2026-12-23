<?php

namespace App\Http\Requests;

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
            // ۱۴/۲ (سندِ مدیر ۱۱.۱): نوعِ هزینه؛ «سایر» شرح می‌خواهد
            'expense_type' => ['nullable', Rule::in(array_column(ExpenseType::cases(), 'value'))],
            'description' => ['nullable', 'required_if:expense_type,other', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'title' => 'عنوان', 'amount' => 'مبلغ', 'category' => 'دسته', 'period' => 'دوره', 'expense_type' => 'نوعِ هزینه',
            'description' => 'شرح',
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
