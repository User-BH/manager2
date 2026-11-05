<?php

namespace Tests\Feature;

use App\Enums\ComplexType;
use App\Enums\Feature;
use App\Enums\PlanTier;
use App\Enums\UserRole;
use App\Models\Complex;
use App\Models\ComplexMembership;
use App\Models\Income;
use App\Models\Plan;
use App\Models\Reminder;
use App\Models\SmsCampaign;
use App\Models\User;
use App\Services\Account\MembershipLedger;
use App\Services\Calendar\ReminderDispatcher;
use App\Services\Subscription\Entitlements;
use App\Support\Jalali;
use App\Support\PlanCatalog;
use App\Support\SessionContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\TestPlans;
use Tests\TestCase;

/**
 * کاتالوگِ قابلیت و دروازه‌ی سمتِ سرور (مرحلهٔ ۱۴/۱؛ سندِ داشبوردِ ثبت‌نامِ اولیه ۷.۱ تا ۷.۱۰).
 *
 * هر سطح فقط امکاناتِ خودش و سطح‌های پایین‌تر را دارد؛ مسیرِ مستقیمِ API، Job و فایل همان پاسخِ رابط را می‌دهند؛ پلنِ
 * یک مجتمع به مجتمعِ دیگرِ همان حساب نمی‌رسد؛ اشتراکِ پیشینه تا پایانِ دوره‌اش دسترسیِ دیروز را نگه می‌دارد (د-۱).
 */
class EntitlementTest extends TestCase
{
    use RefreshDatabase;

