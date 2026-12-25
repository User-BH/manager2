<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/** ظرفیتِ اعضای مجتمع پر شد (سندِ «جزئیات ۱»، بندِ ۱۲) — به مدیرانِ اصلی، همان لحظه‌ای که آخرین جا گرفته می‌شود. */
class CapacityFullNotification extends Notification
{
    public function __construct(
        private readonly int $complexId,
        private readonly string $complexName,
        private readonly int $units,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'complex.capacity_full',
            'title' => 'ظرفیت مجتمع پر شد · '.$this->complexName,
            'body' => 'هر '.(2 * $this->units)." جای مجتمع ({$this->units} واحد، هر واحد دو نفر) پر شده است و عضو جدیدی اضافه نمی‌شود. برای باز شدن جا، تعداد واحد را از «تنظیمات اشتراک» بیشتر کنید یا کسی را که دیگر ساکن نیست حذف کنید.",
            'complexId' => $this->complexId,
            'url' => '/residents',
        ];
    }
}
