<?php

namespace App\Http\Requests;

use App\Support\Digits;
use App\Support\NationalId;
use App\Support\PersianName;

/**
 * ویرایشِ پروفایلِ خودِ کاربر.
 *
 * از `Api/ProfileController.php::update()` بیرون کشیده شد (R9b). قواعد کلمه‌به‌کلمه همان‌اند؛ این
 * جابه‌جایی عمداً رفتار را عوض نمی‌کند.
 */
class UpdateProfileRequest extends BaseFormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // نام و نام خانوادگی جدا (مرحلهٔ ۹ · فاز ۳)؛ `name` را مدل از این دو می‌سازد
            // و دیگر از درخواست پذیرفته نمی‌شود — وگرنه دو منبعِ ناسازگار
            'first_name' => PersianName::rules(),
            'last_name' => PersianName::rules(),
            /*
             * لازم‌اند ولی **خالی‌شدنی** (۱۶/۴؛ سندِ «اطلاعات کاربری»): کاربر می‌تواند پاکشان کند و همان لحظه قفلِ «اطلاعاتِ
             * شخصی» برمی‌گردد (`CompletionPolicy::personalMissing`). آن‌چه پر می‌شود باید معتبر باشد — با رقمِ کنترلی.
             */
            'national_id' => ['nullable', NationalId::rule()],
            'birth_date' => ['nullable', 'date_format:Y-m-d', 'before:today', 'after:1900-01-01'],
            // شماره، نام کاربری و رمز مسیرهای امنِ خودشان را دارند؛ ایمیل از «جزئیات ۸» دیگر گرفته نمی‌شود
            'phone' => ['prohibited'],
            'email' => ['prohibited'],
            'username' => ['prohibited'],
            'password' => ['prohibited'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'first_name.regex' => 'نام فقط با حروف فارسی نوشته شود.',
            'last_name.regex' => 'نام خانوادگی فقط با حروف فارسی نوشته شود.',
            'birth_date.before' => 'تاریخ تولد نمی‌تواند در آینده باشد.',
            'birth_date.after' => 'تاریخ تولد معتبر نیست.',
            'email.prohibited' => 'ساکنا دیگر ایمیل نمی‌گیرد؛ نام کاربری و رمز عبور بگذارید.',
            'username.prohibited' => 'نام کاربری را از فرم «نام کاربری و رمز عبور» ثبت کنید.',
            'phone.prohibited' => 'شماره را از «تغییر شماره» و با کد پیامکی عوض کنید.',
            'password.prohibited' => 'رمز را از «تغییر رمز عبور» و با رمز فعلی عوض کنید.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'first_name' => 'نام',
            'last_name' => 'نام خانوادگی',
            'email' => 'ایمیل',
            'national_id' => 'کد ملی',
            'birth_date' => 'تاریخ تولد',
        ];
    }

    /**
     * ارقامِ فارسی/عربی پیش از رسیدن به regex به لاتین تبدیل می‌شوند.
     *
     * ─── چرا اینجا و نه در کنترلر ───────────────────────────────────────────
     * پیش از این کنترلر با `$request->merge()` این کار را می‌کرد. با انتقالِ
     * قواعد به FormRequest، اعتبارسنجی **پیش از** بدنه‌ی کنترلر اجرا می‌شود،
     * پس آن نرمال‌سازی دیگر به‌موقع نمی‌رسید و کاربری که کدِ ملی را با ارقامِ
     * فارسی می‌فرستاد ۴۲۲ می‌گرفت. `prepareForValidation` دقیقاً برای همین
     * لحظه ساخته شده.
     *
     * دلیلِ وجودِ خودِ نرمال‌سازی هم پابرجاست: درخواستِ مستقیمِ API هم باید
     * مثل کلاینت پاک باشد، نه اینکه به پاک‌سازیِ سمتِ مرورگر تکیه کنیم.
     */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'first_name' => PersianName::normalize($this->input('first_name')),
            'last_name' => PersianName::normalize($this->input('last_name')),
            'national_id' => Digits::toLatin($this->input('national_id')),
        ]);
    }
}
