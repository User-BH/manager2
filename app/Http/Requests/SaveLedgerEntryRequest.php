<?php

namespace App\Http\Requests;

use App\Enums\ExpenseType;
use App\Enums\IncomeType;
use App\Enums\ShopExpenseType;
use App\Enums\ShopIncomeType;
use App\Services\Finance\LedgerBook;
use Illuminate\Validation\Rule;

/** ثبت و ویرایشِ یک هزینه یا درآمد (۱۶/۹)، برای مدیر و واحد؛ فقط فهرستِ دسته‌ها فرق دارد. ماهِ مالی از تاریخ می‌آید. */
class SaveLedgerEntryRequest extends BaseFormRequest
{
    protected function prepareForValidation(): void
    {
        foreach (['title', 'description'] as $field) {
            if (is_string($this->input($field))) {
                $this->merge([$field => trim($this->input($field)) ?: null]);
            }
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $expenses = $this->route('kind') === LedgerBook::EXPENSES;
        $types = $this->routeIs('*my-ledger.*')
            ? ($expenses ? ShopExpenseType::class : ShopIncomeType::class)
            : ($expenses ? ExpenseType::class : IncomeType::class);

        return [
            'title' => ['required', 'string', 'max:150'],
            'amount' => ['required', 'integer', 'min:1', 'max:1000000000000'],
            'type' => ['required', Rule::enum($types)],
            // تا فردا: مرزِ روز در تهران سه ساعت و نیم از سرور جلوتر است
            'date' => ['required', 'date_format:Y-m-d', 'after:'.today()->subYears(10)->toDateString(), 'before_or_equal:'.today()->addDay()->toDateString()],
            'description' => ['nullable', 'string', 'max:255'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['title' => 'نام', 'amount' => 'مبلغ', 'type' => 'دسته‌بندی', 'date' => 'تاریخ', 'description' => 'توضیحات'];
    }
}
