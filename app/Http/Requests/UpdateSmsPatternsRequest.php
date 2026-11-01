<?php

namespace App\Http\Requests;

/**
 * پترنِ هر الگوی پیامک (۱۴، د-۸) — کدِ پترن و نامِ متغیرها همان قیدِ «کد پترن» و «نام متغیر» ِ پیامکِ ورود
 * (`UpdateSmsSettingsRequest`).
 */
class UpdateSmsPatternsRequest extends BaseFormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'templates' => ['present', 'array'],
            'templates.*' => ['array'],
            'templates.*.code' => ['nullable', 'string', 'max:50'],
            'templates.*.variables' => ['nullable', 'array'],
            'templates.*.variables.*' => ['nullable', 'string', 'max:50', 'regex:/^[A-Za-z0-9_]*$/'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['templates.*.variables.*.regex' => 'نامِ متغیر فقط حروفِ لاتین، رقم و _ دارد.'];
    }
}
