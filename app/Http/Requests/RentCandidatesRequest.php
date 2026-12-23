<?php

namespace App\Http\Requests;

/** کدام واحدها در این ماه و با این پرداخت‌کننده آماده‌ی صدورِ اجاره‌اند (۱۶/۹). */
class RentCandidatesRequest extends BaseFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'period' => ['required', 'string', 'regex:/^1[34]\d{2}-(0[1-9]|1[0-2])$/', IssueRentRequest::window()],
            'payer' => ['required', 'in:owner,tenant'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['period' => 'ماه', 'payer' => 'پرداخت‌کننده'];
    }
}
