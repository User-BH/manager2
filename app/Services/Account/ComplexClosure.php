<?php

namespace App\Services\Account;

use App\Exceptions\DomainException;
use App\Models\Complex;
use App\Models\ComplexInvitation;
use App\Models\ComplexMembership;
use App\Models\Subscription;
use App\Models\User;
use App\Notifications\ComplexClosedNotification;
use App\Services\Units\TenureService;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * حذفِ مجتمع — فقط به دستِ سوپر ادمین («جزئیات ۶»، بندِ ۴؛ جایگزینِ «جزئیات ۵»، بندِ ۳: مدیرِ مجتمع دیگر این اختیار را ندارد).
 *
 * داشبوردِ مدیران و واحدها همان لحظه می‌رود: همه‌ی عضویت‌ها پایان می‌یابد، دعوت‌ها و لینک‌ها بسته می‌شود و مجتمع از منوی آدمکِ
 * همه حذف می‌شود. ردیفِ مجتمع و سوابقِ مالی‌اش پاک نمی‌شود (`KeepsHistory`، بندِ ۷۹)؛ فقط سوپر ادمین می‌بیندش و هیچ‌کس دوباره
 * بازش نمی‌کند.
 */
final class ComplexClosure
{
    public function __construct(
        private readonly MembershipLedger $ledger,
        private readonly TenureService $tenures,
        private readonly DeletionHistory $history,
    ) {}

    /** @return int شمارِ کسانی که داشبوردشان بسته شد */
    public function close(User $by, int $complexId, ?string $reason = null): int
    {
        [$name, $members] = DB::transaction(function () use ($by, $complexId, $reason): array {
            $complex = Complex::query()->whereKey($complexId)->lockForUpdate()->firstOrFail();
            // زیرِ قفل: شاید همین لحظه در تبِ دیگری حذف شده باشد
            if ($complex->closed_at !== null) {
                throw DomainException::conflict('این مجتمع قبلاً حذف شده است.', 'complex.closed');
            }

            $this->history->complex($by, $complex, $reason);
            $complex->forceFill([
                'closed_at' => now(),
                'is_active' => false,
                'suspended_at' => now(),
                'suspension_reason' => $reason ?? 'ساکنا این مجتمع را حذف کرد.',
                'join_code' => null, 'join_code_created_at' => null,
                'invite_code' => null, 'invite_code_created_at' => null,
            ])->save();

            Subscription::query()->where('complex_id', $complexId)->where('status', 'active')->update(['status' => 'canceled']);
            ComplexInvitation::query()->where('complex_id', $complexId)->where('status', ComplexInvitation::PENDING)
                ->get()->each(fn (ComplexInvitation $row) => $row->close(ComplexInvitation::REVOKED));

            // عضوی که حسابش الان روی مجتمعِ دیگری است هم عضوِ همین‌جاست
            $members = User::withoutGlobalScopes()->whereIn('id', ComplexMembership::query()->live()->where('complex_id', $complexId)->select('user_id'))
                ->orderBy('id')->get();
            foreach ($members as $member) {
                $this->tenures->endAllFor($member, null, $complexId);
                $this->ledger->end($member, ComplexMembership::END_CLOSED, $by, $complexId);
            }

            Audit::log('complex.closed', 'حذف مجتمع «'.$complex->name.'»', $complex, ['by' => $by->id, 'members' => $members->count(), 'reason' => $reason], $complexId);

            return [$complex->name, $members];
        }, attempts: 3);

        rescue(fn () => Notification::send($members, new ComplexClosedNotification($name)));

        return $members->count();
    }
}
