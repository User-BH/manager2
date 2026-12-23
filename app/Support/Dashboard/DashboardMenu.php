<?php

namespace App\Support\Dashboard;

use App\Enums\ComplexType;
use App\Enums\Feature;
use App\Enums\ManagerPermission;
use InvalidArgumentException;

/**
 * رجیستریِ منوی نوارِ سمتِ راستِ پنج داشبورد — مرحلهٔ ۱۶ · فاز ۱ (اسنادِ «مسکونی/تجاری - مدیر/واحد» و «ادمین»).
 *
 * اسناد می‌گویند «تمامی آیتم‌ها باید دقیقاً مثلِ زیر باشند و آیتمی غیر از آیتم‌های زیر وجود نداشته باشد». پس منو یک‌جا و
 * در سرور است: هر بخش و هر آیتم با کلیدِ ثابت، و رابط فقط همان را می‌کشد (`/me.menu`). نوارِ بالا (ماشین‌حساب، تقویم،
 * جست‌وجو، …) این‌جا نیست و دست نمی‌خورد (ت-۱).
 *
 * هر آیتم می‌گوید:
 *   - `feature`     قابلیتِ پلنی که بازش می‌کند (null = برای همه). آیتمِ قابلیتی که به نوعِ مجتمع عرضه نمی‌شود اصلاً در
 *                   منوی آن نوع نیست — همان تفاوتِ منوی مسکونی و تجاری.
 *   - `permission`  برای مدیرِ فرعی: کلیدِ `ManagerPermission`، `self::ANY_MANAGER` (هر مدیر) یا null (فقط مدیرِ اصلی).
 *   - `path`        null یعنی صفحه هنوز ساخته نشده و آیتم «به‌زودی» است — پیوندِ بی‌مقصد ساخته نمی‌شود.
 *
 * وضعیتِ هر آیتم برای بیننده: `open`، `locked` (پلنِ مجتمع ندارد)، `soon`، یا `blocked` — قفلِ داشبورد (`DashboardLock`)
 * آن را باز نگذاشته؛ بر «بسته‌ی پلن» مقدم است چون پیش از خریدِ پلنِ بالاتر باید همان قفل رفع شود.
 *
 * آزمونِ `DashboardMenuTest` فهرست‌ها را با متنِ **صریحِ اسناد** می‌سنجد، نه با همین کلاس (درسِ ۱۵/۷).
 */
final class DashboardMenu
{
    public const RESIDENTIAL_MANAGER = 'residential_manager';

    public const COMMERCIAL_MANAGER = 'commercial_manager';

    public const RESIDENTIAL_UNIT = 'residential_unit';

    public const COMMERCIAL_UNIT = 'commercial_unit';

    public const PLATFORM = 'platform';

    /** آیتمی که هر مدیری (اصلی یا فرعی) می‌بیند */
    public const ANY_MANAGER = '*';

