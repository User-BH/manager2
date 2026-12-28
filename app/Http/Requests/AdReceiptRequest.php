<?php

namespace App\Http\Requests;

use App\Rules\DocumentFile;
use Illuminate\Http\UploadedFile;

/** رسیدِ کارت‌به‌کارتِ یک جای تبلیغ؛ مبلغ همان بهای جاست و پرسیده نمی‌شود */
class AdReceiptRequest extends BaseFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'receipts' => ['required', 'array', 'min:1', 'max:'.DocumentFile::MAX_FILES],
            'receipts.*' => ['required', new DocumentFile],
            'paid_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:tomorrow'],
            'description' => ['nullable', 'string', 'max:500'],
            'title' => ['nullable', 'string', 'max:120'],
        ];
    }

    /** @return list<UploadedFile> */
    public function receipts(): array
    {
        return array_values(array_filter((array) $this->file('receipts'), fn ($f) => $f instanceof UploadedFile));
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['receipts.required' => 'فایل رسید را انتخاب کنید.', 'receipts.max' => 'حداکثر ۵ فایل برای هر رسید.', 'paid_on.before_or_equal' => 'تاریخ واریز نمی‌تواند در آینده باشد.'];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['receipts' => 'رسید', 'paid_on' => 'تاریخ واریز', 'description' => 'توضیحات', 'title' => 'عنوان تبلیغ'];
    }
}
