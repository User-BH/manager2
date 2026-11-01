<?php

namespace App\Notifications;

use App\Models\SupportTicket;
use Illuminate\Notifications\Notification;

/**
 * تیکتِ تازه یا پاسخِ کاربر، برای تیمِ پشتیبانی (۱۴/۴؛ سندِ سوپر ادمین ۳۱–۳۳: «ایجادِ تیکت»، «پاسخِ تازه به تیکت»).
 *
 * به مسئولِ رسیدگی اگر تعیین شده، وگرنه به همه‌ی سوپر ادمین‌های فعال (`TicketDesk`). حسابی است؛ متنِ کاربر در آن نیست.
 */
class SupportTicketAdminNotification extends Notification
{
    public const OPENED = 'opened';

    public const REPLIED = 'replied';

    public function __construct(private readonly SupportTicket $ticket, private readonly string $event) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'support.admin_ticket_'.$this->event,
            'title' => ($this->event === self::OPENED ? 'تیکتِ تازه: ' : 'پاسخِ کاربر به ').$this->ticket->number(),
            'body' => $this->ticket->title,
            'adminTicketId' => $this->ticket->id,
        ];
    }
}
