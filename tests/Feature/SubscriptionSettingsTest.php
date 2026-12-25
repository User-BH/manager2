<?php

namespace Tests\Feature;

use App\Enums\ComplexType;
use App\Enums\ResidentRelation;
use App\Enums\UserRole;
use App\Models\Complex;
use App\Models\ComplexMembership;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\Unit;
use App\Models\User;
use App\Notifications\SubscriptionRenewalReminder;
use App\Services\Account\MembershipLedger;
use App\Services\Subscription\PlanGate;
use App\Services\Subscription\SubscriptionRenewal;
use App\Services\Subscription\UnitAdjustment;
use App\Services\Subscription\UnitPricing;
use App\Services\Units\TenureService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * «تنظیماتِ اشتراک» ِ مدیر (مرحلهٔ ۱۶ · فاز ۳؛ سندِ مدیر، بندِ ۲؛ تصمیمِ ت-۲).
 *
 * پلنِ فعلی و مانده، تمدید با تعرفه‌ی واحدمحور، ویرایشِ تعدادِ واحد (افزایش فقط برای روزهای مانده و فقط واحدهای افزوده؛
 * کاهش بی بازپرداخت و فوری)، خریدِ پلنِ جدید (پلنِ فعلی در فهرست نیست) و یادآورِ تمدید (یکتا برای هر اشتراک و روز).
 * پلن‌ها همان شش پلنِ مهاجرتِ ۱۶/۲‌اند: مسکونی پایه/حرفه‌ای/پیشرفته = ۵۰/۸۰/۱۰۰ هزار تومان برای هر واحد در ماه.
 */
class SubscriptionSettingsTest extends TestCase
{
    use RefreshDatabase;

    private const AUTHORITY = 'A00000000000000000000000000000016316';

