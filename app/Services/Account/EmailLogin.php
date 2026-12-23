<?php

namespace App\Services\Account;

use App\Enums\UserRole;
use App\Exceptions\DomainException;
use App\Models\EmailLoginRequest;
use App\Models\User;
use App\Notifications\EmailLoginChangedNotification;
use App\Services\Auth\EmailCodes;
use App\Support\Audit;
use App\Support\EmailAddress;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * ثبت و تغییرِ ایمیل و رمزِ «ورود با ایمیل» توسطِ خودِ صاحبِ حساب (سندِ «اطلاعات کاربری»، بندِ ۳؛ مرحلهٔ ۱۶ · فاز ۴).
 *
 * همان دو گامِ `PhoneChange`: (۱) ایمیل و رمزِ تازه پشتِ تأییدِ دوباره (`reauth`)، کد به همان ایمیل؛ (۲) کد، و زیرِ قفل
 * نوشتنِ هر دو با هم. تا تأیید، نه ایمیل عوض می‌شود نه رمز.
 *
 * ایمیلِ **تأییدنشده** ِ حسابِ دیگری (از فرمِ قدیمیِ پروفایل) مالکیت نمی‌سازد: صاحبِ واقعیِ صندوق که کد را وارد کند آن
 * را می‌گیرد. ایمیلِ تأییدشده یا ایمیلِ مدیرِ سامانه هرگز گرفته نمی‌شود، و پاسخِ گامِ اول این را نمی‌گوید.
 */
class EmailLogin
{
    public function __construct(private readonly EmailCodes $codes) {}

    /** @return array{devCode: string|null} */
    public function start(User $user, string $email, string $password): array
    {
        $email = (string) EmailAddress::normalize($email);

        $result = $this->codes->issue($email, EmailCodes::REGISTER, deliver: ! $this->taken($email, $user)->exists());
        if (! $result['ok']) {
            throw ValidationException::withMessages(['email' => (string) $result['error']]);
        }

        EmailLoginRequest::updateOrCreate(['user_id' => $user->id], [
            'email' => $email,
            'password_hash' => Hash::make($password),
            'expires_at' => now()->addMinutes(EmailLoginRequest::TTL_MINUTES),
        ]);

        Audit::log('account.email_login_requested', 'درخواستِ ثبتِ ایمیل و رمزِ ورود', $user, [
            'email' => EmailAddress::mask($email),
        ], $user->complex_id);

        return ['devCode' => $result['dev_code']];
    }

    public function confirm(User $user, string $code): User
    {
        $pending = EmailLoginRequest::where('user_id', $user->id)->first();
        if ($pending === null || $pending->expires_at->isPast()) {
            throw $this->expired();
        }

        // بیرون از تراکنش: استثنای درونِ آن شمارِ تلاش را برمی‌گرداند (همان نکته‌ی `PhoneChange::confirm`)
        if (! $this->codes->verify($pending->email, EmailCodes::REGISTER, $code)) {
            throw ValidationException::withMessages(['code' => 'کد نادرست یا منقضی است.']);
        }

        DB::transaction(function () use ($user, $pending): void {
            $account = User::withoutGlobalScopes()->lockForUpdate()->findOrFail($user->id);
            $live = EmailLoginRequest::whereKey($pending->id)->lockForUpdate()->first();

            // در این فاصله ایمیل یا رمزِ دیگری نوشته شده: کد مالِ آن درخواست نیست
            if ($live === null || $live->email !== $pending->email || $live->password_hash !== $pending->password_hash) {
                throw $this->expired();
            }
            if ($this->taken($live->email, $account)->lockForUpdate()->exists()) {
                throw $this->unavailable();
            }

            User::withoutGlobalScopes()->where('email', $live->email)->whereKeyNot($account->id)->update(['email' => null]);

            try {
                $account->forceFill([
                    'email' => $live->email,
                    'email_verified_at' => now(),
                    'password' => $live->password_hash,
                    // کوکیِ «مرا به خاطر بسپار» ِ دستگاه‌های دیگر بی‌اثر می‌شود
                    'remember_token' => Str::random(60),
                ])->save();
            } catch (UniqueConstraintViolationException) {
                throw $this->unavailable();
            }

            $live->delete();
        }, attempts: 3);

        $this->codes->clear($pending->email);

        $fresh = User::withoutGlobalScopes()->findOrFail($user->id);
        $fresh->trustedDevices()->delete();

        Audit::log('account.email_login_changed', 'ثبت یا تغییرِ ایمیل و رمزِ ورود توسطِ خودِ کاربر', $fresh, [
            'email' => EmailAddress::mask($pending->email),
        ], $fresh->complex_id);

        $fresh->notify(new EmailLoginChangedNotification(EmailAddress::mask($pending->email)));

        return $fresh;
    }

    /** @return Builder<User> */
    private function taken(string $email, User $except): Builder
    {
        return User::withoutGlobalScopes()->where('email', $email)->whereKeyNot($except->id)
            ->where(fn (Builder $q) => $q->whereNotNull('email_verified_at')->orWhere('role', UserRole::SuperAdmin));
    }

    private function expired(): DomainException
    {
        return DomainException::invalid('درخواستِ ثبتِ ایمیل منقضی شده است؛ ایمیل و رمز را دوباره بفرستید.', 'email_login.expired');
    }

    private function unavailable(): DomainException
    {
        return DomainException::invalid('این ایمیل برای حسابِ شما قابلِ استفاده نیست.', 'email_login.unavailable');
    }
}
