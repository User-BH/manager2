<?php

namespace App\Http\Requests;

use App\Enums\ExpenseType;
use App\Enums\IncomeType;
use App\Enums\ShopExpenseType;
use App\Enums\ShopIncomeType;
use App\Services\Finance\LedgerBook;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** ثبت و ویرایشِ یک هزینه یا درآمد (۱۶/۹)، برای مدیر و واحد؛ فقط فهرستِ دسته‌ها فرق دارد. ماهِ مالی از تاریخ می‌آید. */
class SaveLedgerEntryRequest extends BaseFormRequest
{
    /** همان `MAX_DAYS` ِ `ledgerData.ts`: سه ماهِ پیاپی */
    public const MAX_DAYS = 93;

    protected function prepareForValidation(): void
    {
        // تبی که با نسخه‌ی قبلی باز مانده یک `date` می‌فرستد
        if ($this->input('dates') === null && is_string($this->input('date'))) {
            $this->merge(['dates' => [$this->input('date')]]);
        }
        foreach (['title', 'description', 'type_note'] as $field) {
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
            'type_note' => ['nullable', 'required_if:type,'.LedgerBook::OTHER, 'string', 'max:60'],
            'dates' => ['required', 'array', 'min:1', 'max:'.self::MAX_DAYS],
            // تا فردا: مرزِ روز در تهران سه ساعت و نیم از سرور جلوتر است
            'dates.*' => ['required', 'distinct', 'date_format:Y-m-d', 'after:'.today()->subYears(10)->toDateString(), 'before_or_equal:'.today()->addDay()->toDateString()],
            'spread' => ['nullable', Rule::in(['same', 'equal', 'custom'])],
            'amounts' => ['nullable', 'required_if:spread,custom', 'array:'.implode(',', array_filter((array) $this->input('dates'), is_string(...)))],
            'amounts.*' => ['required', 'integer', 'min:1', 'max:1000000000000'],
            'description' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty() || count((array) $this->input('dates')) < 2) {
                return;
            }
            $amounts = (array) $this->input('amounts');
            if ($this->input('spread') === 'custom' && (count($amounts) !== count((array) $this->input('dates')) || array_sum($amounts) !== (int) $this->input('amount'))) {
                $validator->errors()->add('amounts', 'جمع مبلغ روزها باید با مبلغ کل یکی باشد.');
            }
            if ($this->input('spread') === 'equal' && (int) $this->input('amount') < count((array) $this->input('dates'))) {
                $validator->errors()->add('amount', 'این مبلغ برای تقسیم بین این تعداد روز کم است.');
            }
        });
    }

    /**
     * سهمِ هر روز. «همین مبلغ برای هر روز» یا «تقسیم»؛ باقی‌مانده‌ی تقسیم یک واحد یک واحد روی روزهای اول می‌نشیند تا جمع دقیق بماند.
     *
     * @return array{title: string, type: string, type_note: string|null, description: string|null, days: array<string, int>}
     */
    public function entry(): array
    {
        /** @var list<string> $dates */
        $dates = $this->validated('dates');
        sort($dates);
        $amount = (int) $this->validated('amount');
        $spread = count($dates) > 1 ? $this->validated('spread', 'same') : 'same';
        $days = [];
        foreach ($dates as $index => $date) {
            $days[$date] = match ($spread) {
                'equal' => intdiv($amount, count($dates)) + ($index < $amount % count($dates) ? 1 : 0),
                'custom' => (int) $this->validated('amounts')[$date],
                default => $amount,
            };
        }

        return [
            'title' => (string) $this->validated('title'), 'type' => (string) $this->validated('type'),
            'type_note' => $this->validated('type_note'), 'description' => $this->validated('description'), 'days' => $days,
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['title' => 'نام', 'amount' => 'مبلغ', 'type' => 'دسته‌بندی', 'type_note' => 'نام دسته', 'dates' => 'تاریخ‌ها', 'dates.*' => 'تاریخ', 'spread' => 'تقسیم مبلغ', 'amounts' => 'مبلغ روزها', 'amounts.*' => 'مبلغ روز', 'description' => 'توضیحات'];
    }
}
