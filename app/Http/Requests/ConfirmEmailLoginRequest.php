<?php

namespace App\Http\Requests;

use App\Support\Digits;

/** گامِ دومِ ثبتِ «ورود با ایمیل»: فقط کدِ فرستاده‌شده به همان ایمیل. */
class ConfirmEmailLoginRequest extends BaseFormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isSuperAdmin() === false;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['code' => Digits::toLatin($this->input('code'))]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['code' => ['required', 'digits:6'], 'email' => ['prohibited'], 'password' => ['prohibited']];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['code' => 'کد تأیید'];
    }
}
