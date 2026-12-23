<?php

namespace App\Services\Auth;

use App\Mail\EmailCodeMail;
use App\Models\EmailCode;
use App\Support\EmailAddress;
use App\Support\Preview;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * کدِ یک‌بارمصرفِ ایمیلی — همتای `OtpService` برای «ورود با ایمیل» (مرحلهٔ ۱۶ · فاز ۴).
 *
 * همان قاعده‌های کدِ پیامکی: شش رقم، هش‌شده، ۵ تلاش، ۶۰ ثانیه فاصله، پنج کدِ تأییدنشده در ساعت. دو فرق:
 *
 * • **مقصود** (`LOGIN` و `REGISTER`) بخشی از کد است: کدِ تأییدِ ایمیل در صفحه‌ی ورود پذیرفته نمی‌شود و برعکس.
 * • عمرِ کد پنج دقیقه است، نه دو: ایمیل دیرتر از پیامک می‌رسد و کاربر باید صندوقش را باز کند.
 */
class EmailCodes
{
    public const LOGIN = 'login';

    public const REGISTER = 'register';

    public const TTL_SECONDS = 300;

    public const MAX_ATTEMPTS = 5;

    public const RESEND_COOLDOWN = 60;

    public const UNVERIFIED_PER_HOUR = 5;

    public const NOT_CONFIGURED = 'ورود با ایمیل هنوز روی این سرور راه‌اندازی نشده است. با شماره موبایل وارد شوید.';

    /**
     * آیا این سرور واقعاً ایمیل می‌فرستد؟
     *
     * 🔴 روی Production با `MAIL_MAILER=log` کد در فایلِ لاگ می‌نشست و هرگز به کاربر نمی‌رسید: هم نشتِ کد، هم کاربری که
     * بی‌پایان منتظر می‌ماند. Preview هم ایمیلِ بیرونی نمی‌فرستد (همان قاعده‌ی پیامک).
     */
    public function available(): bool
    {
        if (Preview::active()) {
            return false;
        }

        return ! app()->environment('production') || ! $this->isLocalMailer();
    }

    private function isLocalMailer(): bool
    {
        return in_array(config('mail.default'), ['log', 'array'], true);
    }

    /**
     * کد می‌سازد و همین حالا می‌فرستد؛ شکستِ ارسال به کاربر گفته می‌شود. فقط وقتی به کار می‌رود که گیرنده از پیش ثابت
     * شده (رمزِ درست)، پس پاسخ چیزی را لو نمی‌دهد.
     *
     * @return array{ok: bool, dev_code: string|null, error: string|null}
     */
    public function send(string $email, string $purpose): array
    {
        [$error, $code, $record] = $this->create($email, $purpose);
        if ($record === null) {
            return ['ok' => false, 'dev_code' => null, 'error' => $error];
        }

        if (! $this->deliver($record->email, (string) $code, $purpose)) {
            // همان دلیلِ R59 در `OtpService`: کدی که نرسیده نباید فاصله‌ی ارسالِ دوباره را روشن کند
            $record->delete();

            return ['ok' => false, 'dev_code' => null, 'error' => 'ارسال ایمیل ناموفق بود. چند دقیقه‌ی دیگر دوباره تلاش کنید.'];
        }

        return ['ok' => true, 'dev_code' => $this->devCode((string) $code), 'error' => null];
    }

