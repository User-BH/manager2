<?php

namespace App\Http\Middleware;

use App\Enums\UserRole;
use App\Models\Complex;
use App\Models\ComplexMembership;
use App\Models\User;
use App\Services\Account\ManagerAuthority;
use App\Support\ComplexResolver;
use App\Support\SessionContext;
use App\Support\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * شناسه‌ی مجتمع فعال را برای این درخواست ثبت می‌کند تا اسکوپ سراسری
 * `ComplexScope` هر مستأجر را جدا نگه دارد.
 *
 * این میدل‌ور در فهرست اولویت (bootstrap/app.php) صراحتاً پیش از
 * SubstituteBindings نشانده شده، وگرنه مدل از روی پارامتر مسیر پیش از
 * مقداردهی اینجا خوانده می‌شد و بدون فیلتر مجتمع برمی‌گشت.
 */
class SetCurrentComplex
{
    /** مجتمعِ جاری که همین‌جا خوانده شد؛ `EnsureComplexActive` دوباره نمی‌خواند. */
    public const COMPLEX = 'sakena.current_complex';

    /**
     * مدیرِ اصلی بودن و مجوزهای همین عضویت (۱۴/۱) از همان کوئریِ عضویت — تا `manager:` برای هر درخواست کوئریِ دوم نزند.
     * فقط برای همین درخواست؛ لغوِ مجوز در درخواستِ بعدی دیده می‌شود.
     */
    public const MANAGER = 'sakena.current_manager';

    /** زمینه‌ی همین درخواست برای کلاینت: «مجتمع:نقش» — رابط اگر جای دیگری بود از نو بار می‌شود (۱۲/۱) */
    public const CONTEXT_HEADER = 'X-Sakena-Context';

    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();

        // ادمینِ کل عضویت ندارد؛ مجتمعِ کاری‌اش انتخابِ نشستِ خودش در پنلِ سیستم است
        if ($user instanceof User && $user->isSuperAdmin()) {
            if ($complexId = ComplexResolver::idFor($user)) {
                app(TenantContext::class)->set($complexId);
            }

            return $next($request);
        }

        if ($user instanceof User && $user->complex_id !== null) {
            return $this->member($request, $next, $user);
        }

        /*
         * کاربرِ واردشده‌ای که به هیچ مجتمعی وصل نیست («حالتِ اولیه»ی R21)
         * باید صریحاً از همه‌ی داده محروم شود.
         *
         * ادمینِ کل استثناست: نبودِ مجتمع برای او یعنی «همه‌ی مجتمع‌ها».
         */
        if ($user instanceof User) {
            if (! $user->isSuperAdmin()) {
                app(TenantContext::class)->denyAll();
            }

            return $next($request);
        }

        /*
         * 🔴 مهمان هم محروم می‌شود — شکافی که فاز ۲ پیدا کرد.
         *
         * ─── چه چیزی باز بود ───────────────────────────────────────────────
         * پیش از این، درخواستِ **بدونِ کاربر** به هیچ‌کدام از دو شاخه
         * نمی‌خورد و زمینه روی `null` می‌ماند. و `null` در `ComplexScope`
         * معنای خطرناکی دارد: **«فیلتر نگذار»**.
         *
         * ⚠️ یعنی هر مسیرِ عمومی‌ای که به یکی از چهارده مدلِ مستأجری برسد،
         * ردیفِ **همه‌ی مجتمع‌ها** را به مهمان می‌داد.
         *
         * امروز چنین مسیری وجود ندارد — سنجیده شد، نه فرض. ولی این یعنی
         * محافظت به «کسی چنین مسیری اضافه نکند» وابسته بود، نه به کد. اولین
         * مسیرِ عمومی‌ای که روزی به قبض یا اطلاعیه دست بزند، بی‌صدا نشت
         * می‌کرد.
         *
         * 🔴 تفاوتِ اینجا با کنسول و صف: آن‌ها اصلاً از میدل‌ورِ HTTP
         * نمی‌گذرند، پس این تغییر کارِ Jobها را خراب نمی‌کند.
         */
        app(TenantContext::class)->denyAll();

