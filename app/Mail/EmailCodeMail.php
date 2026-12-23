<?php

namespace App\Mail;

use App\Services\Auth\EmailCodes;
use App\Support\Jalali;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * کدِ ورود یا تأییدِ ایمیل (سندِ «فرم های ورود و ثبت نام»؛ مرحلهٔ ۱۶ · فاز ۴) — تنها ایمیلِ سامانه.
 *
 * کد در **موضوع** نیست: موضوع روی صفحه‌ی قفلِ گوشی و در فهرستِ صندوق دیده می‌شود. فرستنده `MAIL_FROM_*` است.
 */
class EmailCodeMail extends Mailable
{
    public function __construct(public readonly string $code, public readonly string $purpose) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->login()
            ? 'کد ورود به '.config('brand.name')
            : 'تأیید ایمیل در '.config('brand.name'));
    }

    public function content(): Content
    {
        return new Content(view: 'emails.code', text: 'emails.code-text', with: [
            'brand' => (string) config('brand.name'),
            'tagline' => (string) config('brand.tagline'),
            'heading' => $this->login() ? 'کد ورود شما' : 'کد تأیید ایمیل شما',
            'intro' => $this->login()
                ? 'برای ورود به حساب کاربری‌تان این کد را در صفحه‌ی ورود وارد کنید.'
                : 'برای ثبتِ این ایمیل به‌عنوانِ راهِ ورود، این کد را در صفحه‌ی «اطلاعات کاربری» وارد کنید.',
            'warning' => $this->login()
                ? 'اگر شما درخواستِ ورود نداده‌اید، کسی رمزِ شما را می‌داند: از «اطلاعات کاربری» رمزِ ورود با ایمیل را عوض کنید.'
                : 'اگر این درخواست از شما نبوده، کاری لازم نیست؛ بی این کد چیزی ثبت نمی‌شود.',
            'minutes' => Jalali::digits((string) intdiv(EmailCodes::TTL_SECONDS, 60)),
            'year' => Jalali::digits(Jalali::date(now(), 'Y')),
        ]);
    }

    private function login(): bool
    {
        return $this->purpose === EmailCodes::LOGIN;
    }
}