    /**
     * تعریفِ آیتم‌ها. کلید ثابت است؛ برچسب عینِ سند.
     *
     * @var array<string, array{label: string, path: string|null, feature?: Feature, permission?: ManagerPermission|string|null}>
     */
    private const ITEMS = [
        // ── مدیر ──────────────────────────────────────────────────────────────────────────
        'dashboard' => ['label' => 'داشبورد', 'path' => '/dashboard', 'permission' => self::ANY_MANAGER],
        'subscription' => ['label' => 'تنظیمات اشتراک', 'path' => '/account'],
        'complex-information' => ['label' => 'اطلاعات مجتمع', 'path' => '/settings/information'],
        // ع-۵: «بعداً می‌گویم» — آیتم هست، رفتاری اختراع نمی‌شود
        'bank-information' => ['label' => 'اطلاعات بانکی', 'path' => null],
        'invitations' => ['label' => 'دعوت', 'path' => '/invitations', 'feature' => Feature::Residents],
        'rules' => ['label' => 'آیین‌نامه و مقررات', 'path' => null, 'feature' => Feature::Rules, 'permission' => self::ANY_MANAGER],
        'residents' => ['label' => 'ساکنین', 'path' => '/residents', 'feature' => Feature::Residents],
        'phone-book' => ['label' => 'دفترچه تلفن', 'path' => '/phone-book', 'feature' => Feature::PhoneBook, 'permission' => self::ANY_MANAGER],
        'rent' => ['label' => 'اجاره‌بها', 'path' => null, 'feature' => Feature::Rent],
        'bills' => ['label' => 'قبوض و شارژ', 'path' => '/bills', 'feature' => Feature::Bills],
        'payments' => ['label' => 'بررسی پرداخت‌ها', 'path' => '/payments', 'feature' => Feature::PaymentReview],
        'expenses' => ['label' => 'هزینه‌ها', 'path' => '/finance', 'feature' => Feature::Expenses],
        'incomes' => ['label' => 'درآمدها', 'path' => '/incomes', 'feature' => Feature::Incomes],
        'reports' => ['label' => 'گزارشات', 'path' => '/reports', 'feature' => Feature::Reports],
        'managers' => ['label' => 'مدیران مجتمع', 'path' => '/managers', 'feature' => Feature::Managers, 'permission' => self::ANY_MANAGER],
        'contracts' => ['label' => 'قراردادها', 'path' => '/contracts', 'feature' => Feature::Contracts],
        'services' => ['label' => 'سرویس‌های دوره‌ای', 'path' => '/services', 'feature' => Feature::PeriodicServices, 'permission' => ManagerPermission::PeriodicServices],
        'ad-spaces' => ['label' => 'فضاهای تبلیغاتی', 'path' => null, 'feature' => Feature::AdSpaces],
        'guards' => ['label' => 'نگهبانی', 'path' => '/guards', 'feature' => Feature::Guard, 'permission' => ManagerPermission::Guards],
        'announcements' => ['label' => 'اطلاعیه‌ها', 'path' => '/announcements', 'feature' => Feature::Announcements, 'permission' => ManagerPermission::Announcements],
        'notifications' => ['label' => 'اعلان‌ها', 'path' => '/notifications', 'permission' => self::ANY_MANAGER],
        'sms' => ['label' => 'پیامک', 'path' => '/sms-campaign'],
        'messenger' => ['label' => 'پیام‌رسان', 'path' => '/messenger', 'feature' => Feature::Messenger, 'permission' => self::ANY_MANAGER],
        'incidents' => ['label' => 'ثبت خسارات و حوادث', 'path' => '/incidents', 'feature' => Feature::Incidents, 'permission' => ManagerPermission::Incidents],
        'complaints' => ['label' => 'ثبت شکایات', 'path' => null, 'feature' => Feature::Complaints, 'permission' => ManagerPermission::Complaints],
        'amenities' => ['label' => 'رزرو مشاعات', 'path' => null, 'feature' => Feature::Amenities, 'permission' => ManagerPermission::Amenities],
        'complex-backup' => ['label' => 'بکاپ مجتمع', 'path' => '/settings/backup'],
        'dashboard-settings' => ['label' => 'تنظیمات داشبورد', 'path' => '/settings/dashboard', 'permission' => self::ANY_MANAGER],
        'support' => ['label' => 'پشتیبانی', 'path' => '/tickets', 'permission' => self::ANY_MANAGER],

        // ── واحد ──────────────────────────────────────────────────────────────────────────
        'unit-information' => ['label' => 'اطلاعات واحد', 'path' => '/my-unit'],
        'my-bills' => ['label' => 'صورت‌حساب‌های من', 'path' => '/my-bills', 'feature' => Feature::Bills],
        // هزینه و درآمدِ خودِ واحدِ تجاری، جدا از مالِ مدیر (سندِ «تجاری - واحد»)؛ صفحه در فاز ۹
        'unit-expenses' => ['label' => 'هزینه‌ها', 'path' => null, 'feature' => Feature::Expenses],
        'unit-incomes' => ['label' => 'درآمدها', 'path' => null, 'feature' => Feature::Incomes],
        'unit-reports' => ['label' => 'گزارشات', 'path' => null, 'feature' => Feature::Reports],
        'community-managers' => ['label' => 'مدیران مجتمع', 'path' => '/community-managers', 'feature' => Feature::Managers],
        // ع-۱۱: پیامکِ داشبوردِ واحد «قبلاً گفته شده» ولی در اسنادِ پیشین جزئیاتی نیست — OPEN
        'unit-sms' => ['label' => 'پیامک', 'path' => null],
        'unit-backup' => ['label' => 'بکاپ واحد', 'path' => '/unit-export'],

        // ── سوپر ادمین ────────────────────────────────────────────────────────────────────
        'platform-account' => ['label' => 'تنظیمات حساب', 'path' => '/system/plans'],
        'platform-purchases' => ['label' => 'خریدها', 'path' => '/system/subscriptions'],
        'platform-complexes' => ['label' => 'مجتمع‌ها', 'path' => '/system/complexes'],
        'platform-users' => ['label' => 'کاربران', 'path' => '/system/members'],
        'platform-ads' => ['label' => 'تبلیغات صفحه اصلی', 'path' => '/system/ads'],
        'platform-site' => ['label' => 'فوتر و شبکه‌ها', 'path' => '/system/site'],
        'platform-blog' => ['label' => 'بلاگ', 'path' => '/system/blog'],
        'platform-settlement' => ['label' => 'حساب‌های تسهیم', 'path' => '/system/settlement-accounts'],
        'platform-notifications' => ['label' => 'اعلان‌ها', 'path' => '/system/events'],
        'platform-announcements' => ['label' => 'اطلاعیه‌ها', 'path' => '/system/communications'],
        'platform-sms' => ['label' => 'پنل پیامک', 'path' => '/system/sms'],
        'platform-feedback' => ['label' => 'بازخوردها', 'path' => '/system/feedback'],
        'platform-tickets' => ['label' => 'تیکت‌ها', 'path' => '/system/tickets'],
        'platform-stats' => ['label' => 'آمار پلتفرم', 'path' => '/system/stats'],
        'platform-observability' => ['label' => 'پایش و تحلیل', 'path' => '/system/observability'],
        'platform-audit' => ['label' => 'لاگ فعالیت', 'path' => '/system/audit'],
        'platform-backup' => ['label' => 'بکاپ‌گیری', 'path' => '/system/backup'],
        'platform-dashboard-settings' => ['label' => 'تنظیمات داشبورد', 'path' => '/settings/dashboard'],
    ];

