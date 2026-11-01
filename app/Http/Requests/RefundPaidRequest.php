<?php

namespace App\Http\Requests;

/**
 * ثبتِ «بازپرداخت شد» با مرجعِ کارت‌به‌کارت یا انتقال (۲۰۲۶-۱۰-۳۱) — تا پرداخت‌کننده بتواند پیگیری کند.
 */
class RefundPaidRequest extends BaseFormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'reference' => ['required', 'string', 'min:3', 'max:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['reference' => 'مرجعِ بازپرداخت'];
    }
}
