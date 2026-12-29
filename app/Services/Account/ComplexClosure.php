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
 * حذفِ مجتمع به دستِ نخستین مدیرش («جزئیات ۵»، بندِ ۳).
 *
 * داشبوردِ مدیران و واحدها همان لحظه می‌رود: همه‌ی عضویت‌ها پایان می‌یابد، دعوت‌ها و لینک‌ها بسته می‌شود و مجتمع از منوی آدمکِ
 * همه حذف می‌شود. ردیفِ مجتمع و سوابقِ مالی‌اش پاک نمی‌شود (`KeepsHistory`، بندِ ۷۹)؛ فقط سوپر ادمین می‌بیندش و هیچ‌کس دوباره
 * بازش نمی‌کند.
 */
final class ComplexClosure
{
    public function __construct(
        private readonly ManagerAuthority $authority,
        private readonly MembershipLedger $ledger,
        private readonly TenureService $tenures,
    ) {}

    public function close(User $by, int $complexId): void
    {
        [$name, $others] = DB::transaction(function () use ($by, $complexId): array {
            $complex = Complex::query()->whereKey($complexId)->lockForUpdate()->firstOrFail();
            // زیرِ قفل: شاید همین لحظه از مدیریت خارج شده یا مجتمع را در تبِ دیگری حذف کرده باشد
            if ($complex->closed_at !== null || $complex->founder_id !== $by->id || ! $this->authority->isPrimary($by, $complexId)) {
                throw new DomainException('فقط نخستین مدیر اصلی مجتمع می‌تواند آن را حذف کند.', 'complex.founder_only', 403);
            }

            $complex->forceFill([
                'closed_at' => now(),
                'is_active' => false,
                'suspended_at' => now(),
                'suspension_reason' => 'به درخواست نخستین مدیر حذف شد.',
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

            Audit::log('complex.closed', 'حذف مجتمع به دست نخستین مدیر', $complex, ['by' => $by->id, 'members' => $members->count()], $complexId);

            return [$complex->name, $members->where('id', '!=', $by->id)->values()];
        }, attempts: 3);

        rescue(fn () => Notification::send($others, new ComplexClosedNotification($name)));
    }
}