    /**
     * همان کد، بی آن‌که پاسخ بگوید این نشانی مالِ حسابِ دیگری است: ردیف برای هر نشانی ساخته می‌شود، ارسال پس از پاسخ
     * انجام می‌شود و فقط برای نشانیِ آزاد (همان الگوی `OtpService::issue`).
     *
     * @return array{ok: bool, dev_code: string|null, error: string|null}
     */
    public function issue(string $email, string $purpose, bool $deliver): array
    {
        [$error, $code, $record] = $this->create($email, $purpose);
        if ($record === null) {
            return ['ok' => false, 'dev_code' => null, 'error' => $error];
        }

        if ($deliver) {
            // فقط یک بار: فهرستِ `terminating` مالِ نمونه‌ی برنامه است و در فرایندِ ماندگار دوباره اجرا می‌شود
            $pending = true;
            app()->terminating(function () use (&$pending, $record, $code, $purpose): void {
                if ($pending) {
                    $pending = false;
                    $this->deliver($record->email, (string) $code, $purpose);
                }
            });
        }

        return ['ok' => true, 'dev_code' => $deliver ? $this->devCode((string) $code) : null, 'error' => null];
    }

    public function verify(string $email, string $purpose, string $code): bool
    {
        $record = $this->live(EmailAddress::normalize($email), $purpose);

        if ($record === null || $record->attempts >= self::MAX_ATTEMPTS) {
            // همان هزینه‌ی bcrypt در شکستِ زودهنگام، تا زمانِ پاسخ نگوید کدی هست یا نه
            Hash::check($code, OtpService::dummyHash());

            return false;
        }

        $record->increment('attempts');

        if (! Hash::check($code, $record->code_hash)) {
            return false;
        }

        // شرطی و در یک دستور: دو درخواستِ هم‌زمان با همان کد، فقط یکی
        return EmailCode::whereKey($record->id)->whereNull('used_at')->update(['used_at' => now()]) === 1;
    }

    public function clear(string $email): void
    {
        EmailCode::where('email', EmailAddress::normalize($email))->delete();
    }

    private function live(string $email, string $purpose): ?EmailCode
    {
        return EmailCode::where('email', $email)->where('purpose', $purpose)
            ->whereNull('used_at')->where('expires_at', '>', now())
            ->latest('id')->first();
    }

    /** @return array{0: string|null, 1: string|null, 2: EmailCode|null} خطا، کد، ردیف */
    private function create(string $email, string $purpose): array
    {
        $email = (string) EmailAddress::normalize($email);

        if (! $this->available()) {
            return [self::NOT_CONFIGURED, null, null];
        }

        // سقف برای هر مقصود جدا: کسی که ایمیلِ شما را در فرمِ ثبتِ خودش بنویسد نباید کدِ ورودِ شما را ببندد
        $unused = EmailCode::where('email', $email)->where('purpose', $purpose)->whereNull('used_at');
        if ((clone $unused)->where('created_at', '>', now()->subSeconds(self::RESEND_COOLDOWN))->exists()) {
            return ['برای ارسال مجدد کد کمی صبر کنید.', null, null];
        }
        if ((clone $unused)->where('created_at', '>', now()->subHour())->count() >= self::UNVERIFIED_PER_HOUR) {
            return ['درخواستِ کد برای این ایمیل بیش از حد بوده است. یک ساعتِ دیگر دوباره تلاش کنید.', null, null];
        }

        $code = (string) random_int(100000, 999999);

        return [null, $code, EmailCode::create([
            'email' => $email,
            'purpose' => $purpose,
            'code_hash' => Hash::make($code),
            'attempts' => 0,
            'expires_at' => now()->addSeconds(self::TTL_SECONDS),
        ])];
    }

    private function deliver(string $email, string $code, string $purpose): bool
    {
        try {
            Mail::to($email)->send(new EmailCodeMail($code, $purpose));

            return true;
        } catch (Throwable $e) {
            // پیامِ استثنا شاید نشانی یا کد داشته باشد؛ فقط نوعش ثبت می‌شود
            Log::error('[email-code] delivery failed', ['email' => EmailAddress::mask($email), 'exception' => $e::class]);

            return false;
        }
    }

    /** فقط بیرون از Production و فقط با میلرِ محلی — همان قیدِ R20 ِ `OtpService` */
    private function devCode(string $code): ?string
    {
        return $this->isLocalMailer() && app()->environment('local', 'testing') ? $code : null;
    }
}
