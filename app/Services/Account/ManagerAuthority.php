<?php

namespace App\Services\Account;

use App\Enums\ManagerPermission;
use App\Enums\UserRole;
use App\Exceptions\DomainException;
use App\Models\ComplexMembership;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * مدیرِ اصلی و مجوزِ مدیرِ فرعی (مرحلهٔ ۱۴/۱؛ سندِ مدیر ۱۰؛ تصمیم‌های پ۴ و پ۱۱).
 *
 * مجوز روی **عضویتِ مدیریتی** است، نه روی حساب: همان حساب در مجتمعِ دیگر مجوزِ دیگری دارد، و پایانِ نقشِ مدیریتی
 * مجوزها را با خودِ عضویت می‌بندد. هر بار از دیتابیس خوانده می‌شود — کش یا نشستی نیست که مجوزِ لغوشده را زنده نگه
 * دارد (۱۰.۴): درخواستِ بعدی همان لحظه رد می‌شود.
 *
 * یک مدیرِ اصلی برای هر مجتمع با کلیدِ یکتای `primary_key` در دیتابیس. نخستین مدیرِ مجتمع (خریدار در خرید، یا نخستین
 * مدیرِ پذیرفته در مجتمعی که سوپر ادمین ساخته) اصلی می‌شود؛ اگر عضویتِ اصلی به هر دلیلی بسته شود، قدیمی‌ترین مدیرِ
 * فعالِ باقی‌مانده جایش را می‌گیرد تا مجتمع هیچ لحظه بی صاحبِ تنظیمات نماند.
 */
final class ManagerAuthority
{
    public function membership(User $user, int $complexId): ?ComplexMembership
    {
        return ComplexMembership::withoutGlobalScopes()->live()
            ->where('user_id', $user->id)->where('complex_id', $complexId)
            ->where('role', UserRole::ComplexAdmin->value)
            ->first();
    }

    public function isPrimary(User $user, int $complexId): bool
    {
        return (bool) $this->membership($user, $complexId)?->is_primary;
    }

    /** @return list<string> سوپر ادمین و مدیرِ اصلی همه؛ مدیرِ فرعی فقط آنچه گرفته؛ غیرِ مدیر هیچ */
    public function permissionsOf(User $user, int $complexId): array
    {
        if ($user->isSuperAdmin()) {
            return ManagerPermission::values();
        }

        $membership = $this->membership($user, $complexId);

        return match (true) {
            $membership === null => [],
            (bool) $membership->is_primary => ManagerPermission::values(),
            default => array_values(array_intersect(ManagerPermission::values(), (array) ($membership->permissions ?? []))),
        };
    }

    public function can(User $user, int $complexId, ManagerPermission $permission): bool
    {
        return in_array($permission->value, $this->permissionsOf($user, $complexId), true);
    }

    public function primaryOf(int $complexId): ?User
    {
        $userId = ComplexMembership::withoutGlobalScopes()->live()
            ->where('complex_id', $complexId)->where('is_primary', true)->value('user_id');

        return $userId === null ? null : User::withoutGlobalScopes()->find($userId);
    }

    /**
     * مجتمعِ بی مدیرِ اصلی (نخستین مدیر، یا پس از بسته‌شدنِ عضویتِ اصلی): قدیمی‌ترین مدیرِ فعال اصلی می‌شود. هم‌زمانی را
     * کلیدِ یکتا می‌گیرد؛ برنده‌ی دوم چیزی عوض نمی‌کند.
     */
    public function ensurePrimary(int $complexId): void
    {
        if ($this->primaryOf($complexId) !== null) {
            return;
        }

        $next = ComplexMembership::withoutGlobalScopes()->active()
            ->where('complex_id', $complexId)->where('role', UserRole::ComplexAdmin->value)
            ->orderBy('started_at')->orderBy('id')->first();

        if ($next === null) {
            return;
        }

        try {
            DB::table('complex_memberships')->where('id', $next->id)
                ->update(['is_primary' => true, 'primary_key' => (string) $complexId, 'permissions' => null, 'updated_at' => now()]);
        } catch (UniqueConstraintViolationException) {
            // درخواستِ هم‌زمان زودتر اصلی را گذاشت
        }
    }

    /**
     * مجوزهای مدیرِ فرعی — فقط به دستِ مدیرِ اصلیِ همان مجتمع. مدیرِ اصلی مجوزی ندارد که گرفته شود.
     *
     * @param  list<string>  $permissions
     */
    public function setPermissions(User $primary, User $manager, int $complexId, array $permissions): ComplexMembership
    {
        if (! $this->isPrimary($primary, $complexId)) {
            throw new DomainException('فقط مدیرِ اصلیِ مجتمع مجوزِ مدیران را تعیین می‌کند.', 'manager.primary_only', 403);
        }

        return DB::transaction(function () use ($primary, $manager, $complexId, $permissions): ComplexMembership {
            $membership = ComplexMembership::withoutGlobalScopes()->live()
                ->where('user_id', $manager->id)->where('complex_id', $complexId)
                ->where('role', UserRole::ComplexAdmin->value)->lockForUpdate()->first();

            if ($membership === null) {
                throw new DomainException('این کاربر مدیرِ این مجتمع نیست.', 'manager.not_manager', 404);
            }
            if ($membership->is_primary) {
                throw DomainException::invalid('مدیرِ اصلی همه‌ی دسترسی‌ها را دارد و مجوزش تغییر نمی‌کند.', 'manager.primary_permissions');
            }

            $before = (array) ($membership->permissions ?? []);
            $after = array_values(array_intersect(ManagerPermission::values(), $permissions));

            $membership->forceFill(['permissions' => $after])->save();

            Audit::log('manager.permissions_changed', 'تغییرِ مجوزهای مدیرِ فرعی', $manager, [
                'complex_id' => $complexId,
                'by' => $primary->id,
                'added' => array_values(array_diff($after, $before)),
                'removed' => array_values(array_diff($before, $after)),
            ]);

            return $membership;
        }, attempts: 3);
    }
}
