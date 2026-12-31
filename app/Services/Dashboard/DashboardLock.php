<?php

namespace App\Services\Dashboard;

use App\Enums\UserRole;
use App\Http\Middleware\SetCurrentComplex;
use App\Models\Complex;
use App\Models\ComplexMembership;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Completion\CompletionPolicy;
use App\Services\Subscription\PlanGate;
use Illuminate\Http\Request;

/**
 * ترتیبِ قفل‌های داشبورد — یک سرچشمه برای سرور و رابط (مرحلهٔ ۱۶ · فاز ۱).
 *
 *   ۰. تعلیقِ مجتمع به دستِ ساکنا  داشبوردِ همین مجتمع برای همه‌ی اعضا؛ حساب، پشتیبانی و رفتن به مجتمعِ دیگر باز («جزئیات ۷»، بندِ ۲).
 *   ۰. غیرفعال به دستِ مدیر      فقط داشبوردِ همین مجتمع؛ جز پشتیبانی و حسابِ خودِ شخص همه بسته، حتی اعلان، تقویم و دستیار.
 *   ۱. اطلاعاتِ شخصی ناقص        همه‌ی داشبوردها؛ فقط حساب و پروفایل (آدمک) باز.
 *   ۲. اشتراکِ منقضی             «امکانات غیرقابلِ استفاده، داده و تاریخچه می‌ماند»: نمای کلی، تمدید، بکاپ و پشتیبانی.
 *   ۳. اطلاعاتِ مجتمع (مدیر) یا واحد (عضو) ناقص — فقط «نمای کلی».
 *   ۴. ناسازگاریِ ظرفیت          فقط مدیر؛ «مالی، مدیریت و عمومی» بسته. داشبوردِ واحد این خطا را هرگز نمی‌بیند.
 *   ۵. قابلیتِ پلن                قفلِ تک‌آیتمی، نه این‌جا: `Entitlements` و وضعیتِ `locked` ِ `DashboardMenu`.
 *
 * فقط نخستین قفل اثر دارد: کاربری که اطلاعاتِ شخصی ندارد پیامِ «اشتراک منقضی» نمی‌گیرد، چون پیش از هر چیز باید همان
 * را رفع کند. هر قفل دو فهرست دارد که از هم جدا نمی‌شوند: آیتم‌های بازِ منو (برای رابط) و نام‌های مسیرِ بازِ API (برای
 * `EnsureDashboardUnlocked`). سوپر ادمین (پشتیبانی) از همه بیرون است.
 */
final class DashboardLock
{
    /** سوپر ادمین مجتمع را تعلیق کرده است */
    public const SUSPENDED = 'suspended';

    /** مدیر داشبوردِ این عضو را در همین مجتمع بسته است («جزئیات ۱»، بندِ ۱۲) */
    public const DISABLED = 'disabled';

    public const PERSONAL = 'personal';

    public const EXPIRED = 'expired';

    public const COMPLEX_INFO = 'complex_info';

    public const UNIT_INFO = 'unit_info';

    public const CAPACITY = 'capacity';

    /** مسیرهایی که هیچ قفلی نمی‌بندد: خودِ نشست، حساب و پروفایل، اعلان، دعوتِ دریافتی، پشتیبانی و تله‌متری */
    public const ALWAYS_OPEN = [
        '*.me', '*.logout', '*.csrf-token', '*.features.index', '*.site-settings', '*.ads.index',
        '*.account.*', '*.profile.*', '*.users.avatar',
        '*.notifications.*', '*.invitations.*', '*.join-requests.store', '*.join-requests.mine', '*.received-requests.*', '*.join-link.enter',
        '*.presence.offline',
        '*.support.*', '*.feedback.store', '*.client-errors.store', '*.web-vitals.store',
    ];

    /** آن‌چه هیچ قفلِ دیگری نمی‌بندد ولی «غیرفعال کردنِ کاربر» و تعلیقِ مجتمع می‌بندند */
    public const CLOSED_WHEN_DISABLED = ['*.notifications.*'];

    /** نمای کلیِ مدیر: داشبورد، اشتراک، اطلاعاتِ مجتمع، اطلاعاتِ بانکی و دعوت */
    private const MANAGER_OVERVIEW_ROUTES = [
        '*.dashboard', '*.dashboard.overview', '*.subscription.*', '*.complex.information.*', '*.complex.destroy', '*.settings.*',
        '*.settlement-account.*', '*.sent-invitations.*', '*.join-link.*', '*.invite-link.*', '*.join-requests.*', '*.dashboard.preferences.*',
    ];

