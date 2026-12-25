<?php

namespace App\Http\Requests;

use App\Support\EmailAddress;
use App\Support\StrongPassword;

/** گامِ اولِ ثبتِ «ورود با ایمیل» (مرحلهٔ ۱۶ · فاز ۴): فقط ایمیل و رمزِ خودِ درخواست‌کننده؛ هر شناسه‌ی حسابی رد می‌شود. */
class StartEmailLoginRequest extends BaseFormRequest
{
    /** مدیرِ سامانه (نام کاربری + رمز + Authenticator) با ایمیل وارد نمی‌شود (ع-۱۳) */
    public function authorize(): bool
    {
        return $this->user()?->isSuperAdmin() === false;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['email' => EmailAddress::normalize($this->input('email'))]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'email' => EmailAddress::rules(),
            'password' => StrongPassword::rules(),
            'user_id' => ['prohibited'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'email.email' => 'ایمیل معتبر نیست.',
            'email.regex' => 'ایمیل معتبر نیست.',
            'password.min' => 'رمز عبور باید حداقل ۸ کاراکتر باشد.',
            'password.regex' => 'رمز عبور فقط با حروف انگلیسی، رقم و نماد نوشته شود.',
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['email' => 'ایمیل', 'password' => 'رمز عبور'];
    }
}
