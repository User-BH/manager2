<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/**
 * یادآورِ تمدیدِ اشتراک (۱۶/۳): مالِ یک مجتمع، فقط برای مدیرِ اصلی (خریدار). پیوندش «تنظیماتِ اشتراک» است
 * (`Notifications::linkFor`).
 */
class SubscriptionRenewalReminder extends Notification
{
    public function __construct(
        private readonly int $complexId,
        private readonly int $subscriptionId,
        private readonly int $daysLeft,
        private readonly string $title,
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
            'type' => 'subscription.renewal_reminder',
            'title' => $this->title,
            'complexId' => $this->complexId,
            'subscriptionReminderId' => $this->subscriptionId,
            'daysLeft' => $this->daysLeft,
        ];
    }
}
