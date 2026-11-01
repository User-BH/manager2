<?php

namespace App\Services\Account;

use App\Enums\ManagerPermission;
use App\Enums\ResidentRelation;
use App\Enums\UserRole;
use App\Exceptions\DomainException;
use App\Models\Complex;
use App\Models\ComplexMembership;
use App\Models\ManagerTransfer;
use App\Models\User;
use App\Notifications\ManagerTransferNotification;
use App\Services\Auth\OtpService;
use App\Support\Audit;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * انتقالِ مدیریتِ اصلی (مرحلهٔ ۱۴/۱؛ تصمیمِ پ۵).
 *
 *   ① مدیرِ اصلی یکی از اعضای فعالِ همان مجتمع را برمی‌گزیند — یک انتقالِ باز برای هر مجتمع (`pending_key`).
 *   ② هر طرف با کدِ پیامکیِ **شماره‌ی خودش** تأیید می‌کند؛ گیرنده هم‌زمان می‌گوید مدیرِ اصلیِ قبلی مدیرِ فرعی شود یا
 *      ساکنِ عادی (فقط اگر هنوز واحدی در همان مجتمع دارد).
 *   ③ با تأییدِ دوم، زیرِ قفلِ هر دو عضویت دوباره سنجیده می‌شود (فرستنده هنوز اصلی؟ گیرنده هنوز عضوِ فعال؟) و همه‌ی
 *      تغییرها در یک تراکنش: یا همه، یا هیچ. کلیدِ یکتای `primary_key` نمی‌گذارد لحظه‌ای دو مدیرِ اصلی باشند.
 *
 * درخواستِ کهنه (پس از `TTL_MINUTES`) بسته می‌شود و پذیرفته نیست.
 */
final class ManagerTransferService
{
    public function __construct(
        private readonly ManagerAuthority $authority,
        private readonly MembershipLedger $ledger,
        private readonly OtpService $otp,
    ) {}

    public function start(User $primary, User $target, Complex $complex): ManagerTransfer
    {
        if (! $this->authority->isPrimary($primary, $complex->id)) {
            throw new DomainException('فقط مدیرِ اصلی می‌تواند مدیریتِ اصلی را واگذار کند.', 'manager.primary_only', 403);
        }
        if ($target->id === $primary->id) {
            throw DomainException::invalid('مدیریتِ اصلی را نمی‌شود به خودتان واگذار کنید.', 'manager.transfer_self');
        }
        if (! ComplexMembers::has($target, $complex->id, ComplexMembership::ROLES) || ! $target->is_active) {
            throw DomainException::invalid('گیرنده باید عضوِ فعالِ همین مجتمع باشد.', 'manager.transfer_not_member');
        }

        $this->expireStale($complex->id);

        try {
            $transfer = DB::transaction(function () use ($primary, $target, $complex): ManagerTransfer {
                $transfer = (new ManagerTransfer)->forceFill([
                    'complex_id' => $complex->id,
                    'from_user_id' => $primary->id,
                    'to_user_id' => $target->id,
                    'status' => ManagerTransfer::PENDING,
                    'pending_key' => (string) $complex->id,
                    'expires_at' => now()->addMinutes(ManagerTransfer::TTL_MINUTES),
                ]);
                $transfer->save();

                return $transfer;
            });
        } catch (UniqueConstraintViolationException) {
            throw DomainException::conflict('یک درخواستِ انتقالِ باز برای این مجتمع هست؛ اول آن را لغو کنید.', 'manager.transfer_open');
        }

        Audit::log('manager.transfer_requested', 'درخواستِ واگذاریِ مدیریتِ اصلی', $transfer, [
            'complex_id' => $complex->id, 'from' => $primary->id, 'to' => $target->id,
        ]);
        $target->notify(new ManagerTransferNotification($transfer, ManagerTransferNotification::REQUESTED, $complex->name));

        return $transfer;
    }

