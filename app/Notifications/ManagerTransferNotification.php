<?php

namespace App\Notifications;

use App\Models\ManagerTransfer;
use Illuminate\Notifications\Notification;

/**
 * انتقالِ مدیریتِ اصلی (۱۴/۱، پ۵) — درخواست به گیرنده، و نتیجه به هر دو طرف. مجتمعی: در زمینه‌ی همان مجتمع دیده
 * می‌شود (`complexId`).
 */
class ManagerTransferNotification extends Notification
{
    public const REQUESTED = 'requested';

    public const COMPLETED = 'completed';

    public function __construct(
        private readonly ManagerTransfer $transfer,
        private readonly string $event,
        private readonly string $complexName,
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
            'type' => 'manager.transfer_'.$this->event,
            'title' => $this->event === self::REQUESTED
                ? 'درخواستِ واگذاریِ مدیریتِ اصلیِ '.$this->complexName
                : 'مدیریتِ اصلیِ '.$this->complexName.' جابه‌جا شد',
            'body' => $this->event === self::REQUESTED
                ? 'مدیرِ اصلیِ مجتمع می‌خواهد مدیریتِ اصلی را به شما بسپارد. برای پذیرش، در صفحه‌ی «مدیران مجتمع» با کدِ پیامکیِ شماره‌ی خودتان تأیید کنید.'
                : 'هر دو طرف تأیید کردند و نقش‌ها جابه‌جا شد.',
            'transferId' => $this->transfer->id,
            'complexId' => $this->transfer->complex_id,
            'url' => '/managers',
        ];
    }
}
