<?php

namespace App\Notifications;

use App\Models\SupportTicket;
use Illuminate\Notifications\Notification;

/**
 * پاسخِ تیمِ پشتیبانی یا تغییرِ وضعیتِ تیکت، برای مالکِ همان تیکت (۱۴/۴؛ سندِ اولیه ۱۱.۶، سندِ سوپر ادمین ۶۸).
 *
 * اعلانِ **حسابی** است، نه مجتمعی (`complexId` ندارد): تیکت مالِ حساب است و در هر زمینه‌ای که کاربر باشد به آن
 * می‌رسد. متنِ پاسخ در اعلان نیست — فقط شماره و عنوان؛ متن در صفحه‌ی خودِ تیکت، پس از ورود (۱۰: اطلاعاتِ حساس در
 * اعلان و کش نه). پیامک نه، مثلِ پاسخِ بازخورد.
 */
class SupportTicketNotification extends Notification
{
    public const REPLIED = 'replied';

    public const STATUS = 'status';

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
            'type' => 'support.ticket_'.$this->event,
            'title' => $this->event === self::REPLIED
                ? 'پاسخ جدید پشتیبانی'
                : 'وضعیت تیکت شما: '.$this->ticket->status->label(),
            'body' => $this->ticket->title,
            'ticketId' => $this->ticket->id,
            // فقط در داشبوردی که تیکت از آن ثبت شده
            'complexId' => (int) $this->ticket->complex_id,
        ];
    }
}