    /** کدِ پیامکی به شماره‌ی **همین** طرف — نه شماره‌ای که در درخواست آمده @return array{ok:bool, dev_code:?string, error:?string} */
    public function requestCode(ManagerTransfer $transfer, User $party): array
    {
        $this->assertOpenFor($transfer, $party);

        return $this->otp->request((string) $party->phone);
    }

    public function confirm(ManagerTransfer $transfer, User $party, string $code, ?string $previousRole = null): ManagerTransfer
    {
        $this->assertOpenFor($transfer, $party);

        if (! preg_match('/^\d{6}$/', $code) || ! $this->otp->verify((string) $party->phone, $code)) {
            throw DomainException::invalid('کدِ تأیید نادرست یا منقضی است.', 'manager.transfer_code', ['code' => ['کدِ تأیید نادرست یا منقضی است.']]);
        }

        $isTarget = $party->id === $transfer->to_user_id;
        if ($isTarget && ! in_array($previousRole, [ManagerTransfer::BECOMES_SUB_MANAGER, ManagerTransfer::BECOMES_RESIDENT], true)) {
            throw DomainException::invalid('بگویید مدیرِ اصلیِ قبلی مدیرِ فرعی شود یا ساکنِ عادی.', 'manager.transfer_previous_role', [
                'previous_role' => ['یکی از دو گزینه را برگزینید.'],
            ]);
        }

        return DB::transaction(function () use ($transfer, $isTarget, $previousRole): ManagerTransfer {
            $row = ManagerTransfer::withoutGlobalScopes()->lockForUpdate()->findOrFail($transfer->id);
            if (! $row->isOpen()) {
                throw DomainException::conflict('این درخواستِ انتقال دیگر باز نیست.', 'manager.transfer_closed');
            }

            $row->forceFill($isTarget
                ? ['to_confirmed_at' => now(), 'previous_role' => $previousRole]
                : ['from_confirmed_at' => now()])->save();

            if ($row->from_confirmed_at !== null && $row->to_confirmed_at !== null) {
                $this->complete($row);
            }

            return $row;
        }, attempts: 3);
    }

    public function cancel(ManagerTransfer $transfer, User $party): ManagerTransfer
    {
        $this->assertOpenFor($transfer, $party);

        $transfer->forceFill(['status' => ManagerTransfer::CANCELED, 'pending_key' => null])->save();
        Audit::log('manager.transfer_canceled', 'لغوِ درخواستِ واگذاریِ مدیریتِ اصلی', $transfer, ['by' => $party->id]);

        return $transfer;
    }

    /** انتقالِ بازِ این مجتمع، اگر این حساب یکی از دو طرفش است */
    public function openFor(User $user, int $complexId): ?ManagerTransfer
    {
        $this->expireStale($complexId);

        return ManagerTransfer::withoutGlobalScopes()->with(['from:id,name,phone', 'to:id,name,phone'])
            ->where('complex_id', $complexId)->where('status', ManagerTransfer::PENDING)
            ->where(fn ($q) => $q->where('from_user_id', $user->id)->orWhere('to_user_id', $user->id))
            ->first();
    }

    /** آیا مدیرِ اصلیِ فعلی پس از انتقال می‌تواند «ساکنِ عادی» شود؟ — فقط با واحدِ فعلی در همان مجتمع */
    public function residentRelationOf(User $user, int $complexId): ?UserRole
    {
        $relation = DB::table('unit_user')->where('complex_id', $complexId)->where('user_id', $user->id)
            ->where('is_current', true)->orderByRaw("relation = 'owner' desc")->value('relation');

        return match ($relation) {
            ResidentRelation::Owner->value => UserRole::Owner,
            ResidentRelation::Tenant->value => UserRole::Tenant,
            default => null,
        };
    }

