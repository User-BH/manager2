<?php

namespace App\Services\Account;

use App\Enums\ManagerPermission;
use App\Enums\ResidentRelation;
use App\Enums\UserRole;
use App\Exceptions\DomainException;
use App\Http\Middleware\SetCurrentComplex;
use App\Models\Complex;
use App\Models\ComplexMembership;
use App\Models\UnitDeclaration;
use App\Models\User;
use App\Notifications\ManagerRoleNotification;
use App\Services\Units\UnitDeclarations;
use App\Support\Audit;
use App\Support\ComplexResolver;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * مدیرانِ مجتمع (مرحلهٔ ۱۴/۱؛ از ۱۶/۷ طبقِ سندِ مدیر، «مدیران مجتمع»).
 *
 *   مدیرِ اصلی   عضویتِ `complex_admin`. می‌تواند چند نفر باشد، همه هم‌رده: داشبوردِ مدیر و همه‌ی اختیارات.
 *   مدیرِ فرعی   مالک یا مستأجری که یک یا چند مجوز (`ManagerPermission`) دارد. داشبوردش همان داشبوردِ واحد می‌ماند و فقط
 *                همان بخش‌ها برایش باز می‌شوند.
 *
 * مجوز روی **عضویت** است، نه روی حساب: همان حساب در مجتمعِ دیگر مجوزِ دیگری دارد و پایانِ عضویت مجوز را با خودش می‌بندد.
 * هر بار از دیتابیس خوانده می‌شود — کش یا نشستی نیست که مجوزِ لغوشده را زنده نگه دارد: درخواستِ بعدی همان لحظه رد می‌شود.
 *
 * همه‌ی تغییرها زیرِ قفلِ ردیفِ مجتمع‌اند، پس دو مدیرِ اصلی نمی‌توانند هم‌زمان یکدیگر را خارج کنند و مجتمع را بی مدیر بگذارند.
 */
final class ManagerAuthority
{
    /** سقفِ مدیرانِ اصلیِ یک مجتمع («جزئیات ۱»، بندِ ۱۲) */
    public const MAX_PRIMARIES = 5;

    public function __construct(
        private readonly MembershipLedger $ledger,
        private readonly UnitDeclarations $declarations,
    ) {}

    public function membership(User $user, int $complexId): ?ComplexMembership
    {
        return ComplexMembership::withoutGlobalScopes()->active()
            ->where('user_id', $user->id)->where('complex_id', $complexId)
            ->first();
    }

    public function isPrimary(User $user, int $complexId): bool
    {
        return $this->membership($user, $complexId)?->role === UserRole::ComplexAdmin;
    }

    /** @return list<string> سوپر ادمین و مدیرِ اصلی همه؛ عضوِ واحد فقط آنچه گرفته؛ غیرِ عضو هیچ */
    public function permissionsOf(User $user, int $complexId): array
    {
        if ($user->isSuperAdmin()) {
            return ManagerPermission::values();
        }

        $membership = $this->membership($user, $complexId);

        return $membership === null ? [] : self::granted($membership->role, $membership->permissions);
    }

    /** @return list<string> */
    public static function granted(UserRole $role, mixed $stored): array
    {
        return $role === UserRole::ComplexAdmin
            ? ManagerPermission::values()
            : array_values(array_intersect(ManagerPermission::values(), is_array($stored) ? $stored : []));
    }

    /**
     * آیا **کاربرِ همین درخواست** در مجتمعِ جاری این کار را می‌تواند؟ از همان ردیفِ عضویتی که `SetCurrentComplex` همین
     * درخواست خواند، بی کوئریِ تازه؛ بیرون از آن از دیتابیس.
     */
    public function allows(User $user, ManagerPermission ...$any): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        $complexId = ComplexResolver::idFor($user);
        if ($complexId === null) {
            return false;
        }

        $known = request()->attributes->get(SetCurrentComplex::MANAGER);
        $granted = is_array($known) && $known['complex_id'] === $complexId && $known['user_id'] === $user->id
            ? self::granted($user->role, $known['permissions'])
            : $this->permissionsOf($user, $complexId);

