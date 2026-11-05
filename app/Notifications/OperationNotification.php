<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/**
 * خبرهای عملیاتِ مجتمع (۱۴/۶): سرویسِ امروز، حادثه و گزارشِ مشکل. مالِ یک مجتمع است (`complexId`)؛ فقط عنوان و پیوند، نه
 * متنِ گزارش یا شرحِ حادثه. پیوند همان صفحه را باز می‌کند (`Notifications::linkFor`).
 */
class OperationNotification extends Notification
{
    public function __construct(
        private readonly int $complexId,
        private readonly string $event,
        private readonly string $title,
        private readonly string $url,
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
            'type' => 'operations.'.$this->event,
            'title' => $this->title,
            'complexId' => $this->complexId,
            'operationUrl' => $this->url,
        ];
    }
}
