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
use App\Models\Subscription;
use App\Models\User;
use App\Services\Account\MembershipLedger;
use App\Services\Calendar\ReminderDispatcher;
use App\Services\Subscription\Entitlements;
use App\Support\Jalali;
use App\Support\PlanCatalog;
use App\Support\SessionContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\TestPlans;
use Tests\TestCase;

/**
 * ماتریسِ قابلیت و دروازه‌ی سمتِ سرور (مرحلهٔ ۱۴/۱؛ ماتریسِ مرحلهٔ ۱۶ از سندِ «اولیه» ِ ساختار).
 *
 * ماتریس با فهرستِ **صریحِ سند** سنجیده می‌شود، نه با خودِ enum (درسِ ۱۵/۷). هر سطح فقط امکاناتِ خودش و سطح‌های
 * پایین‌تر را دارد؛ قابلیتِ «فقط تجاری» با هیچ پلنی در مسکونی باز نمی‌شود (۴۰۳، نه پیشنهادِ ارتقا)؛ مسیرِ مستقیمِ API،
 * Job و فایل همان پاسخِ رابط را می‌دهند؛ پلنِ یک مجتمع به مجتمعِ دیگرِ همان حساب نمی‌رسد؛ دسترسیِ «پیشینه» نیست (ت-۳).
 */
class EntitlementTest extends TestCase
{
    use RefreshDatabase;

    /**
     * عیناً متنِ کارت‌های سندِ «اولیه»: آنچه هر سطح **می‌افزاید**. سهمیه‌ی پیامک عدد است و جداگانه سنجیده می‌شود.
     *
     * @var array<string, array<string, list<string>>>
     */
    private const DOCUMENT = [
        'residential' => [
            'basic' => ['rules', 'residents', 'phone_book', 'bills', 'payment_review', 'managers', 'periodic_services', 'guard', 'announcements', 'messenger', 'polls'],
            'professional' => ['online_bill_payment', 'reports', 'incidents', 'complaints', 'sms'],
            'advanced' => ['amenities', 'calendar_reminders', 'automatic_alerts', 'ai_assistant'],
        ],
        'commercial' => [
            'basic' => ['rules', 'residents', 'phone_book', 'rent', 'bills', 'payment_review', 'managers', 'periodic_services', 'guard', 'announcements', 'messenger', 'polls'],
            'professional' => ['online_bill_payment', 'reports', 'expenses', 'incomes', 'incidents', 'complaints', 'sms'],
            'advanced' => ['contracts', 'ad_spaces', 'amenities', 'calendar_reminders', 'automatic_alerts', 'ai_assistant'],
        ],
    ];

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

    /* ── ماتریس ──────────────────────────────────────────────────────────── */

    public function test_the_matrix_is_exactly_the_document(): void
    {
        foreach (ComplexType::cases() as $type) {
            foreach (PlanTier::cases() as $tier) {
                $keys = array_map(fn (Feature $f) => $f->value, Feature::introducedIn($tier, $type));
                $this->assertEqualsCanonicalizing(self::DOCUMENT[$type->value][$tier->value], $keys, "{$type->value} / {$tier->value}");
            }
        }

        // بازنشسته‌ها (ت-۱) به هیچ نوعی عرضه نمی‌شوند
        foreach ([Feature::ServiceRequests, Feature::BuildingFund, Feature::MeetingMinutes] as $retired) {
            $this->assertTrue($retired->isRetired());
            foreach (ComplexType::cases() as $type) {
                $this->assertNull($retired->tierFor($type));
            }
        }
    }

    public function test_each_tier_of_each_type_opens_exactly_its_own_and_the_lower_features(): void
    {
        $entitlements = app(Entitlements::class);

        foreach (ComplexType::cases() as $type) {
            foreach ([null, ...PlanTier::cases()] as $tier) {
                $complex = Complex::factory()->create(['type' => $type]);
                if ($tier !== null) {
                    TestPlans::subscribe($complex, $tier);
                }

                $open = [];
                foreach (PlanTier::cases() as $level) {
                    if ($level->rank() <= ($tier ?? PlanTier::Basic)->rank()) {
                        $open = [...$open, ...self::DOCUMENT[$type->value][$level->value]];
                    }
                }

                foreach (Feature::cases() as $feature) {
                    $this->assertSame(
                        in_array($feature->value, $open, true),
                        $entitlements->allows($complex, $feature),
                        $type->value.' / '.($tier?->value ?? 'بی‌اشتراک').' / '.$feature->value,
                    );
                }
            }
        }
    }

