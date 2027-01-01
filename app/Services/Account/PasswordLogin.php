<?php

namespace App\Services\Account;

use App\Models\User;
use App\Notifications\CredentialsChangedNotification;
use App\Support\Audit;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * نام کاربری و رمزِ «ورود با رمز عبور» به دستِ خودِ صاحبِ حساب («جزئیات ۸»، بندِ ۶) — جای ایمیل و کدِ ایمیلی.
 *
 * مسیرش پشتِ `reauth` است: نشستِ تازه‌واردشده یا کدِ پیامکیِ همان شماره. وگرنه کسی که گوشیِ بازمانده را بردارد با گذاشتنِ یک رمز
 * راهِ ورودِ همیشگی می‌ساخت. پس از ثبت، همه‌ی دستگاه‌های دیگر خارج می‌شوند.
 */
final class PasswordLogin
{
    public function save(User $user, string $username, string $password): User
    {
        /*
         * حساب‌های نمونه‌ی Preview با نامِ ثابتشان پیدا می‌شوند (`PreviewSeeder`، `DemoTwin`)؛ نامِ دیگر یعنی در استقرارِ بعدی یک
         * حسابِ نمونه‌ی دوم ساخته شود.
         */
        if ($user->is_demo) {
            throw ValidationException::withMessages(['username' => 'نام کاربری و رمز حساب‌های نمونه ثابت است. این بخش را با حساب واقعی در سایت اصلی امتحان کنید.']);
        }

        try {
            DB::transaction(fn () => User::withoutGlobalScopes()->lockForUpdate()->findOrFail($user->id)->forceFill([
                'username' => $username,
                'password' => Hash::make($password),
                // کوکیِ «مرا به خاطر بسپار» ِ دستگاه‌های دیگر بی‌اثر می‌شود
                'remember_token' => Str::random(60),
            ])->save(), attempts: 3);
        } catch (UniqueConstraintViolationException) {
            // همان لحظه کسِ دیگری همین نام را گرفت
            throw ValidationException::withMessages(['username' => 'این نام کاربری قبلاً گرفته شده است؛ نام دیگری بنویسید.']);
        }

        $fresh = User::withoutGlobalScopes()->findOrFail($user->id);
        $fresh->trustedDevices()->delete();

        Audit::log('account.credentials_changed', 'ثبت یا تغییر نام کاربری و رمز ورود توسط خود کاربر', $fresh, ['username' => $username], $fresh->complex_id);
        $fresh->notify(new CredentialsChangedNotification($username));

        return $fresh;
    }
}
