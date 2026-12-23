<?php

namespace App\Support\Dashboard;

use App\Enums\ComplexType;
use App\Enums\Feature;

/**
 * نماهای آیتمِ «داشبورد» و ترتیبِ پیش‌فرضشان (مرحلهٔ ۱۶ · فاز ۵؛ سند: «همه‌ی موارد نشان داده نمی‌شوند بلکه تعدادی … و کاربر
 * می‌تواند از تنظیمات داشبورد تغییر دهد»).
 *
 * این‌جا فقط «چه چیزی می‌تواند باشد»؛ داده و مجوزِ هر نما با `ManagerOverview`، `UnitOverview` و `/dashboard` است. نمای
 * قابلیتی که به نوعِ مجتمع عرضه نمی‌شود در فهرست نیست. `true` یعنی در چینشِ پیش‌فرض دیده می‌شود.
 */
final class DashboardWidgets
{
    /** @var array<string, array{0: string, 1: bool, 2?: Feature}> */
    private const MANAGER = [
        'polls' => ['نظرسنجی‌های پیام‌رسان', true, Feature::Messenger],
        'finance-summary' => ['خلاصه‌ی مالی', true],
        'bills' => ['قبوض و شارژ', true],
        'payments' => ['بررسی پرداخت‌ها', true],
        'rent' => ['اجاره‌بها', true, Feature::Rent],
        'expenses' => ['هزینه‌ها', true, Feature::Expenses],
        'incomes' => ['درآمدها', true, Feature::Incomes],
        'join-requests' => ['دعوت‌ها و درخواست‌ها', true],
        'notices' => ['اعلان‌ها', true],
        'messenger' => ['پیام‌رسان', true],
        'services' => ['سرویس‌های دوره‌ای', true],
        'guards' => ['نگهبانی', true],
        'incidents' => ['خسارات و حوادث', true, Feature::Incidents],
        'complaints' => ['شکایات', true, Feature::Complaints],
        'amenities' => ['رزرو مشاعات', true, Feature::Amenities],
        'contracts' => ['قراردادها', true, Feature::Contracts],
        'ad-spaces' => ['فضاهای تبلیغاتی', true, Feature::AdSpaces],
        'payment-status' => ['نمودار وضعیت پرداخت', true],
        'trend' => ['نمودار روند مالی', true],
        'debtors' => ['بدهکاران', true],
        'plan' => ['پلن و اشتراک', false],
        'managers' => ['مدیران مجتمع', false],
        'information' => ['اطلاعات مجتمع', false],
        'bank' => ['اطلاعات بانکی', false],
        'sms' => ['سهمیه‌ی پیامک', false],
    ];

    /** @var array<string, array{0: string, 1: bool, 2?: Feature}> */
    private const UNIT = [
        'polls' => ['نظرسنجی‌های پیام‌رسان', true, Feature::Messenger],
        'finance-summary' => ['خلاصه‌ی بدهی', true],
        'bills' => ['صورت‌حساب‌های من', true],
        'expenses' => ['هزینه‌ها', true, Feature::Expenses],
        'incomes' => ['درآمدها', true, Feature::Incomes],
        'announcements' => ['اعلان‌ها و اطلاعیه‌ها', true],
        'messenger' => ['پیام‌رسان', true],
        'services' => ['سرویس‌های دوره‌ای', true],
        'guards' => ['نگهبانی', true],
        'incidents' => ['خسارات و حوادث', true, Feature::Incidents],
        'complaints' => ['شکایات', true, Feature::Complaints],
        'amenities' => ['رزرو مشاعات', true, Feature::Amenities],
        'units' => ['واحد و آخرین قبض', true],
        'managers' => ['مدیران مجتمع', false],
    ];

    /** کارت‌های `PlatformOverview`؛ نامِ هر کارت همین‌جاست (۱۶/۱۲) @var array<string, array{0: string, 1: bool, 2?: Feature}> */
    private const PLATFORM = [
        'users_total' => ['کلِ کاربران', true],
        'users_active' => ['کاربرانِ فعال', true],
        'users_registered' => ['ثبت‌نامِ این بازه', true],
        'complexes_total' => ['کلِ مجتمع‌ها', true],
        'complexes_active' => ['مجتمع‌های فعال', true],
        'complexes_types' => ['مسکونی / تجاری', true],
        'units_total' => ['کلِ واحدها', true],
        'subscriptions_active' => ['اشتراک‌های فعال', true],
        'subscriptions_expired' => ['اشتراک‌های منقضی', true],
        'plan_purchases' => ['خریدِ پلن در بازه', true],
        'plan_revenue' => ['مبلغِ خریدِ پلن در بازه', true],
        'payments_pending' => ['پرداختِ در انتظار', true],
        'payments_failed' => ['پرداختِ ناموفق در بازه', true],
        'tickets_open' => ['تیکت‌های باز', true],
        'tickets_unanswered' => ['تیکتِ بی‌پاسخ', true],
        'feedback_new' => ['بازخوردِ تازه', true],
        'events_important' => ['رویدادهای مهم', true],
        'backup_last' => ['آخرین بکاپ', true],
        'monitoring' => ['خطای حل‌نشده و Job ناموفق', true],
        'errors' => ['خطا در بازه', true],
        'complexes' => ['تازه‌ترین مجتمع‌ها', true],
    ];

    /** @return array<string, array{label: string, visible: bool}> به ترتیبِ پیش‌فرض */
    public static function for(string $kind): array
    {
        [$list, $type] = match ($kind) {
            DashboardMenu::RESIDENTIAL_MANAGER => [self::MANAGER, ComplexType::Residential],
            DashboardMenu::COMMERCIAL_MANAGER => [self::MANAGER, ComplexType::Commercial],
            DashboardMenu::RESIDENTIAL_UNIT => [self::UNIT, ComplexType::Residential],
            DashboardMenu::COMMERCIAL_UNIT => [self::UNIT, ComplexType::Commercial],
            default => [self::PLATFORM, null],
        };

        $widgets = [];
        foreach ($list as $key => $definition) {
            $feature = $definition[2] ?? null;
            if ($type === null || $feature === null || $feature->availableFor($type)) {
                $widgets[$key] = ['label' => $definition[0], 'visible' => $definition[1]];
            }
        }

        return $widgets;
    }

    /**
     * چینشِ ذخیره‌شده روی فهرستِ امروز: کلیدِ ناشناخته می‌افتد و نمای تازه با پیش‌فرضِ خودش به آخر می‌آید — چینشِ قدیمی
     * قابلیتِ تازه را پنهان نمی‌کند.
     *
     * @param  list<array{key: string, visible: bool}>|null  $stored
     * @return list<array{key: string, label: string, visible: bool}>
     */
    public static function resolve(string $kind, ?array $stored): array
    {
        $known = self::for($kind);
        $result = [];
        foreach ($stored ?? [] as $row) {
            $key = $row['key'];
            if (isset($known[$key])) {
                $result[] = ['key' => $key, 'label' => $known[$key]['label'], 'visible' => $row['visible']];
                unset($known[$key]);
            }
        }
        foreach ($known as $key => $widget) {
            $result[] = ['key' => $key, ...$widget];
        }

        return $result;
    }
}