    public function test_a_basic_complex_is_refused_every_higher_route_with_a_402(): void
    {
        // تقویم پیشرفته است؛ مدیرانِ اصلی و فرعی پایه — هر پلنی مدیر می‌افزاید
        $this->asManager()->postJson('/api/v1/reminders', $this->reminder())
            ->assertStatus(402)->assertJsonPath('feature', 'calendar_reminders')
            ->assertJsonPath('upgradeRequired', true)->assertJsonPath('requiredTier', 'advanced');
        $this->asManager()->getJson('/api/v1/reminders')->assertStatus(402);
        $member = User::factory()->create(['complex_id' => $this->complex->id, 'role' => UserRole::Owner, 'is_active' => true]);
        $this->asManager()->withConfirmedPassword()->postJson("/api/v1/managers/{$member->id}/primary")->assertOk();

        // درآمد در تجاریِ پایه: پلنِ حرفه‌ای بازش می‌کند
        $this->commercial();
        $this->asManager()->postJson('/api/v1/ledger/incomes', $this->income())
            ->assertStatus(402)->assertJsonPath('requiredTier', 'professional');

        $this->assertSame(0, Reminder::withoutGlobalScopes()->count());
        $this->assertSame(0, Income::withoutGlobalScopes()->count());
    }

    public function test_a_commercial_only_feature_is_closed_to_a_residential_complex_whatever_its_plan(): void
    {
        TestPlans::subscribe($this->complex, PlanTier::Advanced);

        // ۴۰۳ و بی پیشنهادِ ارتقا: هیچ پلنی در مسکونی درآمد و قرارداد ندارد
        $this->asManager()->postJson('/api/v1/ledger/incomes', $this->income())
            ->assertForbidden()->assertJsonPath('code', 'plan.feature_unavailable')->assertJsonPath('upgradeRequired', false);
        $this->asManager()->getJson('/api/v1/contracts/people')->assertForbidden();
        $this->assertSame(0, Income::withoutGlobalScopes()->count());

        $keys = $this->asManager()->getJson('/api/v1/me')->json('user.entitlements');
        $this->assertContains('ai_assistant', $keys);
        $this->assertNotContains('incomes', $keys);
        $this->assertNotContains('rent', $keys);
    }

    public function test_retired_features_are_refused_on_every_plan_and_type(): void
    {
        $this->commercial();
        TestPlans::subscribe($this->complex, PlanTier::Advanced);

        // صورت‌جلسات با ۱۶/۱۱ از کد هم رفت؛ مسیری نمانده که بسته باشد
        $this->asManager()->getJson('/api/v1/meeting-minutes/options')->assertNotFound();
        // قرارداد و فضای تبلیغاتی در تجاریِ پیشرفته بازند
        $this->asManager()->getJson('/api/v1/ad-spaces')->assertOk();
        $this->asManager()->getJson('/api/v1/contracts/people')->assertOk();
    }

    public function test_professional_opens_its_routes_but_not_the_advanced_ones(): void
    {
        $this->commercial();
        TestPlans::subscribe($this->complex, PlanTier::Professional);

        $this->asManager()->postJson('/api/v1/ledger/incomes', $this->income())->assertSuccessful();
        // خروجیِ فایلِ گزارش بخشی از «گزارش‌گیریِ کاملِ مالی» ِ حرفه‌ای است
        $this->asManager()->get('/reports/bills.xlsx?from='.Jalali::currentPeriod())->assertOk();

        // تقویم، قرارداد و دستیار مالِ پیشرفته‌اند — مسیرِ مستقیم هم بسته
        $this->asManager()->postJson('/api/v1/reminders', $this->reminder())->assertStatus(402);
        $this->asManager()->getJson('/api/v1/contracts/people')->assertStatus(402)->assertJsonPath('requiredTier', 'advanced');
        $this->asManager()->postJson('/api/v1/assistant/ask', ['question' => 'موجودی']);
        $this->assertFalse($this->asManager()->getJson('/api/v1/me')->json('user.assistant'));
    }