    private const MANAGER_OVERVIEW_ITEMS = ['dashboard', 'subscription', 'complex-information', 'bank-information', 'invitations'];

    private const UNIT_OVERVIEW_ROUTES = ['*.dashboard', '*.dashboard.overview', '*.units.information.show', '*.my-unit.*', '*.dashboard.preferences.*'];

    private const UNIT_OVERVIEW_ITEMS = ['dashboard', 'unit-information'];

    public function __construct(
        private readonly CompletionPolicy $completion,
        private readonly CapacityCheck $capacity,
    ) {}

    /**
     * نخستین قفلِ فعالِ این بیننده در این زمینه، یا null.
     *
     * @return array{code: string, title: string, message: string, action: array{label: string, path: string}|null,
     *     openItems: list<string>, routes: list<string>, details: array<string, mixed>}|null
     */
    public function of(User $user, ?Complex $complex): ?array
    {
        if ($user->isSuperAdmin()) {
            return null;
        }

        if ($complex !== null && ! $complex->is_active) {
            return $this->lock(self::SUSPENDED, 'این مجتمع تعلیق شده است',
                'دسترسی به «'.$complex->name.'» موقتاً بسته است و اطلاعات آن محفوظ می‌ماند.'
                    .($complex->suspension_reason ? ' دلیل: '.rtrim($complex->suspension_reason, '. ').'.' : '')
                    .' مجتمع‌های دیگر شما باز هستند. برای پیگیری از «پشتیبانی سامانه» پیام بدهید.',
                null, ['support'], []);
        }

        if ($complex !== null && $this->disabled($user, $complex)) {
            return $this->lock(self::DISABLED, 'داشبورد شما غیرفعال است',
                'مدیر مجتمع داشبورد شما را در این مجتمع غیرفعال کرده است. تا فعال شدن دوباره فقط «پشتیبانی» و حساب کاربری در دسترس است. برای پیگیری با مدیر مجتمع تماس بگیرید.',
                null, ['support'], []);
        }

        $manager = $user->role === UserRole::ComplexAdmin;

        $personal = $this->completion->personalMissing($user);
        if ($personal !== []) {
            return $this->lock(self::PERSONAL, 'ابتدا اطلاعات شخصی را تکمیل کنید',
                'تا تکمیل اطلاعات شخصی، امکانات داشبورد در دسترس نیست. از آیکون آدمک در نوار بالا ← «اطلاعات کاربری» تکمیلش کنید. مانده: '.implode('، ', $personal).'.',
                ['label' => 'تکمیل اطلاعات شخصی', 'path' => '/profile'], [], [], ['missing' => $personal]);
        }

        if ($complex === null) {
            return null;
        }

        $latest = $this->latestPeriod($complex);

        if ($this->expired($latest)) {
            return $manager
                ? $this->lock(self::EXPIRED, 'اشتراک مجتمع به پایان رسیده',
                    'تا تمدید اشتراک، امکانات داشبورد در دسترس نیست؛ همه‌ی اطلاعات و سابقه‌ی شما محفوظ است.',
                    ['label' => 'تمدید اشتراک', 'path' => '/account'],
                    ['dashboard', 'subscription', 'complex-information', 'support'],
                    ['*.dashboard', '*.dashboard.overview', '*.dashboard.preferences.*', '*.subscription.*', '*.complex.information.show', '*.complex.destroy', '*.settings.show', '*.backups.*'])
                : $this->lock(self::EXPIRED, 'اشتراک مجتمع به پایان رسیده',
                    'تا مدیر مجتمع اشتراک را تمدید نکند، امکانات داشبورد در دسترس نیست؛ اطلاعات شما محفوظ است.',
                    null,
                    ['dashboard', 'unit-information', 'support'],
                    [...self::UNIT_OVERVIEW_ROUTES, '*.unit-exports.*']);
        }

        if ($manager) {
            $missing = $this->completion->complexMissing($complex);
            if ($missing !== []) {
                return $this->lock(self::COMPLEX_INFO, 'ابتدا اطلاعات مجتمع را تکمیل کنید',
                    'تا تکمیل اطلاعات مجتمع فقط «نمای کلی» باز است. مانده: '.implode('، ', $missing).'.',
                    ['label' => 'تکمیل اطلاعات مجتمع', 'path' => '/settings/information'],
                    [...self::MANAGER_OVERVIEW_ITEMS, 'support'], self::MANAGER_OVERVIEW_ROUTES, ['missing' => $missing]);
            }

            // ظرفیتِ مؤثر با تعدادِ پرداخت‌شده‌ی همین دوره (۱۶/۳) — از همان یک کوئریِ دوره، بی کوئریِ تازه
            $issues = $this->capacity->issues($complex, PlanGate::effectiveUnits($complex->units_purchased, $latest?->units), known: true);
            if ($issues !== []) {
                return $this->lock(self::CAPACITY, 'ناسازگاری در ظرفیت مجتمع',
                    'تا رفع ناسازگاری، بخش‌های مالی، مدیریت و عمومی بسته‌اند. دلیلش:',
                    ['label' => 'بررسی ساکنین', 'path' => '/residents'],
                    [...self::MANAGER_OVERVIEW_ITEMS, 'rules', 'residents', 'phone-book', 'dashboard-settings', 'support'],
                    [...self::MANAGER_OVERVIEW_ROUTES, '*.units.*', '*.residents.*', '*.rules.*', '*.phone-book.*', '*.backups.*'],
                    ['issues' => $issues]);
            }

            return null;
        }

        $unit = $this->completion->memberMissing($user, $complex);
        if ($unit !== null) {
            return $this->lock(self::UNIT_INFO, 'ابتدا اطلاعات واحد را تکمیل کنید',
                'تا تکمیل اطلاعات لازم واحد فقط «نمای کلی» باز است. مانده: '.implode('، ', $unit['missing']).'.',
                ['label' => 'تکمیل اطلاعات واحد', 'path' => '/my-unit'],
                [...self::UNIT_OVERVIEW_ITEMS, 'support'], self::UNIT_OVERVIEW_ROUTES,
                ['unitId' => $unit['unitId'], 'missing' => $unit['missing']]);
        }

        return null;
    }