        return array_intersect(array_column($any, 'value'), $granted) !== [];
    }

    /** زیرِ قفلِ مجتمع هم درست است: از خودِ دیتابیس خوانده می‌شود، نه از مدلی که شاید کهنه باشد */
    public function isFounder(User $user, int $complexId): bool
    {
        return Complex::withoutGlobalScopes()->whereKey($complexId)->where('founder_id', $user->id)->exists();
    }

    /** قدیمی‌ترین مدیرِ اصلی — برای جایی که یک نام لازم است (کارتِ داشبورد) */
    public function primaryOf(int $complexId): ?User
    {
        $userId = ComplexMembership::withoutGlobalScopes()->active()
            ->where('complex_id', $complexId)->where('role', UserRole::ComplexAdmin->value)
            ->orderBy('started_at')->orderBy('id')->value('user_id');

        return $userId === null ? null : User::withoutGlobalScopes()->find($userId);
    }

    /** عضو را هم‌رده‌ی مدیرِ اصلی می‌کند؛ داشبوردش در درخواستِ بعدی داشبوردِ مدیر است */
    public function promote(User $by, User $member, Complex $complex): void
    {
        $this->change($by, $member, $complex, function (ComplexMembership $membership) use ($by, $member, $complex): string {
            if ($membership->role === UserRole::ComplexAdmin) {
                throw DomainException::conflict('این فرد همین حالا مدیر اصلی است.', 'manager.already_primary');
            }
            if ($membership->status !== ComplexMembership::ACTIVE || $membership->disabled_at !== null || ! $member->is_active) {
                throw DomainException::invalid('عضو غیرفعال مدیر نمی‌شود؛ اول از «ساکنین» فعالش کنید.', 'manager.member_inactive');
            }
            $primaries = ComplexMembership::withoutGlobalScopes()->live()->where('complex_id', $complex->id)
                ->where('role', UserRole::ComplexAdmin->value)->count();
            if ($primaries >= self::MAX_PRIMARIES) {
                throw DomainException::conflict('هر مجتمع حداکثر '.self::MAX_PRIMARIES.' مدیر اصلی دارد؛ برای افزودن این فرد، اول یکی از مدیران اصلی را از مدیریت خارج کنید.', 'manager.primary_limit');
            }

            // مدیرِ اصلی از شمارِ اعضا بیرون است، پس جایش در واحد هم باز می‌شود
            $this->declarations->release($member, $complex);
            $this->ledger->changeRole($member, UserRole::ComplexAdmin, $by, $complex->id);
            // پس از تغییرِ نقش: وگرنه خودش دوباره همان جا را می‌گرفت
            $this->declarations->reconcile($complex);
            Audit::log('manager.promoted', 'افزودن مدیر اصلی', $member, ['complex_id' => $complex->id, 'by' => $by->id]);

            return ManagerRoleNotification::PROMOTED;
        });
    }

    /**
     * مدیرِ اصلی را به عضوِ واحد برمی‌گرداند. نخستین مدیرِ مجتمع را هیچ‌کسِ دیگر خارج نمی‌کند («جزئیات ۳»، بندِ ۱۱) و فقط **او**
     * می‌تواند خودش کنار برود («جزئیات ۵»، بندِ ۳)؛ آن‌وقت دومین مدیر نخستین می‌شود (`MembershipLedger::passFounder`).
     */
    public function demote(User $by, User $member, Complex $complex): void
    {
        $this->change($by, $member, $complex, function (ComplexMembership $membership) use ($by, $member, $complex): string {
            if ($membership->role !== UserRole::ComplexAdmin) {
                throw DomainException::conflict('این فرد مدیر اصلی نیست.', 'manager.not_primary');
            }
            $founder = $this->isFounder($member, $complex->id);
            if ($by->id === $member->id && ! $founder) {
                throw DomainException::invalid('خودتان را نمی‌توانید از مدیریت خارج کنید؛ مدیر اصلی دیگری باید این کار را بکند.', 'manager.self');
            }
            if ($by->id !== $member->id && $founder) {
                throw DomainException::invalid('نخستین مدیر مجتمع از مدیریت خارج نمی‌شود.', 'manager.founder');
            }
            $this->assertNotLast($member, $complex->id);

            $this->ledger->changeRole($member, $this->unitRoleOf($member, $complex->id), $by, $complex->id);
            // دوباره عضوِ واحد است: اگر جای قبلی‌اش هنوز خالی باشد به همان واحد برمی‌گردد
            $this->declarations->reconcile($complex);
            Audit::log('manager.demoted', 'خارج کردن از مدیریت اصلی', $member, ['complex_id' => $complex->id, 'by' => $by->id]);

            return ManagerRoleNotification::DEMOTED;
        });
    }

    /**
     * مجوزهای مدیرِ فرعی. فهرستِ خالی یعنی از مدیریتِ فرعی خارج شد.
     *
     * @param  list<string>  $permissions
     */
    public function setPermissions(User $by, User $member, Complex $complex, array $permissions): void
    {
        $this->change($by, $member, $complex, function (ComplexMembership $membership) use ($by, $member, $complex, $permissions): ?string {
            if ($membership->role === UserRole::ComplexAdmin) {
                throw DomainException::invalid('مدیر اصلی همه‌ی دسترسی‌ها را دارد و مجوزش تغییر نمی‌کند.', 'manager.primary_permissions');
            }

            $before = self::granted($membership->role, $membership->permissions);
            $after = array_values(array_intersect(ManagerPermission::values(), $permissions));
            if ($before === $after) {
                return null;
            }

            $membership->forceFill([
                'permissions' => $after === [] ? null : $after,
                // شرحِ وظایف مالِ مدیر است؛ با رفتنِ آخرین مجوز می‌رود
                ...($after === [] ? ['manager_duties' => null] : []),
            ])->save();

            Audit::log('manager.permissions_changed', 'تغییر مجوزهای مدیر فرعی', $member, [
                'complex_id' => $complex->id,
                'by' => $by->id,
                'added' => array_values(array_diff($after, $before)),
                'removed' => array_values(array_diff($before, $after)),
            ]);

            return $after === [] ? ManagerRoleNotification::REVOKED : ManagerRoleNotification::PERMISSIONS;
        });
    }

    /** «فقط مدیر میتواند برای هر مدیر یک توضیح و شرح وظایف دیگری بنویسد» */
    public function setDuties(User $by, User $member, Complex $complex, ?string $duties): void
    {
        $this->change($by, $member, $complex, function (ComplexMembership $membership) use ($by, $member, $complex, $duties): null {
            if (self::granted($membership->role, $membership->permissions) === []) {
                throw DomainException::invalid('این فرد مدیر این مجتمع نیست.', 'manager.not_manager');
            }

            $membership->forceFill(['manager_duties' => $duties])->save();
            Audit::log('manager.duties_changed', 'ویرایش شرح وظایف مدیر', $member, ['complex_id' => $complex->id, 'by' => $by->id]);

            return null;
        });
    }

    /** مجتمع بی مدیرِ اصلی نمی‌ماند؛ زیرِ قفلِ ردیفِ مجتمع صدا زده می‌شود */
    public function assertNotLast(User $member, int $complexId): void
    {
        $others = ComplexMembership::withoutGlobalScopes()->active()->where('complex_id', $complexId)
            ->where('role', UserRole::ComplexAdmin->value)->where('user_id', '!=', $member->id)
            ->whereHas('user', fn ($q) => $q->withoutGlobalScopes()->where('is_active', true))->exists();

        if (! $others) {
            throw DomainException::invalid('مجتمع باید حداقل یک مدیر اصلی داشته باشد؛ اول یک نفر دیگر را مدیر اصلی کنید.', 'manager.last_primary');
        }
    }

    /** @param  Closure(ComplexMembership): ?string  $apply  رویدادِ اعلان، یا null */
    private function change(User $by, User $member, Complex $complex, Closure $apply): void
    {
        $event = DB::transaction(function () use ($by, $member, $complex, $apply): ?string {
            Complex::withoutGlobalScopes()->whereKey($complex->id)->lockForUpdate()->firstOrFail();

            // زیرِ قفل دوباره: شاید همین لحظه خودش از مدیریت خارج شده باشد
            if (! $by->isSuperAdmin() && ! $this->isPrimary($by, $complex->id)) {
                throw new DomainException('فقط مدیر اصلی مجتمع مدیران را تعیین می‌کند.', 'manager.primary_only', 403);
            }

            $membership = ComplexMembership::withoutGlobalScopes()->live()
                ->where('user_id', $member->id)->where('complex_id', $complex->id)->lockForUpdate()->first();
            if ($membership === null) {
                throw new DomainException('این فرد عضو این مجتمع نیست.', 'manager.not_member', 404);
            }

            return $apply($membership);
        }, attempts: 3);

        if ($event !== null && $by->id !== $member->id) {
            rescue(fn () => $member->notify(new ManagerRoleNotification($event, $complex->id, $complex->name)));
        }
    }

    /** نسبتِ کسی که از مدیریتِ اصلی خارج می‌شود: از واحدِ فعلی، یا از فرمی که خودش پر کرده؛ بی هیچ‌کدام مالک */
    private function unitRoleOf(User $user, int $complexId): UserRole
    {
        $relation = DB::table('unit_user')->where('complex_id', $complexId)->where('user_id', $user->id)
            ->where('is_current', true)->orderByRaw("relation = 'owner' desc")->value('relation')
            ?? UnitDeclaration::withoutGlobalScopes()->where('complex_id', $complexId)->where('user_id', $user->id)->toBase()->value('relation');

        return $relation === ResidentRelation::Tenant->value ? UserRole::Tenant : UserRole::Owner;
    }
}