    public function test_reports_export_needs_the_professional_plan(): void
    {
        $this->asManager()->get('/reports/bills.xlsx?from='.Jalali::currentPeriod())
            ->assertStatus(402)->assertJsonPath('feature', 'reports');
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

    /* ── بی دسترسیِ پیشینه (ت-۳) ─────────────────────────────────────────── */

    public function test_there_is_no_legacy_access_any_more(): void
    {
        $this->assertFalse(Schema::hasColumn('subscriptions', 'legacy_entitlements'));

        // اشتراکِ پایه‌ای که پیش از ۱۴/۱ هم فعال بوده، دقیقاً همان پایه است
        TestPlans::subscribe($this->complex, PlanTier::Basic);
        $this->asManager()->postJson('/api/v1/reminders', $this->reminder())->assertStatus(402);

        // پلنِ قدیمیِ بی سطح هم «پایه» است، نه «همه‌چیز»
        $legacy = Plan::create(['name' => 'قدیمی', 'slug' => 'legacy', 'price' => 1, 'months' => 1, 'real_gateway' => true, 'excel_export' => true]);
        $this->assertNull($legacy->fresh()->tier);
        Subscription::withoutGlobalScopes()->where('complex_id', $this->complex->id)->update(['plan_id' => $legacy->id]);
        $this->assertFalse(app(Entitlements::class)->allows($this->complex, Feature::OnlineBillPayment));
        $this->assertFalse(app(Entitlements::class)->allows($this->complex, Feature::Reports));
    }

    /* ── داده می‌ماند، Job هم می‌پرسد (۷.۵ و ۷.۹) ─────────────────────────── */

    public function test_a_lapsed_plan_keeps_the_data_and_the_job_stops_sending(): void
    {
        $this->commercial();
        $this->travelTo(CarbonImmutable::parse('2026-10-27 10:00:00', 'UTC'));
        $subscription = TestPlans::subscribe($this->complex, PlanTier::Advanced);
        $this->asManager()->postJson('/api/v1/ledger/incomes', $this->income())->assertSuccessful();
        $this->asManager()->postJson('/api/v1/reminders', $this->reminder(['target_date' => '2026-11-10']))->assertCreated();

        $subscription->forceFill(['ends_at' => now()->subMinute()])->save();

        // ۱۶/۱: امکانات بسته (قفلِ انقضا، پیش از قابلیتِ پلن)؛ درآمدِ ثبت‌شده و تاریخچه می‌ماند
        $this->assertSame(1, Income::withoutGlobalScopes()->count());
        $this->asManager()->getJson('/api/v1/ledger/incomes')->assertStatus(423)->assertJsonPath('code', 'subscription.expired');
        $this->asManager()->postJson('/api/v1/ledger/incomes', $this->income())->assertStatus(423);

        // لحظه‌ی یادآور می‌رسد؛ پلن دیگر تقویم ندارد — فرستاده نمی‌شود ولی ردیف هم پاک نمی‌شود
        $this->travelTo(CarbonImmutable::parse('2026-11-09 06:00:00', 'UTC'));
        $this->assertSame(0, app(ReminderDispatcher::class)->dispatchDue());
        $this->assertSame(1, Reminder::withoutGlobalScopes()->count());
    }

    /* ── کارت و `/me` ───────────────────────────────────────────────────── */

    public function test_the_cards_follow_the_matrix_of_their_type(): void
    {
        $plan = fn (string $tier, ComplexType $type) => Plan::create(['name' => $tier, 'slug' => $tier.'-'.$type->value, 'tier' => $tier, 'complex_type' => $type, 'price' => 1, 'months' => 1]);
        $basic = $plan('basic', ComplexType::Residential);
        $pro = $plan('professional', ComplexType::Residential);
        $adv = $plan('advanced', ComplexType::Residential);
        $commercialPro = $plan('professional', ComplexType::Commercial);
        $commercialAdv = $plan('advanced', ComplexType::Commercial);

        $this->assertContains(Feature::Reports->label(), PlanCatalog::capabilities($pro));
        $this->assertNotContains(Feature::Reports->label(), PlanCatalog::capabilities($basic));
        $this->assertContains(Feature::CalendarReminders->label(), PlanCatalog::capabilities($adv));
        $this->assertNotContains(Feature::CalendarReminders->label(), PlanCatalog::capabilities($pro));

        // هزینه و درآمد و قرارداد فقط روی کارتِ تجاری
        $this->assertContains(Feature::Incomes->label(), PlanCatalog::capabilities($commercialPro));
        $this->assertNotContains(Feature::Incomes->label(), PlanCatalog::capabilities($pro));
        $this->assertContains(Feature::Contracts->label(), PlanCatalog::capabilities($commercialAdv));
        $this->assertNotContains(Feature::Contracts->label(), PlanCatalog::capabilities($adv));

        // بازنشسته روی هیچ کارتی نیست؛ «به‌زودی» هم دیگر چیزی ندارد (۱۶/۱۱)
        foreach ([$basic, $pro, $adv, $commercialPro, $commercialAdv] as $card) {
            $this->assertNotContains(Feature::MeetingMinutes->label(), PlanCatalog::capabilities($card));
            $this->assertNotContains(Feature::BuildingFund->label(), PlanCatalog::capabilities($card));
        }
        $this->assertContains(Feature::Amenities->label(), PlanCatalog::capabilities($adv));
        $this->assertNotContains(Feature::Amenities->label(), PlanCatalog::capabilities($pro));
        $this->assertContains(Feature::Complaints->label(), PlanCatalog::capabilities($pro));
        $this->assertNotContains(Feature::Complaints->label(), PlanCatalog::capabilities($basic));
        $this->assertContains(Feature::AdSpaces->label(), PlanCatalog::capabilities($commercialAdv));
        $this->assertNotContains(Feature::AdSpaces->label(), PlanCatalog::capabilities($adv));
        $this->assertSame([], PlanCatalog::upcoming($commercialAdv));

        // پیامک: پایه هیچ، حرفه‌ای ۲ و پیشرفته ۵ بار در ماه («جزئیات ۴»، بندِ ۲)
        $this->assertStringNotContainsString('پیامک', implode(' ', PlanCatalog::capabilities($basic)));
        $this->assertContains('پیامک به ساکنین: ۲ بار در ماه (حداکثر روزی ۱ بار)', PlanCatalog::capabilities($pro));
        $this->assertContains('پیامک به ساکنین: ۵ بار در ماه (حداکثر روزی ۱ بار)', PlanCatalog::capabilities($adv));
        $this->assertNotContains(Feature::Rent->label(), PlanCatalog::base());
    }

    public function test_me_reports_the_same_keys_the_server_enforces(): void
    {
        foreach ([ComplexType::Residential, ComplexType::Commercial] as $type) {
            $this->complex->forceFill(['type' => $type])->save();
            Subscription::withoutGlobalScopes()->where('complex_id', $this->complex->id)->delete();
            TestPlans::subscribe($this->complex, PlanTier::Professional);
            $keys = $this->asManager()->getJson('/api/v1/me')->assertOk()->json('user.entitlements');

            foreach (Feature::cases() as $feature) {
                $this->assertSame(app(Entitlements::class)->allows($this->complex->fresh(), $feature), in_array($feature->value, $keys, true), $type->value.' / '.$feature->value);
            }
        }
    }

    /* ── سهمیه‌ی پیامک (د-۲) ─────────────────────────────────────────────── */

    public function test_the_sms_quota_follows_the_plan(): void
    {
        $period = Jalali::currentPeriod();
        $send = fn () => SmsCampaign::create(['complex_id' => $this->complex->id, 'period' => $period, 'sequence' => SmsCampaign::where('complex_id', $this->complex->id)->count() + 1, 'recipients' => 1, 'template' => 'x']);

        // پایه: آیتمِ منو قفل است و API هم رد می‌کند
        $this->asManager()->getJson('/api/v1/sms-campaign')->assertStatus(402);
        $this->asManager()->postJson('/api/v1/sms-campaign', ['template' => 'charge_reminder'])->assertStatus(402);
        $item = fn () => collect($this->asManager()->getJson('/api/v1/me')->json('user.menu.sections'))->pluck('items')->flatten(1)->firstWhere('key', 'sms');
        $this->assertSame('locked', $item()['state']);

        $status = fn () => $this->asManager()->getJson('/api/v1/sms-campaign')->assertOk();
        foreach ([[PlanTier::Professional, 2], [PlanTier::Advanced, 5]] as [$tier, $quota]) {
            Subscription::withoutGlobalScopes()->where('complex_id', $this->complex->id)->delete();
            SmsCampaign::query()->delete();
            TestPlans::subscribe($this->complex, $tier);
            $this->assertSame('open', $item()['state']);

            for ($sent = 0; $sent < $quota; $sent++) {
                $this->assertSame($quota - $sent, $status()->json('quotaRemaining'));
                $this->assertFalse($status()->json('quotaUsed'));
                $send();
                // همان روز بسته است؛ فردا سهمیه‌ی بعدی باز می‌شود
                $this->assertTrue($status()->json('quotaUsed'));
                SmsCampaign::query()->update(['created_at' => now()->subDay()]);
            }

            $this->assertSame(0, $status()->json('quotaRemaining'));
            $this->assertStringContainsString('سهمیه', (string) $status()->json('blockReason'));
        }
    }

    /* ── کمکی ───────────────────────────────────────────────────────────── */

    private function commercial(): void
    {
        $this->complex->forceFill(['type' => ComplexType::Commercial])->save();
    }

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
        return ['title' => 'اجاره‌ی پشت‌بام', 'amount' => 500000, 'type' => 'rent', 'date' => now()->toDateString()];
    }
}
