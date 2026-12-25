<?php

namespace App\Http\Requests;

/** ترتیبِ کارت‌های دیده‌شده‌ی داشبوردِ خودِ حساب («جزئیات ۱»، بندِ ۱)؛ کلیدِ ناشناخته بی‌صدا کنار می‌رود. */
class ReorderDashboardRequest extends BaseFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'widgets' => ['required', 'array', 'min:1', 'max:60'],
            'widgets.*' => ['required', 'string', 'max:40', 'distinct'],
            'user_id' => ['prohibited'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['widgets' => 'کارت‌ها', 'widgets.*' => 'کارت'];
    }
}