    /** @param  array{code: string, routes: list<string>}  $lock */
    public static function allows(array $lock, Request $request): bool
    {
        if (in_array($lock['code'], [self::SUSPENDED, self::DISABLED], true) && $request->routeIs(...self::CLOSED_WHEN_DISABLED)) {
            return false;
        }

        return $request->routeIs(...self::ALWAYS_OPEN, ...$lock['routes']);
    }

    /**
     * مجتمعِ تعلیق‌شده یا عضوِ غیرفعال: داشبورد کامل بسته، حتی اعلان‌ها
     */
    public function closed(User $user, Complex $complex): bool
    {
        return ! $complex->is_active || $this->disabled($user, $complex);
    }

    /**
     * از همان ردیفِ عضویتی که `SetCurrentComplex` همین درخواست خواند، بی کوئریِ تازه؛ بیرون از درخواست از دیتابیس.
     */
    public function disabled(User $user, Complex $complex): bool
    {
        $known = request()->attributes->get(SetCurrentComplex::MANAGER);
        if (is_array($known) && $known['user_id'] === $user->id && $known['complex_id'] === $complex->id) {
            return (bool) ($known['disabled'] ?? false);
        }

        return ComplexMembership::withoutGlobalScopes()->active()->where('user_id', $user->id)
            ->where('complex_id', $complex->id)->whereNotNull('disabled_at')->exists();
    }

    /**
     * اشتراکی داشته و تمام شده، و دوره‌ی فعالی ندارد. مجتمعی که هرگز نخریده «منقضی» نیست (پلنِ پایه، ۱۶/۱) — ولی
     * مجتمعِ تازه بی خرید ساخته نمی‌شود (فاز ۲).
     */
    /**
     * یک کوئری برای هر درخواست: دوره‌ای که دیرتر از همه تمام می‌شود و شروع شده — همان معیارِ
     * `PlanGate::activeSubscription`. هم انقضا از آن است و هم تعدادِ پرداخت‌شده‌ی دوره برای ظرفیت.
     */
    private function latestPeriod(Complex $complex): ?Subscription
    {
        return Subscription::query()->where('complex_id', $complex->id)
            ->whereIn('status', ['active', 'expired'])
            ->where('starts_at', '<=', now())
            ->orderByDesc('ends_at')
            ->first(['status', 'ends_at', 'units']);
    }

    private function expired(?Subscription $latest): bool
    {
        return $latest !== null && ! ($latest->status === 'active' && $latest->ends_at !== null && now()->lt($latest->ends_at));
    }

    /**
     * @param  array{label: string, path: string}|null  $action
     * @param  list<string>  $openItems
     * @param  list<string>  $routes
     * @param  array<string, mixed>  $details
     * @return array{code: string, title: string, message: string, action: array{label: string, path: string}|null,
     *     openItems: list<string>, routes: list<string>, details: array<string, mixed>}
     */
    private function lock(string $code, string $title, string $message, ?array $action, array $openItems, array $routes, array $details = []): array
    {
        return compact('code', 'title', 'message', 'action', 'openItems', 'routes', 'details');
    }
}
