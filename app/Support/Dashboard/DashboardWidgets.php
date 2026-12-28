<?php

namespace App\Support\Dashboard;

use App\Enums\ComplexType;
use App\Enums\Feature;

/**
 * نماهای آیتمِ «داشبورد» و ترتیبِ پیش‌فرضشان (مرحلهٔ ۱۶ · فاز ۵؛ سند: «همه‌ی موارد نشان داده نمی‌شوند بلکه تعدادی … و کاربر
 * می‌تواند از تنظیمات داشبورد تغییر دهد»).
 *
 * این‌جا فقط «چه چیزی می‌تواند باشد»؛ داده و مجوزِ هر نما با `ManagerOverview`، `UnitOverview` و `/dashboard` است. نمای
 * قابلیتی که به نوعِ مجتمع عرضه نمی‌شود در فهرست نیست. `true` یعنی در چینشِ پیش‌فرض دیده می‌شود: فقط آنچه هر روز لازم است
 * (پول، قبض، پرداخت، دعوت، اعلان، نظرسنجی)؛ بقیه با یک تیک در «تنظیمات داشبورد» («جزئیات ۳»، بندِ ۴).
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
        'expenses' => ['هزینه‌ها', false, Feature::Expenses],
        'incomes' => ['درآمدها', false, Feature::Incomes],
        'join-requests' => ['دعوت‌ها و درخواست‌ها', true],
        'notices' => ['اعلان‌ها', true],
        'messenger' => ['پیام‌رسان', false],
        'services' => ['سرویس‌های دوره‌ای', false],
        'guards' => ['نگهبانی', false],
        'incidents' => ['خسارات و حوادث', false, Feature::Incidents],
        'complaints' => ['شکایات', false, Feature::Complaints],
        'amenities' => ['رزرو مشاعات', false, Feature::Amenities],
        'contracts' => ['قراردادها', false, Feature::Contracts],
        'ad-spaces' => ['فضاهای تبلیغاتی', false, Feature::AdSpaces],
        'payment-status' => ['نمودار وضعیت پرداخت', false],
        'trend' => ['نمودار روند مالی', false],
        'debtors' => ['بدهکاران', false],
        'plan' => ['پلن و اشتراک', false],
        'managers' => ['مدیران مجتمع', false],
        'information' => ['اطلاعات مجتمع', false],
        'bank' => ['اطلاعات بانکی', false],
        'sms' => ['سهمیه‌ی پیامک', false, Feature::Sms],
    ];

    /** @var array<string, array{0: string, 1: bool, 2?: Feature}> */
    private const UNIT = [
        'polls' => ['نظرسنجی‌های پیام‌رسان', true, Feature::Messenger],
        'finance-summary' => ['خلاصه‌ی بدهی', true],
        'bills' => ['صورت‌حساب‌های من', true],
        'expenses' => ['هزینه‌ها', false, Feature::Expenses],
        'incomes' => ['درآمدها', false, Feature::Incomes],
        'announcements' => ['اعلان‌ها و اطلاعیه‌ها', true],
        'messenger' => ['پیام‌رسان', false],
        'services' => ['سرویس‌های دوره‌ای', false],
        'guards' => ['نگهبانی', false],
        'incidents' => ['خسارات و حوادث', false, Feature::Incidents],
        'complaints' => ['شکایات', false, Feature::Complaints],
        'amenities' => ['رزرو مشاعات', false, Feature::Amenities],
        'units' => ['واحد و آخرین قبض', true],
        'managers' => ['مدیران مجتمع', false],
    ];

    /** کارت‌های `PlatformOverview`؛ نامِ هر کارت همین‌جاست (۱۶/۱۲) @var array<string, array{0: string, 1: bool, 2?: Feature}> */
    private const PLATFORM = [
        'users_total' => ['کل کاربران', true],
        'users_active' => ['کاربران فعال', false],
        'users_registered' => ['ثبت‌نام این بازه', false],
        'complexes_total' => ['کل مجتمع‌ها', true],
        'complexes_active' => ['مجتمع‌های فعال', false],
        'complexes_types' => ['مسکونی / تجاری', false],
        'units_total' => ['کل واحدها', false],
        'subscriptions_active' => ['اشتراک‌های فعال', true],
        'subscriptions_expired' => ['اشتراک‌های منقضی', false],
        'plan_purchases' => ['خرید پلن در بازه', false],
        'plan_revenue' => ['مبلغ خرید پلن در بازه', true],
        'payments_pending' => ['پرداخت در انتظار', true],
        'payments_failed' => ['پرداخت ناموفق در بازه', false],
        'tickets_open' => ['تیکت‌های باز', true],
        'tickets_unanswered' => ['تیکت بی‌پاسخ', true],
        'feedback_new' => ['بازخورد جدید', false],
        'events_important' => ['رویدادهای مهم', true],
        'backup_last' => ['آخرین بکاپ', false],
        'monitoring' => ['خطای حل‌نشده و Job ناموفق', false],
        'errors' => ['خطا در بازه', true],
        'complexes' => ['جدیدترین مجتمع‌ها', false],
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
