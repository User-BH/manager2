<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/** مجتمع حذف شد — به همه‌ی اعضایش؛ بی `complexId` چون دیگر مجتمعی نیست که در زمینه‌اش دیده شود. صفحه‌ای ندارد. */
class ComplexClosedNotification extends Notification
{
    public function __construct(private readonly string $complexName) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'complex.closed',
            'title' => 'مجتمع «'.$this->complexName.'» حذف شد',
            'body' => 'ساکنا این مجتمع را حذف کرد و داشبورد شما در آن بسته شده است. برای پیگیری از «پشتیبانی سامانه» پیام بدهید.',
            // داشبوردِ خودش دیگر نیست؛ در داشبوردِ اولیه
            'complexId' => 0,
        ];
    }
}