    /** زیرِ قفل؛ از درونِ تراکنشِ `confirm` */
    private function complete(ManagerTransfer $row): void
    {
        $complexId = $row->complex_id;
        $from = User::withoutGlobalScopes()->findOrFail($row->from_user_id);
        $to = User::withoutGlobalScopes()->findOrFail($row->to_user_id);

        $memberships = ComplexMembership::withoutGlobalScopes()->live()->where('complex_id', $complexId)
            ->whereIn('user_id', [$from->id, $to->id])->lockForUpdate()->get()->keyBy('user_id');

        if (! ($memberships[$from->id]->is_primary ?? false)) {
            throw DomainException::conflict('فرستنده دیگر مدیرِ اصلیِ این مجتمع نیست.', 'manager.transfer_stale');
        }
        if (! isset($memberships[$to->id]) || ! $to->is_active) {
            throw DomainException::conflict('گیرنده دیگر عضوِ فعالِ این مجتمع نیست.', 'manager.transfer_stale');
        }

        $residentRole = $row->previous_role === ManagerTransfer::BECOMES_RESIDENT ? $this->residentRelationOf($from, $complexId) : null;
        if ($row->previous_role === ManagerTransfer::BECOMES_RESIDENT && $residentRole === null) {
            throw DomainException::invalid('مدیرِ اصلیِ فعلی واحدی در این مجتمع ندارد تا ساکنِ عادی شود؛ «مدیرِ فرعی» را برگزینید.', 'manager.transfer_no_unit');
        }

        // ① گیرنده مدیر می‌شود (اگر نبود)؛ ② اصلی از فرستنده برداشته و ③ به گیرنده داده می‌شود — کلیدِ یکتا ترتیب را می‌خواهد
        if ($memberships[$to->id]->role !== UserRole::ComplexAdmin) {
            $this->ledger->changeRole($to, UserRole::ComplexAdmin, $from, $complexId);
        }
        DB::table('complex_memberships')->where('id', $memberships[$from->id]->id)
            ->update(['is_primary' => false, 'primary_key' => null, 'permissions' => json_encode(ManagerPermission::values()), 'updated_at' => now()]);
        DB::table('complex_memberships')->where('id', $memberships[$to->id]->id)
            ->update(['is_primary' => true, 'primary_key' => (string) $complexId, 'permissions' => null, 'updated_at' => now()]);

        if ($residentRole !== null) {
            $this->ledger->changeRole($from, $residentRole, $to, $complexId);
        }

        $row->forceFill(['status' => ManagerTransfer::COMPLETED, 'pending_key' => null, 'completed_at' => now()])->save();

        Audit::log('manager.primary_transferred', 'واگذاریِ مدیریتِ اصلی', $row, [
            'complex_id' => $complexId, 'from' => $from->id, 'to' => $to->id, 'previous_becomes' => $row->previous_role,
        ]);

        $name = (string) DB::table('complexes')->where('id', $complexId)->value('name');
        foreach ([$from, $to] as $party) {
            $party->notify(new ManagerTransferNotification($row, ManagerTransferNotification::COMPLETED, $name));
        }
    }

    private function assertOpenFor(ManagerTransfer $transfer, User $party): void
    {
        if (! in_array($party->id, [$transfer->from_user_id, $transfer->to_user_id], true)) {
            throw new DomainException('این درخواست مالِ شما نیست.', 'manager.transfer_not_party', 404);
        }

        $this->expireStale($transfer->complex_id);
        $transfer->refresh();

        if (! $transfer->isOpen()) {
            throw DomainException::conflict('این درخواستِ انتقال دیگر باز نیست.', 'manager.transfer_closed');
        }
    }

    private function expireStale(int $complexId): void
    {
        ManagerTransfer::withoutGlobalScopes()->where('complex_id', $complexId)->where('status', ManagerTransfer::PENDING)
            ->where('expires_at', '<=', now())
            ->update(['status' => ManagerTransfer::EXPIRED, 'pending_key' => null, 'updated_at' => now()]);
    }
}
