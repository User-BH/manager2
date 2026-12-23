<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\ComplexMembership;
use App\Models\User;
use App\Services\Account\ComplexMembers;
use App\Support\ComplexResolver;

/**
 * دسترسی به حسابِ کاربرانِ دیگر — مدیران و ساکنان.
 *
 * جایگزینِ متدهای `guard()` در `ManagerController` و `ResidentController` که
 * هرکدام نسخه‌ی کمی متفاوتِ خودشان را از یک قاعده داشتند. همان واگرایی که
 * Policy برای جلوگیری‌اش هست: دو پیاده‌سازی از یک قاعده، دیر یا زود یکی‌شان
 * به‌روز نمی‌شود.
 *
 * ─── از عضویت، نه از زمینه‌ی فعالِ هدف (مرحلهٔ ۱۰ · فاز ۳) ─────────────────────
 * یک حساب می‌تواند در چند مجتمع عضو باشد و `complex_id` و `role` ِ او فقط مجتمعی است
 * که **خودش** الان در آن کار می‌کند. پس قاعده عضویتِ هدف را در مجتمعِ جاریِ **کنشگر**
 * می‌سنجد: مدیرِ ب که الان در الف است همچنان مدیرِ ب است و مدیرانِ ب او را می‌بینند؛
 * کسی که در الف مالک و در ب مدیر است، در الف «مدیر» نیست.
 */
class UserPolicy
{
    /**
     * تعیینِ مدیرِ اصلی و فرعی (۱۶/۷): فقط مدیرِ اصلی، و فقط برای عضوِ همان مجتمع. ادمینِ کل هم از مجتمعی که برگزیده.
     */
    public function appointManager(User $user, User $member): bool
    {
        $complexId = ComplexResolver::idFor($user);

        return $complexId !== null && $user->isAdmin()
            && ComplexMembers::has($member, $complexId, ComplexMembership::ROLES, withSuspended: true);
    }

    /**
     * مدیریتِ یک ساکن: مالک یا مستأجرِ مجتمعِ جاری — فعال یا معلق (۱۰/۶)؛ مدیر باید بتواند عضوِ معلق را
     * دوباره فعال کند یا عضویتش را پایان دهد. عضوِ مجتمعِ دیگر هرگز.
     */
    public function manageResident(User $user, User $resident): bool
    {
        $complexId = ComplexResolver::idFor($user);

        return $complexId !== null && ComplexMembers::has($resident, $complexId, [UserRole::Owner, UserRole::Tenant], withSuspended: true);
    }
}
