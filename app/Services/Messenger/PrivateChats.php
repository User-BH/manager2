<?php

namespace App\Services\Messenger;

use App\Enums\UserRole;
use App\Exceptions\DomainException;
use App\Models\Complex;
use App\Models\Conversation;
use App\Models\User;
use App\Services\Account\ComplexMembers;
use Illuminate\Support\Facades\DB;

/**
 * گفت‌وگوی خصوصی با نویسنده‌ی یک پیام («جزئیات ۶»، بندِ ۲) — کلیک روی نام یا تصویرِ او.
 *
 *   مدیر ← عضو        همان گفت‌وگوی «عضو با مدیریت»، تا دو جا برای یک حرف نباشد
 *   عضو ← مدیر        «مدیریت ساختمان»ِ خودش
 *   مالک ↔ مستأجر      همان گفت‌وگوی همیشگیِ آن دو در واحدشان
 *   دو عضوِ دیگر، دو مدیر   گفت‌وگوی تازه‌ی `direct`، که هیچ‌کسِ دیگر نمی‌بیند
 */
final class PrivateChats
{
    public function __construct(private readonly ConversationDirectory $directory) {}

    public function between(Complex $complex, User $viewer, User $other): Conversation
    {
        $role = ComplexMembers::roleOf($other, $complex->id);

        if ($role === null || $viewer->id === $other->id) {
            throw DomainException::invalid('این فرد دیگر عضو این مجتمع نیست.', 'messenger.person_unavailable');
        }

        $otherManages = $role === UserRole::ComplexAdmin;

        return match (true) {
            $viewer->isAdmin() && ! $otherManages => $this->directory->userThread($complex, $other),
            ! $viewer->isAdmin() && $otherManages => $this->directory->userThread($complex, $viewer),
            // مدیرِ سامانه عضوِ مجتمع نیست و گفت‌وگوی خصوصی با مدیر ندارد؛ راهش پشتیبانی است
            $viewer->isSuperAdmin() => throw DomainException::invalid('با مدیر مجتمع از پشتیبانی گفت‌وگو کنید.', 'messenger.person_unavailable'),
            default => $this->pair($complex, $viewer, $other) ?? $this->directory->directThread($complex, $viewer->id, $other->id),
        };
    }

    private function pair(Complex $complex, User $viewer, User $other): ?Conversation
    {
        $shared = DB::table('unit_user as mine')
            ->join('unit_user as theirs', 'theirs.unit_id', '=', 'mine.unit_id')
            ->where('mine.complex_id', $complex->id)->where('mine.user_id', $viewer->id)->where('mine.is_current', true)
            ->where('theirs.user_id', $other->id)->where('theirs.is_current', true)
            ->where(fn ($q) => $q
                ->where(fn ($o) => $o->where('mine.relation', 'owner')->where('theirs.relation', 'tenant'))
                ->orWhere(fn ($t) => $t->where('mine.relation', 'tenant')->where('theirs.relation', 'owner')))
            ->orderBy('mine.unit_id')
            ->first(['mine.unit_id', 'mine.relation']);

        if ($shared === null) {
            return null;
        }

        return $shared->relation === 'owner'
            ? $this->directory->pairThread($complex, (int) $shared->unit_id, $viewer->id, $other->id)
            : $this->directory->pairThread($complex, (int) $shared->unit_id, $other->id, $viewer->id);
    }
}
