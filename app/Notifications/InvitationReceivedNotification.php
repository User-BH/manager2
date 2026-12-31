<?php

namespace App\Notifications;

use App\Models\ComplexInvitation;
use App\Support\PublicIdentity;
use Illuminate\Notifications\Notification;

/**
 * دعوتِ مدیرِ یک مجتمع به حسابی که از پیش هست — مرحلهٔ ۱۳ · فاز ۵ (ایرادات ۱۱، بندهای ۳.۳ تا ۳.۷؛ تصمیمِ ۲.۳-۴).
 *
 * **اعلانِ داشبوردِ اولیه:** `complexId` ِ صفر («جزئیات ۷»، بندِ ۸؛ `Notifications::inContext`). مجتمعِ مقصد هنوز زمینه‌ی او نیست و
 * داشبوردِ مجتمع‌های دیگرش هم جایش نیست؛ آن‌جا فقط نشانِ آدمک عددش را دارد.
 *
 * **اعلان ≠ عضویت (بندِ ۳.۵):** این ردیف هیچ اختیاری نمی‌سازد. پذیرش فقط از `InvitationController::accept` است، با
 * کدِ تأییدِ تازه به شماره‌ی خودِ گیرنده، روی دعوتِ **زنده**؛ خواندن، باز کردن یا دیدنِ نامِ مجتمع هیچ‌کدام عضویت نیست.
 *
 * داده‌ها همه از ردیفِ واقعیِ دعوت (`ComplexInvitation`) — نامِ مجتمع، نامِ دعوت‌کننده، نقش و واحد — نه متنِ ثابت.
 */
class InvitationReceivedNotification extends Notification
{
    public function __construct(private readonly ComplexInvitation $invitation) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        $invitation = $this->invitation->loadMissing([
            'complex:id,name',
            'unit' => fn ($q) => $q->withoutGlobalScopes()->select('id', 'unit_number'),
            'inviter' => fn ($q) => $q->withoutGlobalScopes()->select('id', 'name', 'role'),
        ]);

        // مجتمعِ دعوت کلیدِ خارجیِ الزامی است و همیشه هست
        $complex = $invitation->complex->name;
        $role = $invitation->role->label().($invitation->unit ? ' واحد '.$invitation->unit->unit_number : '');
        // دعوتِ سوپر ادمین (مدیرِ مجتمعِ تازه) با نامِ «تیم ساکنا» (۲۰۲۶-۱۰-۳۰)
        $by = match (true) {
            $invitation->inviter?->isSuperAdmin() === true => PublicIdentity::TEAM,
            filled($invitation->inviter?->name) => $invitation->inviter->name.'، مدیر «'.$complex.'»،',
            default => 'مدیر «'.$complex.'»',
        };

        return [
            'type' => 'invitation.received',
            'title' => 'دعوت به «'.$complex.'»',
            'body' => $by.' شما را به‌عنوان '.$role.' دعوت کرده است. برای پاسخ، از منوی حساب به «داشبورد اولیه» بروید.',
            'invitationId' => $invitation->id,
            // دعوت در داشبوردِ اولیه پاسخ می‌گیرد، نه در داشبوردِ مجتمعِ دیگر («جزئیات ۷»، بندِ ۸)
            'complexId' => 0,
        ];
    }
}