    private Complex $complex;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'subscription.gateway' => 'zarinpal',
            'subscription.config.merchant_id' => 'test-merchant-id',
            'subscription.config.sandbox' => false,
        ]);
        $this->travelTo(now()->setDate(2026, 12, 1)->setTime(10, 0));

        $this->complex = Complex::factory()->create(['type' => ComplexType::Residential]);
        $this->complex->forceFill(['units_purchased' => 10])->save();
        $this->manager = User::factory()->create(['complex_id' => $this->complex->id, 'role' => UserRole::ComplexAdmin, 'is_active' => true, 'phone' => '09125556301']);
    }

    private function plan(string $slug): Plan
    {
        return Plan::query()->where('slug', $slug)->firstOrFail();
    }

    /** دوره‌ی پرداخت‌شده با شرایطِ خودش — همان که خریدِ واقعی می‌نویسد */
    private function period(string $slug, int $units, int $months, string $starts, string $ends, ?int $discount = null): Subscription
    {
        return Subscription::query()->forceCreate([
            'complex_id' => $this->complex->id, 'user_id' => $this->manager->id, 'plan' => 'pro', 'plan_id' => $this->plan($slug)->id,
            'status' => 'active', 'method' => 'manual', 'amount' => 0, 'months' => $months, 'units' => $units,
            'discount_percent' => $discount ?? 0, 'starts_at' => now()->modify($starts), 'ends_at' => now()->modify($ends),
        ]);
    }

    private function fakeZarinpal(): void
    {
        Http::fake([
            'https://payment.zarinpal.com/pg/v4/payment/request.json' => Http::response(['data' => ['code' => 100, 'authority' => self::AUTHORITY], 'errors' => []]),
            'https://payment.zarinpal.com/pg/v4/payment/verify.json' => Http::response(['data' => ['code' => 100, 'ref_id' => 77700011]]),
        ]);
    }

    /* ── بخشِ «الف» و «ب»: پلنِ فعلی، مانده و تمدید ──────────────────────── */

    public function test_the_settings_show_the_current_plan_remaining_days_and_renewal_cards_for_the_edited_units(): void
    {
        $this->period('basic', 10, 1, '-10 days', '+20 days');

        $data = $this->actingAs($this->manager)->getJson('/api/v1/subscription/manage')->assertOk()->json();

        $this->assertSame(['basic', 'پایه', true, 20, 10], [
            $data['current']['tier'], $data['current']['tierLabel'], $data['current']['active'], $data['current']['daysLeft'], $data['current']['paidUnits'],
        ]);
        $this->assertTrue($data['canManage']);
        $this->assertSame(['basic', 10], [$data['renewal']['slug'], $data['renewal']['units']]);
        // ۱۰ واحد × ۵۰٬۰۰۰ × ۱۲ ماه = ۶٬۰۰۰٬۰۰۰ ← ۵۰٪ = ۳٬۰۰۰٬۰۰۰
        $twelve = collect($data['renewal']['quotes'])->firstWhere('months', 12);
        $this->assertSame([6_000_000, 50, 3_000_000], [$twelve['listAmount'], $twelve['discountPercent'], $twelve['amount']]);

        // «خریدِ پلنِ جدید»: دو کارتِ دیگر، نه پلنِ فعلی (سند: پایه ← حرفه‌ای و پیشرفته)
        $this->assertSame(['professional', 'advanced'], array_column($data['upgrade']['plans'], 'tier'));
    }

    public function test_renewal_is_priced_per_unit_with_the_edited_count_and_added_to_the_paid_end(): void
    {
        $this->fakeZarinpal();
        $current = $this->period('basic', 10, 1, '-10 days', '+20 days');
        $this->complex->forceFill(['units_purchased' => 20])->save();

        // مبلغِ کلاینت نادیده؛ ۲۰ واحد × ۵۰٬۰۰۰ × ۳ ماه = ۳٬۰۰۰٬۰۰۰ ← ۲۰٪ = ۲٬۴۰۰٬۰۰۰
        $this->actingAs($this->manager)->post('/subscription/checkout', ['plan' => 'basic', 'months' => 3, 'amount' => 1])
            ->assertRedirect('https://payment.zarinpal.com/pg/StartPay/'.self::AUTHORITY);
        $pending = Subscription::query()->where('status', 'pending')->firstOrFail();
        $this->assertSame([2_400_000, 3, 20, 3_000_000, 20, 'renewal'], [
            (int) $pending->amount, $pending->months, $pending->units, (int) $pending->list_amount, $pending->discount_percent, $pending->purchase_kind,
        ]);

        $this->get("/subscription/callback/{$pending->id}?Authority=".self::AUTHORITY.'&Status=OK')->assertRedirectContains('checkout=success');
        Http::assertSent(fn ($r) => str_contains($r->url(), 'verify') && $r['amount'] === 24_000_000);
        $this->assertEquals($current->ends_at, $pending->fresh()->starts_at, 'تمدید باید از پایان دوره‌ی جاری شروع شود.');
    }

    public function test_a_new_plan_replaces_the_current_one_and_the_document_cards_exclude_it(): void
    {
        $this->fakeZarinpal();
        $current = $this->period('basic', 10, 1, '-10 days', '+20 days');

        // بی تأییدِ صریح هیچ ردیفی ساخته نمی‌شود
        $this->actingAs($this->manager)->post('/subscription/checkout', ['plan' => 'plus', 'months' => 1])->assertRedirectContains('checkout=error');
        $this->assertSame(0, Subscription::query()->where('status', 'pending')->count());

        $this->actingAs($this->manager)->post('/subscription/checkout', ['plan' => 'plus', 'months' => 1, 'confirm_change' => 1])->assertRedirect();
        $pending = Subscription::query()->where('status', 'pending')->firstOrFail();
        // ۱۰ واحد × ۸۰٬۰۰۰ × ۱ ماه
        $this->assertSame([800_000, 'change'], [(int) $pending->amount, $pending->purchase_kind]);

        $this->get("/subscription/callback/{$pending->id}?Authority=".self::AUTHORITY.'&Status=OK')->assertRedirectContains('checkout=success');
        $this->assertSame('replaced', $current->fresh()->status);
        $data = $this->actingAs($this->manager)->getJson('/api/v1/subscription/manage')->json();
        $this->assertSame('professional', $data['current']['tier']);
        $this->assertSame(['basic', 'advanced'], array_column($data['upgrade']['plans'], 'tier'));
    }

    /* ── بخشِ «پ»: ویرایشِ تعدادِ واحد ───────────────────────────────────── */

    public function test_an_increase_charges_the_added_units_at_the_full_purchase_price_whatever_days_are_left(): void
    {
        // مثالِ سند: ۱۰ ← ۲۰ فقط ۱۰ واحد، با مبلغِ هنگامِ خرید: ۱۰ × ۵۰٬۰۰۰ × ۱ ماه — حتی وقتی ۵ روز مانده
        $this->period('basic', 10, 1, '-25 days', '+5 days');
        $quote = $this->actingAs($this->manager)->getJson('/api/v1/subscription/units/quote?units=20')->assertOk()->json();
        $this->assertSame(['increase', 10, 20, 500_000, 500_000, 0, true], [
            $quote['direction'], $quote['current'], $quote['target'], $quote['amount'], $quote['listAmount'], $quote['discountPercent'], $quote['needsPayment'],
        ]);
        $this->assertSame([10, 10, 1, 50_000], array_map(fn (string $k) => $quote['periods'][0][$k], ['paidUnits', 'addedUnits', 'months', 'unitAmount']));
    }

    /** مثالِ خودِ سند «جزئیات ۱»: پایه‌ی تجاری، یک سال با ۵۰٪ ← هر واحد ۶۰۰٬۰۰۰ تومان، روزِ اول یا روزِ آخر */
    public function test_a_commercial_yearly_basic_plan_charges_600000_per_added_unit_on_any_day(): void
    {
        $this->complex->update(['type' => 'commercial']);
        $slug = app(UnitPricing::class)->plans($this->complex->fresh()->type)->first()->slug;
        $period = $this->period($slug, 10, 12, '-1 day', '+364 days', 50);

        foreach ([0, 180, 180] as $days) {
            $this->travel($days)->days();
            $this->assertSame(600_000, app(UnitAdjustment::class)->quote($this->complex->fresh(), 11)['amount']);
        }

        // مدیر بعداً قیمت را بالا می‌برد: این دوره با قیمتِ خریدِ خودش می‌ماند
        $period->forceFill(['unit_price' => 100_000])->save();
        $this->plan($slug)->update(['unit_price' => 999_000]);
        $this->assertSame(1_800_000, app(UnitAdjustment::class)->quote($this->complex->fresh(), 13)['amount']);
    }

    public function test_each_paid_period_is_charged_with_its_own_units_months_and_discount(): void
    {
        // دوره‌ی جاریِ سه‌ماهه (۲۰٪) با ۴۵ روزِ مانده + تمدیدِ صف‌شده‌ی یک‌ماهه (۰٪) که از قبل برای ۱۵ واحد خریده شده
        $this->period('basic', 10, 3, '-45 days', '+45 days', 20);
        $this->period('basic', 15, 1, '+45 days', '+75 days', 0);

        $quote = app(UnitAdjustment::class)->quote($this->complex->fresh(), 20);

        // ۱۰ × ۵۰٬۰۰۰ × ۳ ماه × ۸۰٪ = ۱٬۲۰۰٬۰۰۰ — و ۵ × ۵۰٬۰۰۰ × ۱ ماه = ۲۵۰٬۰۰۰
        $this->assertSame([1_200_000, 250_000], array_column($quote['periods'], 'amount'));
        $this->assertSame(1_450_000, $quote['amount']);
    }

    public function test_a_paid_increase_goes_through_the_gateway_once_and_updates_the_capacity_immediately(): void
    {
        $this->fakeZarinpal();
        $current = $this->period('basic', 10, 1, '-1 day', '+30 days');

        $this->actingAs($this->manager)->post('/subscription/checkout', ['purpose' => 'units', 'units' => 20, 'amount' => 1])
            ->assertRedirect('https://payment.zarinpal.com/pg/StartPay/'.self::AUTHORITY);
        $pending = Subscription::query()->where('purchase_kind', 'units')->firstOrFail();
        $this->assertSame([500_000, 'pending', 20, 0], [(int) $pending->amount, $pending->status, $pending->units, $pending->months]);
        $this->assertSame(10, app(PlanGate::class)->purchasedUnits($this->complex->fresh()), 'قبل از پرداخت ظرفیت عوض شد.');

        $this->get("/subscription/callback/{$pending->id}?Authority=".self::AUTHORITY.'&Status=OK')->assertRedirectContains('kind=units');
        Http::assertSent(fn ($r) => str_contains($r->url(), 'verify') && $r['amount'] === 5_000_000);

        $this->assertSame('applied', $pending->fresh()->status);
        $this->assertSame([20, 20], [$this->complex->fresh()->units_purchased, $current->fresh()->units]);
        $this->assertEquals($current->ends_at, $current->fresh()->ends_at, 'مدت اشتراک نباید عوض شود.');
        $this->assertSame(20, app(PlanGate::class)->purchasedUnits($this->complex->fresh()));

        // بازگشتِ تکراری و تکمیلِ دوباره هیچ چیزی را دوباره اعمال نمی‌کند
        $this->get("/subscription/callback/{$pending->id}?Authority=".self::AUTHORITY.'&Status=OK')->assertRedirectContains('checkout=success');
        $this->assertSame('applied', app(SubscriptionRenewal::class)->complete($pending->fresh(), '77700011')->status);
        $this->assertSame(1, Subscription::query()->where('status', 'active')->count(), 'افزایش واحد نباید دوره بسازد.');
    }

    public function test_a_paid_increase_never_covers_a_period_bought_after_it_started(): void
    {
        $this->period('basic', 10, 1, '-1 day', '+30 days');
        $pending = app(UnitAdjustment::class)->begin($this->complex->fresh(), $this->manager, 20);

        // هم‌زمان: تمدیدی با ۱۰ واحد پس از شروعِ پرداختِ افزایش خریده شد
        $queued = $this->period('basic', 10, 1, '+30 days', '+60 days');
        app(SubscriptionRenewal::class)->complete($pending, '77700099');

        $this->assertSame(10, $queued->fresh()->units, 'تمدید بعدی از این پرداخت واحد رایگان گرفت.');
        $this->travel(31)->days();
        $this->assertSame(10, app(PlanGate::class)->purchasedUnits($this->complex->fresh()), 'ظرفیت از پرداخت‌شده‌ی دوره بیشتر شد.');
    }

    public function test_a_paid_increase_never_moves_to_a_plan_bought_before_it_was_confirmed(): void
    {
        $this->fakeZarinpal();
        $old = $this->period('basic', 10, 1, '-27 days', '+3 days');

        // تبِ اول: ۹۰ واحدِ افزوده × ۵۰٬۰۰۰ = ۴٬۵۰۰٬۰۰۰، هنوز پرداخت‌نشده
        $this->actingAs($this->manager)->post('/subscription/checkout', ['purpose' => 'units', 'units' => 100])->assertRedirect();
        $units = Subscription::query()->where('purchase_kind', 'units')->firstOrFail();
        $this->assertSame([4_500_000, [$old->id]], [(int) $units->amount, $units->covered_periods]);

        // تبِ دوم: پلنِ پیشرفته‌ی ۱۲ماهه با ۱۰ واحد خریده و تأیید شد
        $renewal = app(SubscriptionRenewal::class);
        $change = $renewal->complete($renewal->begin($this->complex->fresh(), $this->manager, 'business', 12, true), '77700050');
        $this->assertSame(['active', 'replaced'], [$change->status, $old->fresh()->status]);

        // حالا پرداختِ تبِ اول تأیید می‌شود: هیچ واحدی به پلنِ تازه نمی‌رود
        $callback = "/subscription/callback/{$units->id}?Authority=".self::AUTHORITY.'&Status=OK';
        $this->get($callback)->assertRedirect('/account?checkout=review&kind=units');
        $this->assertSame([10, 10], [$change->fresh()->units, $this->complex->fresh()->units_purchased], 'واحد پلن گران‌تر با قیمت پلن قبلی گرفته شد.');
        $this->assertSame(10, app(PlanGate::class)->purchasedUnits($this->complex->fresh()));

        // پولِ گرفته‌شده گم نمی‌شود: رهگیری و علت می‌ماند، بازگشتِ دوباره همان را می‌گوید و اپراتور می‌بیندش
        $units->refresh();
        $this->assertSame(['paid', '77700011'], [$units->status, $units->tracking_code]);
        $this->assertNotNull($units->paid_at);
        $this->assertDatabaseHas('audit_logs', ['action' => 'subscription.units_unapplied', 'subject_id' => $units->id]);
        $this->get($callback)->assertRedirect('/account?checkout=review&kind=units');
        $this->artisan('payments:stale')->expectsOutputToContain('بازپرداخت')->assertFailed();
    }

    public function test_a_paid_increase_still_applies_to_the_current_and_queued_periods_it_charged_for(): void
    {
        $current = $this->period('basic', 10, 1, '-1 day', '+30 days');
        $queued = $this->period('basic', 10, 1, '+30 days', '+60 days');
        $pending = app(UnitAdjustment::class)->begin($this->complex->fresh(), $this->manager, 20);

        $this->assertSame('applied', app(SubscriptionRenewal::class)->complete($pending, '77700051')->status);
        $this->assertSame([20, 20], [$current->fresh()->units, $queued->fresh()->units]);
    }

    public function test_a_decrease_is_free_immediate_and_a_later_increase_within_the_paid_units_is_free_too(): void
    {
        $current = $this->period('basic', 10, 1, '-1 day', '+30 days');

        $quote = $this->actingAs($this->manager)->getJson('/api/v1/subscription/units/quote?units=5')->json();
        $this->assertSame(['decrease', 0, false], [$quote['direction'], $quote['amount'], $quote['needsPayment']]);

        $this->actingAs($this->manager)->postJson('/api/v1/subscription/units', ['units' => 5])->assertOk()->assertJsonPath('units', 5);
        $this->assertSame([5, 10], [$this->complex->fresh()->units_purchased, $current->fresh()->units], 'کاهش بازپرداخت یا تغییر دوره ندارد.');
        $this->assertSame(5, app(PlanGate::class)->purchasedUnits($this->complex->fresh()));
        $this->assertSame(0, Subscription::query()->where('purchase_kind', 'units')->count());

        // ۵ ← ۸: هنوز در همان ۱۰ واحدِ پرداخت‌شده — بی پرداخت؛ ۵ ← ۱۲: فقط ۲ واحد
        $this->assertSame(0, app(UnitAdjustment::class)->quote($this->complex->fresh(), 8)['amount']);
        $this->assertSame(100_000, app(UnitAdjustment::class)->quote($this->complex->fresh(), 12)['amount']);
        $this->actingAs($this->manager)->postJson('/api/v1/subscription/units', ['units' => 12])->assertStatus(422);
        $this->assertSame(5, $this->complex->fresh()->units_purchased, 'افزایش پولی بدون درگاه ثبت شد.');

        // تمدیدِ بعدی با تعدادِ ویرایش‌شده (۵ واحد × ۵۰٬۰۰۰ × ۱ ماه)
        $this->assertSame(250_000, app(SubscriptionRenewal::class)->resolvePlan('basic', 1, $this->complex->fresh())['amount']);
    }

    public function test_only_the_primary_manager_edits_and_bad_numbers_are_refused(): void
    {
        $this->period('basic', 10, 1, '-1 day', '+30 days');
        $sub = User::factory()->create(['complex_id' => null, 'role' => UserRole::Owner, 'is_active' => true, 'phone' => '09125556302']);
        app(MembershipLedger::class)->start($sub, $this->complex, UserRole::Owner, ComplexMembership::SOURCE_INVITATION);
        app(TenureService::class)->open(Unit::factory()->create(['complex_id' => $this->complex->id, 'unit_number' => '99']), $sub->fresh(), ResidentRelation::Owner);

        $this->actingAs($sub->fresh())->getJson('/api/v1/subscription/units/quote?units=20')->assertForbidden();
        $this->actingAs($sub->fresh())->postJson('/api/v1/subscription/units', ['units' => 5])->assertForbidden();
        $this->assertNotTrue($this->actingAs($sub->fresh())->getJson('/api/v1/subscription/manage')->json('canManage'));

        $this->actingAs($this->manager)->getJson('/api/v1/subscription/units/quote?units=0')->assertStatus(422);
        $this->actingAs($this->manager)->getJson('/api/v1/subscription/units/quote?units=2001')->assertStatus(422);
        $this->actingAs($this->manager)->getJson('/api/v1/subscription/units/quote?units=10')->assertStatus(422)
            ->assertJsonPath('code', 'subscription.units_unchanged');
        $this->assertSame(10, $this->complex->fresh()->units_purchased);
    }

    /* ── یادآورِ تمدید ─────────────────────────────────────────────────── */

    public function test_renewal_reminders_start_at_five_days_repeat_daily_once_and_stop_after_renewal(): void
    {
        Notification::fake();
        $this->period('basic', 10, 1, '-25 days', '+6 days');

        $this->artisan('subscriptions:remind-renewal')->assertSuccessful();
        Notification::assertNothingSent();

        $this->travel(1)->days();
        $this->artisan('subscriptions:remind-renewal')->assertSuccessful();
        $this->artisan('subscriptions:remind-renewal')->assertSuccessful(); // اجرای دوباره در همان روز
        Notification::assertSentToTimes($this->manager, SubscriptionRenewalReminder::class, 1);

        $this->travel(1)->days();
        $this->artisan('subscriptions:remind-renewal')->assertSuccessful();
        Notification::assertSentToTimes($this->manager, SubscriptionRenewalReminder::class, 2);
        $this->assertSame([5, 4], DB::table('subscription_reminders')->orderBy('id')->pluck('days_left')->all());

        // تمدید (دوره‌ی صف‌شده با پایانِ دورتر) ← دیگر یادآوری نیست
        $this->period('basic', 10, 1, '+4 days', '+34 days');
        $this->travel(1)->days();
        $this->artisan('subscriptions:remind-renewal')->assertSuccessful();
        Notification::assertSentToTimes($this->manager, SubscriptionRenewalReminder::class, 2);
    }
}
