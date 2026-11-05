<?php

namespace App\Http\Requests;

/** نسخه‌ی تازه‌ی فایلِ قرارداد (۱۴/۷؛ سندِ واحد ۸۸): نسخه‌ی قبلی می‌ماند و دلیل لازم است. */
class ContractVersionRequest extends BaseFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:4096'],
            'change_note' => ['required', 'string', 'min:3', 'max:500'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['file' => 'فایل', 'change_note' => 'دلیلِ تغییر'];
    }
}
