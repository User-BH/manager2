<?php

namespace App\Notifications;

use App\Models\ComplexInvitation;
use Illuminate\Notifications\Notification;

/**
 * درخواستِ تازه‌ی عضویت — به مدیرانِ همان مجتمع، فقط در داشبورد (مرحلهٔ ۹ ·
 * اصلاحاتِ پس از فاز ۶؛ تصمیمِ کارفرما: «مدیر از راهِ اعلانِ داشبورد باخبر می‌شود»).
 *
 * همان سازوکارِ اعلانِ شخصیِ پروژه (`database`). پیامک نه: پیامکِ سامانه فقط
 * برای کدِ ورود و یادآورِ بدهی است. شماره‌ی متقاضی در اعلان نمی‌آید؛ نامش و
 * پیوند به صندوقِ درخواست‌ها کافی است.
 */
class JoinRequestNotification extends Notification
{
    public function __construct(private readonly ComplexInvitation $request, private readonly string $applicantName) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        // با شماره‌ی خودِ مدیر آمده: اعلانِ داشبوردِ اولیه، همان‌جا که پاسخ می‌گیرد («جزئیات ۷»، بندِ ۸)
        if ($this->request->recipient_id !== null) {
            return [
                'type' => 'join_request.received',
                'title' => 'درخواست جدید عضویت',
                'body' => $this->applicantName.' با شماره موبایل شما درخواست عضویت داده است. برای پاسخ، از منوی حساب به «داشبورد اولیه» بروید.',
                'receivedRequestId' => $this->request->id,
                'complexId' => 0,
            ];
        }

        return [
            'type' => 'join_request.received',
            'title' => 'درخواست جدید عضویت',
            'body' => $this->applicantName.' با اسکن QR مجتمع درخواست عضویت داده است. در «دعوت‌های دریافتی» تأیید یا رد کنید.',
            // مجتمعِ این اعلان: فقط در زمینه‌ی همان مجتمع دیده می‌شود (۱۲/۴، `Notifications::inContext`)
            'complexId' => $this->request->complex_id,
            'joinRequestId' => $this->request->id,
        ];
    }
}
