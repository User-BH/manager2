<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/** «نام کاربری و رمزِ ورود ثبت یا عوض شد» — فقط در داشبورد؛ رمز هرگز در متن نیست («جزئیات ۸»، بندِ ۶). */
class CredentialsChangedNotification extends Notification
{
    public function __construct(private readonly string $username) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'account.credentials_changed',
            'title' => 'ورود با رمز عبور ثبت شد',
            'body' => 'از این پس با نام کاربری '.$this->username.' و رمزی که گذاشتید هم وارد می‌شوید؛ دستگاه‌های دیگر خارج شدند. اگر این کار را نکرده‌اید، با پشتیبانی تماس بگیرید.',
        ];
    }
}
