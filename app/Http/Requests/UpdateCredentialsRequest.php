<?php

namespace App\Http\Requests;

use App\Models\User;
use App\Support\StrongPassword;
use App\Support\Username;
use Illuminate\Validation\Rule;

/** نام کاربری و رمزِ «ورود با رمز عبور» («جزئیات ۸»، بندِ ۶): فقط مالِ خودِ درخواست‌کننده؛ هر شناسه‌ی حسابی رد می‌شود. */
class UpdateCredentialsRequest extends BaseFormRequest
{
    /** مدیرِ سامانه نام کاربری و رمزش را از این راه عوض نمی‌کند (`admin:username`، `admin:password`) */
    public function authorize(): bool
    {
        return $this->user()?->isSuperAdmin() === false;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($raw = $this->input('username'))) {
            $this->merge(['username' => Username::normalize($raw)]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'username' => [
                'bail', 'required', 'string', 'regex:'.Username::MEMBER_PATTERN, Rule::notIn(Username::RESERVED),
                Rule::unique(User::class, 'username')->ignore($this->user()),
            ],
            'password' => StrongPassword::rules(is_string($this->input('username')) ? $this->input('username') : ''),
            'user_id' => ['prohibited'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'username.regex' => 'نام کاربری فقط با حروف انگلیسی و '.Username::MEMBER_LENGTH.' حرف باشد؛ عدد، نماد، فاصله و حروف فارسی مجاز نیست.',
            'username.not_in' => 'این نام کاربری قابل استفاده نیست؛ نام دیگری بنویسید.',
            'username.unique' => 'این نام کاربری قبلاً گرفته شده است؛ نام دیگری بنویسید.',
            'password.min' => 'رمز عبور باید حداقل ۸ کاراکتر باشد.',
            'password.regex' => 'رمز عبور فقط با حروف انگلیسی، رقم و نماد نوشته شود.',
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['username' => 'نام کاربری', 'password' => 'رمز عبور'];
    }
}