        return $next($request);
    }

    /**
     * 🔴 زنجیره‌ی مجوز (مرحلهٔ ۱۰ · فاز ۳؛ از ۱۲/۱ با زمینه‌ی نشست):
     *
     *   حساب ← فعال ← **مجتمعِ این نشست** ← عضویتِ فعال در همان ← **نقشِ همان عضویت** ← policy
     *
     * - پیش‌فرضِ حساب (`complex_id`، `role`) باید خودش عضویتِ فعالِ هم‌خوان داشته باشد؛ اگر نه (پایان‌یافته پشتِ سرِ
     *   حساب، دست‌کاریِ مستقیمِ پایگاه‌داده) **هر** درخواست رد می‌شود — نه بازگشت به جای دیگر. خروج آزاد است.
     * - مجتمعِ سنجاق‌شده‌ی نشست (`SessionContext`) فقط تا وقتی عضویتِ فعال دارد؛ وگرنه نشست به پیش‌فرض برمی‌گردد
     *   (همان که دفترِ عضویت پس از پایان یا تعلیق می‌گذارد). نشستِ بی‌سنجاق به پیش‌فرض سنجاق می‌شود.
     * - نقش از عضویت است، نه از حساب: مدیرِ الف در نشستی که در «ب» (مالک) است مدیر نیست.
     *
     * هر دو نامزد (سنجاق و پیش‌فرض) با **یک** کوئری خوانده می‌شوند — همان یک کوئریِ مجتمعِ جاری که
     * `EnsureComplexActive` همیشه می‌زد؛ هزینه‌ی هر درخواست بیشتر نشد.
     *
     * - سنجاقِ بی‌مجتمع (۱۳/۳، `SessionContext::CHOOSING` و `DETACHED`): این درخواست هیچ مجتمعی ندارد (`detached`).
     */
    private function member(Request $request, Closure $next, User $user)
    {
        $mode = SessionContext::mode($user);
        if ($mode !== null && $this->staysDetached($user, $mode)) {
            return $this->detached($request, $next, $user, $mode);
        }

        $default = (int) $user->complex_id;
        $pinned = SessionContext::pinned($user);

        $rows = Complex::withoutGlobalScopes()
            ->join('complex_memberships as cm', function ($join) use ($user): void {
                $join->on('cm.complex_id', '=', 'complexes.id')
                    ->where('cm.user_id', $user->id)
                    ->where('cm.status', ComplexMembership::ACTIVE);
            })
            ->whereIn('complexes.id', array_values(array_unique(array_filter([$pinned, $default]))))
            ->get(['complexes.*', 'cm.role as membership_role', 'cm.permissions as membership_permissions', 'cm.disabled_at as membership_disabled_at'])
            ->keyBy('id');

        // مجتمعی که این مرورگر در آن بود حذف شد («جزئیات ۵»، بندِ ۳): داشبوردِ اولیه، نه مجتمعِ دیگرِ همان حساب
        if ($pinned !== null && ! $rows->has($pinned)
            && Complex::withoutGlobalScopes()->whereKey($pinned)->whereNotNull('closed_at')->exists()) {
            return $this->detached($request, $next, $user, SessionContext::DETACHED);
        }

        $base = $rows->get($default);
        if ($base === null || $base->getAttribute('membership_role') !== $user->role->value) {
            app(TenantContext::class)->denyAll();

            if (! $request->routeIs('logout', '*.logout')) {
                Log::channel('alerts')->warning('[membership] درخواست بدون عضویت فعال هم‌خوان رد شد', [
                    'user_id' => $user->id, 'complex_id' => $default, 'role' => $user->role->value,
                ]);

                return response()->json([
                    'success' => false,
                    'message' => 'عضویت فعالی در این مجتمع ندارید.',
                    'code' => 'membership.inactive',
                ], 403);
            }

            return $next($request);
        }

        $complex = $pinned !== null && $rows->has($pinned) ? $rows->get($pinned) : $base;
        $role = UserRole::from((string) $complex->getAttribute('membership_role'));
        $permissions = json_decode((string) $complex->getAttribute('membership_permissions'), true);
        $disabled = $complex->getAttribute('membership_disabled_at') !== null;
        $request->attributes->set(self::MANAGER, [
            'user_id' => $user->id,
            'complex_id' => $complex->id,
            'permissions' => is_array($permissions) ? $permissions : [],
            'disabled' => $disabled,
        ]);
        $complex->offsetUnset('membership_disabled_at');
        $complex->offsetUnset('membership_role');
        $complex->offsetUnset('membership_permissions');
        $complex->syncOriginal();

        /*
         * 🔴 این میدل‌ور هرگز سنجاق نمی‌نویسد (CI ِ `40e19dc` و `69a7d21`). هر درخواستی که سنجاق بنویسد با درخواست‌های
         * هم‌زمانِ همان مرورگر مسابقه می‌دهد: پاسخِ دیرِ درخواستی که پیش از تعویض شروع شده بود سنجاقِ قدیم را روی
         * تعویض می‌نشاند. سنجاق فقط در کارهای پی‌درپیِ خودِ کاربر نوشته می‌شود — ورود (`StartAuthenticatedSession`)
         * و تعویض، پذیرش و خرید (`SessionContext::follow`). سنجاقِ نامعتبر بی بازنویسی به پیش‌فرض برمی‌گردد؛ همه‌ی
         * درخواست‌ها همان را می‌بینند.
         */

        // زمینه‌ی همین درخواست روی همان نمونه‌ی حساب — نه نوشته در پایگاه‌داده (پیش‌فرض فقط کارِ دفترِ عضویت است)
        $user->forceFill(['complex_id' => $complex->id, 'role' => $role]);
        $user->syncOriginalAttributes(['complex_id', 'role']);
        $user->setRelation('complex', $complex);

        $request->attributes->set(self::COMPLEX, $complex);
        app(TenantContext::class)->set($complex->id);

        $response = $next($request);

        /*
         * 🔴 CI ِ `0a427cb` (Chromium، `context-switch`؛ ردِ Playwright): پاسخِ مسیرهای عمومی (`pwa.public_api`)
         * `Cache-Control: public` می‌گیرد و `sw.js` نگهش می‌دارد. سربرگِ زمینه همراهِ نسخه‌ی کش‌شده می‌ماند؛ پس از
         * تعویض، `features` ِ کش‌شده هنوز زمینه‌ی قبلی را اعلام می‌کرد و رابط دوباره به زمینه‌ی کهنه بار می‌شد.
         * پاسخِ همگانی مالِ هیچ زمینه‌ای نیست، پس سربرگ هم نمی‌گیرد.
         */
        if (! ApiCacheHeaders::isPublic($request)) {
            $response->headers->set(self::CONTEXT_HEADER, self::contextOf($complex->id, $role, is_array($permissions) ? $permissions : []).match (true) {
                ! $complex->is_active => ':suspended',
                $disabled => ':disabled',
                default => '',
            });
        }

        return $response;
    }

    /**
     * «مجتمع:نقش» و برای مدیرِ فرعی «مجتمع:نقش:مجوزها» (۱۶/۷): گرفتن یا دادنِ دسترسی باید «بلافاصله» در داشبوردِ بازِ او
     * دیده شود؛ رابط با نخستین پاسخی که زمینه‌ی دیگری دارد خودش را تازه می‌کند.
     *
     * @param  list<string>  $permissions
     */
    public static function contextOf(int $complexId, UserRole $role, array $permissions): string
    {
        $granted = $role === UserRole::ComplexAdmin ? [] : ManagerAuthority::granted($role, $permissions);

        return $complexId.':'.$role->value.($granted === [] ? '' : ':'.implode(',', $granted));
    }

    /**
     * «انتخاب» فقط تا وقتی که واقعاً چیزی برای انتخاب هست: حسابی که از دو عضویتِ فعال به یکی رسید (پایان یا تعلیقِ
     * دیگری) صفحه‌ی انتخابِ یک‌کارتی نمی‌بیند و مثلِ ورودِ تک‌مجتمعی مستقیم به همان می‌رود (بندِ ۳۲). زمینه‌ی اولیه
     * همیشه می‌ماند — خودِ کاربر آن را خواسته است.
     */
    private function staysDetached(User $user, string $mode): bool
    {
        return $mode === SessionContext::DETACHED
            || ComplexMembership::withoutGlobalScopes()->active()->where('user_id', $user->id)->limit(2)->count() > 1;
    }

    /**
     * درخواستِ بی‌مجتمعِ حسابِ عضو (۱۳/۳): حساب برای همین درخواست حسابِ اولیه است و از همه‌ی داده‌ی مجتمع محروم —
     * همان دو قفلِ حالتِ اولیه (`TenantContext::denyAll` و `LockInitialAccount`). سنجاق نوشته نمی‌شود (همان قاعده‌ی
     * بالا)؛ سربرگِ زمینه حالت را می‌گوید تا تبِ دیگری که هنوز داشبوردِ مجتمع را نشان می‌دهد از نو بار شود.
     */
    private function detached(Request $request, Closure $next, User $user, string $mode)
    {
        SessionContext::detach($user, $mode);
        app(TenantContext::class)->denyAll();

        $response = $next($request);

        if (! ApiCacheHeaders::isPublic($request)) {
            $response->headers->set(self::CONTEXT_HEADER, '0:'.$mode);
        }

        return $response;
    }
}