    /** @var array<string, string> عنوانِ بخش‌ها */
    private const SECTIONS = [
        'overview' => 'نمای کلی',
        'specs' => 'مشخصات',
        'finance' => 'مالی',
        'management' => 'مدیریت',
        'general' => 'عمومی',
        'system' => 'سیستم',
        'settings' => 'تنظیمات',
    ];

    /** @var array<string, list<string>> بخش‌ها و آیتم‌های مدیر؛ آیتمِ عرضه‌نشده به نوع خودکار می‌افتد */
    private const MANAGER = [
        'overview' => ['dashboard', 'subscription', 'complex-information', 'bank-information', 'invitations'],
        'specs' => ['rules', 'residents', 'phone-book'],
        'finance' => ['rent', 'bills', 'payments', 'expenses', 'incomes', 'reports'],
        'management' => ['managers', 'contracts', 'services', 'ad-spaces', 'guards'],
        'general' => ['announcements', 'notifications', 'sms', 'messenger', 'incidents', 'complaints', 'amenities'],
        'settings' => ['complex-backup', 'dashboard-settings', 'support'],
    ];

    /** @var array<string, list<string>> */
    private const UNIT = [
        'overview' => ['dashboard', 'unit-information'],
        'specs' => ['rules', 'phone-book'],
        'finance' => ['my-bills', 'unit-expenses', 'unit-incomes', 'unit-reports'],
        'management' => ['community-managers', 'contracts', 'services', 'guards'],
        'general' => ['announcements', 'notifications', 'unit-sms', 'messenger', 'incidents', 'complaints', 'amenities'],
        'settings' => ['unit-backup', 'dashboard-settings', 'support'],
    ];

    /** @var array<string, list<string>> */
    private const PLATFORM_MENU = [
        'overview' => ['dashboard', 'platform-account', 'platform-purchases'],
        'specs' => ['platform-complexes', 'platform-users'],
        'management' => ['platform-ads', 'platform-site', 'platform-blog', 'platform-settlement'],
        'general' => ['platform-notifications', 'platform-announcements', 'platform-sms', 'platform-feedback', 'platform-tickets'],
        'system' => ['platform-stats', 'platform-observability', 'platform-audit'],
        'settings' => ['platform-backup', 'platform-dashboard-settings'],
    ];

    public static function kindFor(?ComplexType $type, string $dashboard): ?string
    {
        return match (true) {
            $dashboard === 'platform' => self::PLATFORM,
            $type === null => null,
            $dashboard === 'manager' => $type === ComplexType::Commercial ? self::COMMERCIAL_MANAGER : self::RESIDENTIAL_MANAGER,
            $dashboard === 'unit' => $type === ComplexType::Commercial ? self::COMMERCIAL_UNIT : self::RESIDENTIAL_UNIT,
            default => null,
        };
    }

