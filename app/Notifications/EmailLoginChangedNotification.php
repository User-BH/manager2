<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/** «راهِ ورود با ایمیل ثبت یا عوض شد» — فقط در داشبورد، با ایمیلِ پوشیده (مرحلهٔ ۱۶ · فاز ۴). */
class EmailLoginChangedNotification extends Notification
{
    public function __construct(private readonly string $maskedEmail) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'account.email_login_changed',
            'title' => 'ورود با ایمیل ثبت شد',
            'body' => 'از این پس با ایمیلِ '.$this->maskedEmail.' و رمزی که گذاشتید هم وارد می‌شوید؛ دستگاه‌های دیگر خارج شدند. اگر این کار را نکرده‌اید، با پشتیبانی تماس بگیرید.',
        ];
    }
}
