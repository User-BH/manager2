<?php

namespace App\Http\Requests;

use App\Models\BillBatch;
use Illuminate\Validation\Rule;

/** بخشِ مشترکِ صدور، اصلاح و زمان‌بندیِ اجاره‌بها (۱۶/۹): پرداخت‌کننده و جریمه — همان قاعده‌های قبض. */
abstract class RentTermsRequest extends BaseFormRequest
{
    /** @return array<string, mixed> */
    protected function terms(): array
    {
        return [
            'payer' => ['required', Rule::in([BillBatch::OWNER, BillBatch::TENANT])],
            'penalty_type' => ['nullable', Rule::in(array_keys(BillBatch::PENALTIES))],
            'penalty_value' => ['nullable', 'required_with:penalty_type', 'numeric', 'gt:0', 'max:'.match ($this->input('penalty_type')) {
                'percent' => 100,
                'percent_per_day' => 10,
                default => 100_000_000_000,
            }],
            'description' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /** @return array<string, mixed> */
    protected function targets(): array
    {
        return [
            'all_units' => ['required', 'boolean'],
            'unit_ids' => ['nullable', 'required_if:all_units,false', 'array', 'max:2000'],
            'unit_ids.*' => ['integer'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'payer' => 'پرداخت‌کننده', 'penalty_type' => 'نوع جریمه', 'penalty_value' => 'مقدار جریمه', 'description' => 'توضیحات',
            'all_units' => 'واحدها', 'unit_ids' => 'واحدها', 'period' => 'ماه', 'due_date' => 'مهلت پرداخت', 'day' => 'روز صدور',
            'due_days' => 'مهلت پرداخت', 'is_active' => 'صدور خودکار', 'amounts' => 'مبلغ‌ها', 'amounts.*' => 'مبلغ',
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'unit_ids.required_if' => 'دستِ کم یک واحد را انتخاب کنید.',
            'due_date.after_or_equal' => 'مهلت پرداخت نمی‌تواند پیش از امروز باشد.',
        ];
    }
}
