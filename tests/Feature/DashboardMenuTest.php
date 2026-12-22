<?php

namespace Tests\Feature;

use App\Enums\ComplexType;
use App\Enums\ManagerPermission;
use App\Enums\PlanTier;
use App\Enums\UserRole;
use App\Models\Complex;
use App\Models\ComplexMembership;
use App\Models\User;
use App\Services\Account\MembershipLedger;
use App\Support\Dashboard\DashboardMenu;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\TestPlans;
use Tests\TestCase;

/**
 * منوی نوارِ سمتِ راستِ پنج داشبورد (مرحلهٔ ۱۶ · فاز ۱).
 *
 * فهرست‌ها **عینِ متنِ اسناد** نوشته شده‌اند («تمامی آیتم‌ها باید دقیقاً مثل زیر باشند و آیتمی غیر از آیتم‌های زیر وجود
 * نداشته باشد»)، نه از خودِ `DashboardMenu` — تا تغییرِ پیکربندی بی تغییرِ سند در این‌جا دیده شود (درسِ ۱۵/۷).
 */
class DashboardMenuTest extends TestCase
{
    use RefreshDatabase;

    /** «مسکونی - مدیر» */
    private const RESIDENTIAL_MANAGER = [
        'نمای کلی' => ['داشبورد', 'تنظیمات اشتراک', 'اطلاعات مجتمع', 'اطلاعات بانکی', 'دعوت'],
        'مشخصات' => ['آیین‌نامه و مقررات', 'ساکنین', 'دفترچه تلفن'],
        'مالی' => ['قبوض و شارژ', 'بررسی پرداخت‌ها', 'گزارشات'],
        'مدیریت' => ['مدیران مجتمع', 'سرویس‌های دوره‌ای', 'نگهبانی'],
        'عمومی' => ['اطلاعیه‌ها', 'اعلان‌ها', 'پیامک', 'پیام‌رسان', 'ثبت خسارات و حوادث', 'ثبت شکایات', 'رزرو مشاعات'],
        'تنظیمات' => ['بکاپ مجتمع', 'تنظیمات داشبورد', 'پشتیبانی'],
    ];

    /** «تجاری - مدیر» */
    private const COMMERCIAL_MANAGER = [
        'نمای کلی' => ['داشبورد', 'تنظیمات اشتراک', 'اطلاعات مجتمع', 'اطلاعات بانکی', 'دعوت'],
        'مشخصات' => ['آیین‌نامه و مقررات', 'ساکنین', 'دفترچه تلفن'],
        'مالی' => ['اجاره‌بها', 'قبوض و شارژ', 'بررسی پرداخت‌ها', 'هزینه‌ها', 'درآمدها', 'گزارشات'],
        'مدیریت' => ['مدیران مجتمع', 'قراردادها', 'سرویس‌های دوره‌ای', 'فضاهای تبلیغاتی', 'نگهبانی'],
        'عمومی' => ['اطلاعیه‌ها', 'اعلان‌ها', 'پیامک', 'پیام‌رسان', 'ثبت خسارات و حوادث', 'ثبت شکایات', 'رزرو مشاعات'],
        'تنظیمات' => ['بکاپ مجتمع', 'تنظیمات داشبورد', 'پشتیبانی'],
    ];

    /** «مسکونی - واحد» */
    private const RESIDENTIAL_UNIT = [
        'نمای کلی' => ['داشبورد', 'اطلاعات واحد'],
        'مشخصات' => ['آیین‌نامه و مقررات', 'دفترچه تلفن'],
        'مالی' => ['صورت‌حساب‌های من', 'گزارشات'],
        'مدیریت' => ['مدیران مجتمع', 'سرویس‌های دوره‌ای', 'نگهبانی'],
        'عمومی' => ['اطلاعیه‌ها', 'اعلان‌ها', 'پیامک', 'پیام‌رسان', 'ثبت خسارات و حوادث', 'ثبت شکایات', 'رزرو مشاعات'],
        'تنظیمات' => ['بکاپ واحد', 'تنظیمات داشبورد', 'پشتیبانی'],
    ];

