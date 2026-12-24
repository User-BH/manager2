<?php

namespace App\Http\Requests;

use App\Enums\BillType;
use App\Enums\SplitMethod;
use App\Models\BillBatch;
use Illuminate\Validation\Rule;

/**
 * فرمِ صدور و ویرایشِ قبض (۱۶/۸؛ سندِ «مدیر»، مالی ۱). همین قاعده‌ها پیش‌نمایش را هم می‌سنجند. تعلقِ واحدها به مجتمع،
 * کامل‌بودنِ متراژ و برابریِ جمعِ سهم‌ها با مبلغِ کل در `BillIssuer` و `BillSplit`.
 */
class SaveBillBatchRequest extends BaseFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $type = $this->currentComplex()?->type;
        $batch = $this->route('batch');
        // در ویرایش مهلتِ گذشته پذیرفته است (شاید فقط شرح عوض شود)، ولی نه پیش از روزِ صدور
        $earliest = $batch instanceof BillBatch ? $batch->issued_at->toDateString() : today()->toDateString();
        $allowed = fn (array $cases): array => array_column($type !== null ? array_filter($cases, fn ($c) => $c->availableFor($type)) : [], 'value');

        return [
            'type' => ['required', Rule::in($allowed(BillType::cases()))],
            'title' => [Rule::requiredIf($this->input('type') === BillType::Other->value), 'nullable', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:2000'],
            'total_amount' => ['required', 'integer', 'min:1000', 'max:100000000000'],
            'split_method' => ['required', Rule::in($allowed(SplitMethod::cases()))],
            'coefficients' => ['nullable', 'array', 'max:20'],
            'coefficients.*' => ['nullable', 'numeric', 'min:0.01', 'max:100'],
            'shares' => ['nullable', 'array', 'max:2000'],
            'shares.*' => ['nullable', 'integer', 'min:1', 'max:100000000000'],
            'all_units' => ['required', 'boolean'],
            'unit_ids' => ['nullable', 'array', 'max:2000'],
            'unit_ids.*' => ['integer'],
            'payer' => ['required', Rule::in([BillBatch::OWNER, BillBatch::TENANT])],
            'due_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$earliest, 'before:'.today()->addYears(2)->toDateString()],
            'penalty_type' => ['nullable', Rule::in(array_keys(BillBatch::PENALTIES))],
            'penalty_value' => ['nullable', 'required_with:penalty_type', 'numeric', 'gt:0', 'max:'.match ($this->input('penalty_type')) {
                'percent' => 100,
                'percent_per_day' => 10,
                default => 100_000_000_000,
            }],
            'files' => ['nullable', 'array', 'max:5'],
            'files.*' => ['file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:4096'],
            'acknowledge_payments' => ['nullable', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'type' => 'نوع قبض', 'title' => 'نام قبض', 'description' => 'توضیحات', 'total_amount' => 'مبلغ کل', 'split_method' => 'روش تقسیم',
            'coefficients.*' => 'ضریب', 'shares.*' => 'سهم واحد', 'all_units' => 'واحدها', 'unit_ids' => 'واحدها', 'payer' => 'پرداخت‌کننده',
            'due_date' => 'مهلت پرداخت', 'penalty_type' => 'نوع جریمه', 'penalty_value' => 'مقدار جریمه', 'files' => 'فایل‌ها', 'files.*' => 'فایل قبض',
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'title.required' => 'برای «سایر» نام قبض را بنویسید.',
            'due_date.after_or_equal' => 'مهلت پرداخت نمی‌تواند قبل از امروز باشد.',
            'files.max' => 'حداکثر ۵ فایل برای هر قبض.',
        ];
    }
}
