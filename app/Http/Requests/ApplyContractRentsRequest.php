<?php

namespace App\Http\Requests;

/** اعمالِ گروهیِ اجاره‌بها از «قراردادها» («جزئیات ۲»، بندِ ۱۲) */
class ApplyContractRentsRequest extends BaseFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        // `any`: قراردادِ مالک، و اگر اجاره‌ای نداشت قراردادِ مستأجر
        return ['source' => ['required', 'in:any,owner,tenant']];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['source' => 'قرارداد مبنا'];
    }
}