    /** «تجاری - واحد» (قراردادها در «مدیریت»؛ ع-۳) */
    private const COMMERCIAL_UNIT = [
        'نمای کلی' => ['داشبورد', 'اطلاعات واحد'],
        'مشخصات' => ['آیین‌نامه و مقررات', 'دفترچه تلفن'],
        'مالی' => ['صورت‌حساب‌های من', 'هزینه‌ها', 'درآمدها', 'گزارشات'],
        'مدیریت' => ['مدیران مجتمع', 'قراردادها', 'سرویس‌های دوره‌ای', 'نگهبانی'],
        'عمومی' => ['اطلاعیه‌ها', 'اعلان‌ها', 'پیامک', 'پیام‌رسان', 'ثبت خسارات و حوادث', 'ثبت شکایات', 'رزرو مشاعات'],
        'تنظیمات' => ['بکاپ واحد', 'تنظیمات داشبورد', 'پشتیبانی'],
    ];

    /** «ادمین» (با «سیستم» ِ دستورِ ۲۰۲۶-۱۰-۳۰؛ «اشتراک‌ها» ← «خریدها»، «اطلاع‌رسانی» ← «اطلاعیه‌ها»، بی «بازیابی حساب»؛ ت-۱) */
    private const PLATFORM = [
        'نمای کلی' => ['داشبورد', 'تنظیمات حساب', 'خریدها'],
        'مشخصات' => ['مجتمع‌ها', 'کاربران'],
        'مدیریت' => ['تبلیغات صفحه اصلی', 'فوتر و شبکه‌ها', 'بلاگ', 'حساب‌های تسهیم'],
        'عمومی' => ['اعلان‌ها', 'اطلاعیه‌ها', 'پنل پیامک', 'بازخوردها', 'تیکت‌ها'],
        'سیستم' => ['آمار پلتفرم', 'پایش و تحلیل', 'لاگ فعالیت'],
        'تنظیمات' => ['بکاپ‌گیری', 'تنظیمات داشبورد'],
    ];

    public function test_each_layout_is_exactly_the_document(): void
    {
        $expected = [
            DashboardMenu::RESIDENTIAL_MANAGER => self::RESIDENTIAL_MANAGER,
            DashboardMenu::COMMERCIAL_MANAGER => self::COMMERCIAL_MANAGER,
            DashboardMenu::RESIDENTIAL_UNIT => self::RESIDENTIAL_UNIT,
            DashboardMenu::COMMERCIAL_UNIT => self::COMMERCIAL_UNIT,
            DashboardMenu::PLATFORM => self::PLATFORM,
        ];

        foreach ($expected as $kind => $document) {
            $menu = DashboardMenu::for($kind, fn () => true, fn () => true, fn () => null);
            $this->assertSame($document, $this->labels($menu), $kind);
        }
    }

    public function test_me_serves_the_menu_of_the_dashboard_the_server_chose(): void
    {
        [$residential, $manager] = $this->managed(ComplexType::Residential);
        [, $commercialManager] = $this->managed(ComplexType::Commercial);

        $this->assertSame(DashboardMenu::RESIDENTIAL_MANAGER, $this->menu($manager)['kind']);
        $this->assertSame(self::RESIDENTIAL_MANAGER, $this->labels($this->menu($manager)['sections']));
        $this->assertSame(self::COMMERCIAL_MANAGER, $this->labels($this->menu($commercialManager)['sections']));

        $owner = User::factory()->create(['complex_id' => $residential->id, 'role' => UserRole::Owner, 'is_active' => true]);
        $this->assertSame(DashboardMenu::RESIDENTIAL_UNIT, $this->menu($owner)['kind']);
        $this->assertSame(self::RESIDENTIAL_UNIT, $this->labels($this->menu($owner)['sections']));

        $admin = User::factory()->create(['complex_id' => null, 'role' => UserRole::SuperAdmin, 'is_active' => true]);
        $this->assertSame(self::PLATFORM, $this->labels($this->menu($admin)['sections']));
    }

