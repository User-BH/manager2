<?php

namespace App\Http\Requests;

/** قراردادِ خصوصیِ مالک و مستأجر (۱۴/۷؛ سندِ واحد ۸۶، ۸۷): فقط با طرفِ دیگرِ همان واحد و با فایل. */
class StorePrivateContractRequest extends BaseFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'min:3', 'max:150'],
            'unit_id' => ['required', 'integer'],
            'other_party_id' => ['required', 'integer'],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'amount' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
            'file' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:4096'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['title' => 'عنوان', 'unit_id' => 'واحد', 'other_party_id' => 'طرفِ دیگر', 'starts_on' => 'تاریخِ شروع', 'ends_on' => 'تاریخِ پایان', 'amount' => 'مبلغ', 'file' => 'فایلِ قرارداد'];
    }
}
