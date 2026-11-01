<?php

namespace App\Http\Requests;

use App\Models\FundEntry;
use Illuminate\Validation\Rule;

/**
 * ردیفِ دستیِ صندوق (۱۴/۳؛ سندِ مدیر ۱۳.۴): مانده‌ی افتتاحیه، برداشت یا اصلاح — با دلیل؛ مبلغ مثبت، جهت فقط برای اصلاح.
 */
class StoreFundEntryRequest extends BaseFormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'kind' => ['required', Rule::in([FundEntry::OPENING, FundEntry::WITHDRAWAL, FundEntry::ADJUSTMENT])],
            'direction' => ['required_if:kind,adjustment', 'nullable', Rule::in([FundEntry::IN, FundEntry::OUT])],
            'amount' => ['required', 'numeric', 'min:1', 'max:999999999999'],
            'reason' => ['required', 'string', 'min:3', 'max:255'],
            'reference' => ['nullable', 'string', 'max:100'],
            'occurred_on' => ['required', 'date', 'before_or_equal:today'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['kind' => 'نوع', 'direction' => 'جهت', 'amount' => 'مبلغ', 'reason' => 'دلیل', 'reference' => 'مرجع', 'occurred_on' => 'تاریخ'];
    }
}