    public function test_an_item_outside_the_plan_says_which_plan_opens_it_and_an_unbuilt_one_is_soon(): void
    {
        [$complex, $manager] = $this->managed(ComplexType::Commercial);
        TestPlans::subscribe($complex, PlanTier::Basic);

        $items = collect($this->menu($manager)['sections'])->flatMap(fn (array $s) => $s['items'])->keyBy('key');

        $this->assertSame('open', $items['bills']['state']);
        $this->assertSame('locked', $items['incomes']['state']);
        $this->assertSame('حرفه‌ای', $items['incomes']['requiredTier']);
        $this->assertSame('locked', $items['contracts']['state']);
        $this->assertSame('پیشرفته', $items['contracts']['requiredTier']);
        // صفحه هنوز ساخته نشده: «به‌زودی»، بی پیوندِ بی‌مقصد
        $this->assertSame('soon', $items['rent']['state']);
        $this->assertNull($items['rent']['path']);
        $this->assertSame('soon', $items['bank-information']['state']);
    }

    public function test_a_sub_manager_sees_only_what_was_granted_and_what_every_manager_has(): void
    {
        [$complex] = $this->managed(ComplexType::Residential);
        TestPlans::subscribe($complex, PlanTier::Advanced);
        $sub = User::factory()->create(['complex_id' => null, 'role' => UserRole::Owner, 'is_active' => true]);
        app(MembershipLedger::class)->start($sub, $complex, UserRole::ComplexAdmin, ComplexMembership::SOURCE_INVITATION);
        ComplexMembership::query()->where('user_id', $sub->id)->update(['permissions' => json_encode([ManagerPermission::Guards->value])]);

        $keys = collect($this->menu($sub->fresh())['sections'])->flatMap(fn (array $s) => array_column($s['items'], 'key'))->all();

        $this->assertContains('guards', $keys);
        $this->assertContains('dashboard', $keys);
        $this->assertContains('messenger', $keys);
        $this->assertNotContains('services', $keys, 'مجوزِ نداده‌شده');
        foreach (['bills', 'payments', 'residents', 'invitations', 'subscription', 'sms', 'complex-backup'] as $primaryOnly) {
            $this->assertNotContains($primaryOnly, $keys, $primaryOnly);
        }
    }

    public function test_the_initial_and_choose_dashboards_have_no_side_menu(): void
    {
        $user = User::factory()->create(['complex_id' => null, 'role' => UserRole::Owner, 'is_active' => true]);

        $this->assertNull($this->actingAs($user)->getJson('/api/v1/me')->assertOk()->json('user.menu'));
    }

    /* ── کمکی ───────────────────────────────────────────────────────────── */

    /** @return array{0: Complex, 1: User} */
    private function managed(ComplexType $type): array
    {
        $complex = Complex::factory()->create(['type' => $type]);
        $manager = User::factory()->create(['complex_id' => $complex->id, 'role' => UserRole::ComplexAdmin, 'is_active' => true]);

        return [$complex, $manager];
    }

    /** @return array{kind: string, sections: list<array<string, mixed>>} */
    private function menu(User $user): array
    {
        $this->flushSession();

        return $this->actingAs($user)->getJson('/api/v1/me')->assertOk()->json('user.menu');
    }

    /**
     * @param  list<array<string, mixed>>  $sections
     * @return array<string, list<string>>
     */
    private function labels(array $sections): array
    {
        return collect($sections)->mapWithKeys(fn (array $s) => [$s['title'] => array_column($s['items'], 'label')])->all();
    }
}