    private Complex $complex;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->complex = Complex::factory()->create(['name' => 'مجتمع پلن']);
        $this->manager = User::factory()->create([
            'complex_id' => $this->complex->id, 'role' => UserRole::ComplexAdmin, 'is_active' => true,
        ]);
    }

    /* ── سلسله‌مراتب ─────────────────────────────────────────────────────── */

    public function test_each_tier_has_exactly_its_own_and_the_lower_features(): void
    {
        $entitlements = app(Entitlements::class);
        $tiers = [null, PlanTier::Basic, PlanTier::Professional, PlanTier::Advanced];

        foreach ($tiers as $tier) {
            $complex = Complex::factory()->create();
            if ($tier !== null) {
                TestPlans::subscribe($complex, $tier);
            }
            $rank = $tier?->rank() ?? PlanTier::Basic->rank();

            foreach (Feature::cases() as $feature) {
                $this->assertSame(
                    $feature->tier()->rank() <= $rank,
                    $entitlements->allows($complex, $feature),
                    ($tier?->value ?? 'بی‌اشتراک').' / '.$feature->value,
                );
            }
        }
    }

    public function test_a_basic_complex_is_refused_every_professional_route_with_a_402(): void
    {
        $this->asManager()->postJson('/api/v1/reminders', $this->reminder())
            ->assertStatus(402)->assertJsonPath('feature', 'calendar_reminders')->assertJsonPath('upgradeRequired', true);
        $this->asManager()->getJson('/api/v1/reminders')->assertStatus(402);
        $this->asManager()->withConfirmedPassword()->postJson('/api/v1/managers', ['phone' => '09121234567'])
            ->assertStatus(402)->assertJsonPath('feature', 'manager_accounts');
        $this->asManager()->postJson('/api/v1/finance/incomes', $this->income())
            ->assertStatus(402)->assertJsonPath('requiredTier', 'professional');

        $this->assertSame(0, Reminder::withoutGlobalScopes()->count());
        $this->assertSame(0, Income::withoutGlobalScopes()->count());
    }

    public function test_professional_opens_its_routes_but_not_the_advanced_ones(): void
    {
        TestPlans::subscribe($this->complex, PlanTier::Professional);

        $this->asManager()->postJson('/api/v1/reminders', $this->reminder())->assertCreated();
        $this->asManager()->withConfirmedPassword()->postJson('/api/v1/managers', ['phone' => '09121234567'])->assertCreated();
        $this->asManager()->postJson('/api/v1/finance/incomes', $this->income())->assertSuccessful();

        // Excel و دستیار مالِ پیشرفته‌اند — مسیرِ مستقیم هم بسته
        $this->asManager()->get('/bills/export.xlsx?period='.Jalali::currentPeriod())->assertStatus(402);
        $this->asManager()->postJson('/api/v1/assistant/ask', ['question' => 'موجودی صندوق'])->assertForbidden();
        $this->assertFalse($this->asManager()->getJson('/api/v1/me')->json('user.assistant'));
    }

    public function test_the_tier_comes_from_the_server_not_from_the_request(): void
    {
        $advanced = TestPlans::create(['name' => 'پیشرفته', 'slug' => 'adv', 'tier' => 'advanced', 'price' => 1, 'months' => 1]);

        $this->asManager()->postJson('/api/v1/reminders', [...$this->reminder(), 'plan_id' => $advanced->id, 'tier' => 'advanced'])
            ->assertStatus(402);
        $this->asManager()->withHeader('X-Plan', 'advanced')->getJson('/api/v1/reminders?plan=advanced')->assertStatus(402);
    }

    /* ── مالکیتِ پلن (۷.۶) ───────────────────────────────────────────────── */

    public function test_the_plan_of_one_complex_never_opens_a_feature_in_another_of_the_same_account(): void
    {
        TestPlans::subscribe($this->complex, PlanTier::Advanced);
        $other = Complex::factory()->create(['name' => 'مجتمع دوم']);
        app(MembershipLedger::class)->start($this->manager, $other, UserRole::ComplexAdmin, ComplexMembership::SOURCE_DIRECT, activate: false);

        $this->in($this->complex)->postJson('/api/v1/reminders', $this->reminder())->assertCreated();
        $this->in($other)->postJson('/api/v1/reminders', $this->reminder())->assertStatus(402);

        $this->assertContains('ai_assistant', $this->in($this->complex)->getJson('/api/v1/me')->json('user.entitlements'));
        $this->assertNotContains('calendar_reminders', $this->in($other)->getJson('/api/v1/me')->json('user.entitlements'));
    }

    /* ── اشتراکِ پیشینه (د-۱) ────────────────────────────────────────────── */

    public function test_a_legacy_subscription_keeps_yesterdays_access_until_it_ends(): void
    {
        $subscription = TestPlans::subscribe($this->complex, PlanTier::Basic);
        DB::table('subscriptions')->where('id', $subscription->id)->update(['legacy_entitlements' => true]);

        // تقویم و مدیر و درآمد تا دیروز برای همه باز بودند
        $this->asManager()->postJson('/api/v1/reminders', $this->reminder())->assertCreated();
        $this->asManager()->postJson('/api/v1/finance/incomes', $this->income())->assertSuccessful();
        // ولی دستیار پیش از این هم فقط پیشرفته بود
        $this->assertFalse(app(Entitlements::class)->allows($this->complex, Feature::AiAssistant));

        // پایانِ دوره: قاعده‌ی پلن
        $this->travelTo($subscription->ends_at->addDay());
        $this->asManager()->postJson('/api/v1/reminders', $this->reminder(['target_date' => now()->addDays(5)->toDateString()]))
            ->assertStatus(402);
    }

    public function test_only_subscriptions_live_at_the_migration_become_legacy(): void
    {
        $live = TestPlans::subscribe($this->complex, PlanTier::Basic);
        $ended = TestPlans::subscribe(Complex::factory()->create(), PlanTier::Basic);
        $ended->forceFill(['ends_at' => now()->subDay()])->save();

        $migration = require base_path('database/migrations/2026_11_01_000002_add_legacy_entitlements_to_subscriptions.php');
        // خودِ مهاجرت، از نو: ستون برداشته و دوباره ساخته می‌شود و پرچم را می‌گذارد
        $migration->down();
        $migration->up();

        $this->assertTrue($live->fresh()->legacy_entitlements);
        $this->assertFalse($ended->fresh()->legacy_entitlements);
    }

    /* ── داده می‌ماند، Job هم می‌پرسد (۷.۵ و ۷.۹) ─────────────────────────── */

    public function test_a_lapsed_plan_keeps_the_data_and_the_job_stops_sending(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-10-27 10:00:00', 'UTC'));
        $subscription = TestPlans::subscribe($this->complex, PlanTier::Professional);
        $this->asManager()->postJson('/api/v1/finance/incomes', $this->income())->assertSuccessful();
        $this->asManager()->postJson('/api/v1/reminders', $this->reminder(['target_date' => '2026-11-10']))->assertCreated();

        $subscription->forceFill(['ends_at' => now()->subMinute()])->save();

        // درآمدِ ثبت‌شده در مالی می‌ماند؛ فقط ساختنِ تازه بسته است
        $this->assertSame(1, Income::withoutGlobalScopes()->count());
        $this->asManager()->getJson('/api/v1/finance')->assertOk();
        $this->asManager()->postJson('/api/v1/finance/incomes', $this->income())->assertStatus(402);

        // لحظه‌ی یادآور می‌رسد؛ پلن دیگر تقویم ندارد — فرستاده نمی‌شود ولی ردیف هم پاک نمی‌شود
        $this->travelTo(CarbonImmutable::parse('2026-11-09 06:00:00', 'UTC'));
        $this->assertSame(0, app(ReminderDispatcher::class)->dispatchDue());
        $this->assertSame(1, Reminder::withoutGlobalScopes()->count());
    }

    /* ── کارت و `/me` ───────────────────────────────────────────────────── */

    public function test_the_cards_list_only_built_features_and_mark_the_rest_as_upcoming(): void
    {
        $basic = Plan::create(['name' => 'پایه', 'slug' => 'b', 'tier' => 'basic', 'complex_type' => ComplexType::Residential, 'price' => 1, 'months' => 1, 'unit_limit' => 30]);
        $pro = Plan::create(['name' => 'حرفه‌ای', 'slug' => 'p', 'tier' => 'professional', 'complex_type' => ComplexType::Residential, 'price' => 1, 'months' => 1]);
        $adv = Plan::create(['name' => 'پیشرفته', 'slug' => 'a', 'tier' => 'advanced', 'complex_type' => ComplexType::Residential, 'price' => 1, 'months' => 1]);

        $this->assertNotContains(Feature::CalendarReminders->label(), PlanCatalog::capabilities($basic));
        $this->assertContains(Feature::CalendarReminders->label(), PlanCatalog::capabilities($pro));
        $this->assertNotContains(Feature::AiAssistant->label(), PlanCatalog::capabilities($pro));
        $this->assertContains(Feature::AiAssistant->label(), PlanCatalog::capabilities($adv));

        // ۱۴/۷: اسناد ساخته شدند و فقط مالِ پلنِ پیشرفته‌اند؛ چیزی «به‌زودی» نمانده
        foreach ([$basic, $pro] as $plan) {
            $this->assertNotContains(Feature::Contracts->label(), PlanCatalog::capabilities($plan));
            $this->assertNotContains(Feature::MeetingMinutes->label(), PlanCatalog::capabilities($plan));
        }
        $this->assertContains(Feature::Contracts->label(), PlanCatalog::capabilities($adv));
        $this->assertContains(Feature::MeetingMinutes->label(), PlanCatalog::capabilities($adv));
        $this->assertSame([], PlanCatalog::upcoming($adv));

        // سهمیه‌ی پیامک با معنای دقیقِ «بی‌محدودیت»
        $this->assertContains('پیامکِ یادآوریِ شارژ: ۱ بار در ماه', PlanCatalog::capabilities($basic));
        $this->assertContains('پیامکِ یادآوریِ شارژ: ۳ بار در ماه', PlanCatalog::capabilities($pro));
        $this->assertStringContainsString('در روز', implode(' ', PlanCatalog::capabilities($adv)));
        $this->assertNotContains('کیف پول و تاریخچه‌ی پرداخت', PlanCatalog::base());
    }

    public function test_me_reports_the_same_keys_the_server_enforces(): void
    {
        TestPlans::subscribe($this->complex, PlanTier::Professional);
        $keys = $this->asManager()->getJson('/api/v1/me')->assertOk()->json('user.entitlements');

        foreach (Feature::cases() as $feature) {
            $this->assertSame(app(Entitlements::class)->allows($this->complex, $feature), in_array($feature->value, $keys, true), $feature->value);
        }
    }

    /* ── سهمیه‌ی پیامک (د-۲) ─────────────────────────────────────────────── */

    public function test_the_sms_quota_follows_the_plan(): void
    {
        $period = Jalali::currentPeriod();
        $send = fn () => SmsCampaign::create(['complex_id' => $this->complex->id, 'period' => $period, 'sequence' => SmsCampaign::where('complex_id', $this->complex->id)->count() + 1, 'recipients' => 1, 'template' => 'x']);

        $status = fn () => $this->asManager()->getJson('/api/v1/sms-campaign')->assertOk();
        $this->assertSame(1, $status()->json('quota'));

        $subscription = TestPlans::subscribe($this->complex, PlanTier::Professional);
        $this->assertSame(3, $status()->json('quota'));
        $send();
        $send();
        $this->assertSame(1, $status()->json('quotaRemaining'));
        $this->assertFalse($status()->json('quotaUsed'));
        $send();
        $this->assertTrue($status()->json('quotaUsed'));
        $this->assertStringContainsString('سهمیه', (string) $status()->json('blockReason'));

        // پیشرفته: بی‌سقفِ ماهانه، یک بار در روز
        $subscription->forceFill(['plan_id' => Plan::where('slug', 'test-advanced')->value('id') ?? TestPlans::subscribe(Complex::factory()->create(), PlanTier::Advanced)->plan_id])->save();
        $this->assertNull($status()->json('quota'));
        $this->assertTrue($status()->json('quotaUsed'), 'سقفِ روزانه پس از ارسالِ امروز باز ماند.');
        $this->travel(1)->days();
        $this->assertFalse($status()->json('quotaUsed'));
    }

    /* ── کمکی ───────────────────────────────────────────────────────────── */

    /** نشستِ تازه در هر درخواست: سفر در زمان (پایانِ دوره، روزِ بعد) نشستِ قبلی را منقضی می‌کند */
    private function asManager(): static
    {
        $this->flushSession();

        return $this->actingAs($this->manager);
    }

    private function in(Complex $complex): static
    {
        $this->flushSession();
        $this->defaultCookies = [];
        $this->withCredentials();
        $this->withCookie(SessionContext::COOKIE, $this->manager->id.':'.$complex->id);

        return $this->actingAs(User::withoutGlobalScopes()->findOrFail($this->manager->id));
    }

    /** @return array<string, mixed> */
    private function reminder(array $overrides = []): array
    {
        return [
            'title' => 'جلسه', 'description' => null, 'target_date' => now()->addDays(10)->toDateString(),
            'lead_days' => 1, 'remind_time' => '09:00', ...$overrides,
        ];
    }

    /** @return array<string, mixed> */
    private function income(): array
    {
        return ['title' => 'اجاره‌ی پشت‌بام', 'amount' => 500000, 'period' => Jalali::currentPeriod()];
    }
}
