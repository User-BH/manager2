<?php

namespace App\Http\Requests;

use App\Support\EmailAddress;

/**
 * گامِ اولِ «ورود با ایمیل»: ایمیل و رمز (مرحلهٔ ۱۶ · فاز ۴). قاعده‌ی قدرتِ رمز این‌جا سنجیده نمی‌شود — پاسخِ «رمزِ ضعیف»
 * به کسی که حدس می‌زند می‌گفت چه رمزهایی اصلاً ممکن نیست.
 */
class EmailLoginAttemptRequest extends BaseFormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(['email' => EmailAddress::normalize($this->input('email'))]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'max:'.EmailAddress::MAX, 'email:rfc'],
            'password' => ['required', 'string', 'max:255'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['email.email' => 'ایمیل معتبر نیست.'];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['email' => 'ایمیل', 'password' => 'رمز عبور'];
    }
}