    /**
     * بخش‌های یک داشبورد با آیتم‌های خام (پیش از سنجشِ پلن و مجوز).
     *
     * @return list<array{key: string, title: string, items: list<string>}>
     */
    public static function layout(string $kind): array
    {
        [$layout, $type] = match ($kind) {
            self::RESIDENTIAL_MANAGER => [self::MANAGER, ComplexType::Residential],
            self::COMMERCIAL_MANAGER => [self::MANAGER, ComplexType::Commercial],
            self::RESIDENTIAL_UNIT => [self::UNIT, ComplexType::Residential],
            self::COMMERCIAL_UNIT => [self::UNIT, ComplexType::Commercial],
            self::PLATFORM => [self::PLATFORM_MENU, null],
            default => throw new InvalidArgumentException("داشبوردِ ناشناخته: {$kind}"),
        };

        $sections = [];
        foreach ($layout as $key => $items) {
            $sections[] = [
                'key' => $key,
                'title' => self::SECTIONS[$key],
                'items' => array_values(array_filter($items, function (string $item) use ($type): bool {
                    $feature = self::ITEMS[$item]['feature'] ?? null;

                    return $type === null || $feature === null || $feature->availableFor($type);
                })),
            ];
        }

        return $sections;
    }

    /**
     * منوی آماده‌ی رابط برای یک بیننده.
     *
     * @param  callable(Feature): bool  $entitled  آیا پلنِ مجتمع این قابلیت را دارد
     * @param  callable(ManagerPermission|string|null): bool  $permitted  آیا این بیننده آیتم را می‌بیند (مدیرِ فرعی)
     * @param  callable(Feature): ?string  $requiredTier  برچسبِ پلنِ لازم برای قابلیتِ بسته
     * @param  list<string>|null  $openItems  آیتم‌های بازِ قفلِ فعالِ داشبورد؛ null یعنی قفلی نیست
     * @return list<array{key: string, title: string, items: list<array<string, mixed>>}>
     */
    public static function for(string $kind, callable $entitled, callable $permitted, callable $requiredTier, ?array $openItems = null): array
    {
        $menu = [];
        foreach (self::layout($kind) as $section) {
            $items = [];
            foreach ($section['items'] as $key) {
                $item = self::ITEMS[$key];
                if (! $permitted($item['permission'] ?? null)) {
                    continue;
                }

                $feature = $item['feature'] ?? null;
                $state = match (true) {
                    $item['path'] === null => 'soon',
                    $openItems !== null && ! in_array($key, $openItems, true) => 'blocked',
                    $feature !== null && ! $entitled($feature) => 'locked',
                    default => 'open',
                };

                $items[] = [
                    'key' => $key,
                    'label' => $item['label'],
                    'path' => $item['path'],
                    'state' => $state,
                    'feature' => $feature?->value,
                    // «بسته» فقط از قابلیت می‌آید (match ِ بالا)، پس این‌جا `feature` هست
                    'requiredTier' => $state === 'locked' ? $requiredTier($feature) : null,
                ];
            }

            if ($items !== []) {
                $menu[] = ['key' => $section['key'], 'title' => $section['title'], 'items' => $items];
            }
        }

        return $menu;
    }

    /**
     * نشانی‌های بازِ رابط زیرِ یک قفل: صفحه‌ی آیتم‌های باز، به‌اضافه‌ی آن‌چه هیچ قفلی نمی‌بندد (پروفایلِ آدمک، اعلان‌ها،
     * پشتیبانی) — همتای `DashboardLock::ALWAYS_OPEN` در سرور.
     *
     * @param  list<string>  $keys
     * @return list<string>
     */
    public static function pathsOf(array $keys): array
    {
        $paths = ['/profile', '/notifications', '/tickets', '/support'];
        foreach ($keys as $key) {
            $path = self::ITEMS[$key]['path'] ?? null;
            if ($path !== null) {
                $paths[] = $path;
            }
        }

        return array_values(array_unique($paths));
    }

    /**
     * ابزارهای مجتمعی که سوپر ادمین برگزیده، در یک بخش زیرِ منوی سکو — همان آیتم‌های مدیرِ آن نوع، جز آن‌چه خودِ منوی سکو
     * دارد (داشبورد، اعلان‌ها، تنظیمات) یا مالِ خریدِ مدیر است.
     *
     * @return array{key: string, title: string, items: list<array<string, mixed>>}
     */
    public static function selectedComplex(ComplexType $type): array
    {
        $sections = self::for((string) self::kindFor($type, 'manager'), fn (): bool => true, fn (): bool => true, fn (): ?string => null);
        $items = array_merge(...array_column($sections, 'items'));

        return ['key' => 'selected-complex', 'title' => 'مجتمعِ برگزیده', 'items' => array_values(array_filter(
            $items,
            fn (array $item): bool => ! in_array($item['key'], ['dashboard', 'subscription', 'notifications', 'dashboard-settings', 'support'], true) && $item['path'] !== null,
        ))];
    }

    /** @return list<string> همه‌ی کلیدهای آیتم — برای آزمونِ رابط (هر کلید آیکون دارد) */
    public static function keys(): array
    {
        return array_keys(self::ITEMS);
    }
}
