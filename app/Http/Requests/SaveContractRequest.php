<?php

namespace App\Http\Requests;

use App\Enums\ContractCategory;
use App\Models\Contract;
use Illuminate\Validation\Rule;

/** ثبت و ویرایشِ قراردادِ مجتمع با مدیر (۱۴/۷؛ سندِ مدیر ۲۲.۲). خصوصی از `StorePrivateContractRequest`. */
class SaveContractRequest extends BaseFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'min:3', 'max:150'],
            'category' => ['required', Rule::in(ContractCategory::forManagers())],
            'counterparty' => ['nullable', 'string', 'max:255'],
            'unit_id' => ['nullable', 'integer'],
            'party_ids' => ['nullable', 'array', 'max:20'],
            'party_ids.*' => ['integer'],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'amount' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
            'payment_period' => ['nullable', 'string', 'max:120'],
            'escalation_terms' => ['nullable', 'string', 'max:1000'],
            'renewal_terms' => ['nullable', 'string', 'max:1000'],
            'alert_days' => ['nullable', 'integer', 'min:1', 'max:365'],
            'admin_note' => ['nullable', 'string', 'max:1000'],
            'visibility' => ['required', Rule::in(Contract::VISIBILITIES)],
            'file' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:4096'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['title' => 'عنوان', 'category' => 'نوع', 'counterparty' => 'طرفِ قرارداد', 'unit_id' => 'واحد', 'party_ids' => 'طرف‌ها', 'starts_on' => 'تاریخِ شروع', 'ends_on' => 'تاریخِ پایان', 'amount' => 'مبلغ', 'payment_period' => 'دوره‌ی پرداخت', 'escalation_terms' => 'شرایطِ افزایش', 'renewal_terms' => 'شرایطِ تمدید', 'alert_days' => 'هشدارِ پایان', 'admin_note' => 'یادداشت', 'visibility' => 'نمایش', 'file' => 'فایلِ اصلی'];
    }
}
