<?php

namespace Tests\Feature;

use App\Enums\ComplexType;
use App\Enums\PlanTier;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\CheckoutIntent;
use App\Models\Complex;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Auth\PasswordConfirmation;
use App\Services\Subscription\UnitPricing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * سوپر ادمین (۱۶/۱۲؛ سندِ «ادمین»): «تنظیمات حساب» — قیمتِ هر واحد و تخفیفِ هر مدت — و «خریدها» با جمعِ ماهانه و سالانه.
 *
 * اعدادِ آغازین عینِ سند نوشته شده‌اند، نه از خودِ کد.
 */
class PricingAndPurchasesTest extends TestCase
{
    use RefreshDatabase;

    /** مستأجرِ بی‌واحدِ این آزمون فرمش را نوشته (۱۶/۵)؛ قفلِ واحد موضوعِ این فایل نیست */
    protected bool $membersDeclareUnits = true;

    private const PRICES = [
        'residential' => ['basic' => 50_000, 'professional' => 80_000, 'advanced' => 100_000],
        'commercial' => ['basic' => 100_000, 'professional' => 160_000, 'advanced' => 200_000],
    ];

    private const DISCOUNTS = [1 => 0, 2 => 10, 3 => 20, 6 => 30, 9 => 40, 12 => 50];

    private User $super;

    private User $buyer;

    private Complex $complex;

    protected function setUp(): void
    {
        parent::setUp();
        $this->super = User::factory()->create(['complex_id' => null, 'role' => UserRole::SuperAdmin, 'is_active' => true]);
        $this->complex = Complex::factory()->create(['type' => ComplexType::Residential, 'name' => 'مجتمع نسترن']);
        $this->buyer = User::factory()->create(['complex_id' => $this->complex->id, 'role' => UserRole::ComplexAdmin, 'is_active' => true, 'name' => 'سارا کاظمی', 'phone' => '09125550001']);
    }

    /* ── «تنظیمات حساب» ────────────────────────────────────────────────── */

    public function test_the_form_starts_with_the_documents_numbers(): void
    {
        $data = $this->actingAs($this->super)->getJson('/api/v1/system/pricing')->assertOk()->json();

        $this->assertSame(self::PRICES, $this->prices($data));
        $this->assertSame(self::DISCOUNTS, array_column($data['discounts'], 'percent', 'months'));
        $this->assertSame(['پایه', 'حرفه‌ای', 'پیشرفته'], array_column($data['types'][0]['plans'], 'label'));
    }

    /** سند: «تغییر قیمت فقط روی خریدهای جدید اثر بگذارد. سوابق پرداخت قبلی نباید بازنویسی شوند.» */
    public function test_a_change_reaches_every_new_quote_and_no_recorded_purchase(): void
    {
        $paid = $this->subscription(['amount' => 400_000, 'list_amount' => 500_000, 'discount_percent' => 20, 'months' => 3]);
        $waiting = $this->intent(['amount' => 90_000]);
        $before = [$paid->fresh()->getAttributes(), $waiting->fresh()->getAttributes()];

        $prices = self::PRICES;
        $prices['commercial']['advanced'] = 250_000;
        $this->save($prices, [3 => 25] + self::DISCOUNTS)->assertOk()->assertJsonPath('types.1.plans.2.unitPrice', 250_000);

        $guest = User::factory()->create(['complex_id' => null, 'role' => UserRole::Owner, 'is_active' => true]);
        $offer = collect($this->actingAs($guest)->getJson('/api/v1/subscription/quotes?complex_type=commercial&units=10')->assertOk()->json('plans'))->firstWhere('tier', 'advanced');
        $quarter = collect($offer['quotes'])->firstWhere('months', 3);
        $this->assertSame([250_000, 7_500_000, 25, 5_625_000], [$offer['unitPrice'], $quarter['listAmount'], $quarter['discountPercent'], $quarter['amount']]);

        $this->assertSame($before, [$paid->fresh()->getAttributes(), $waiting->fresh()->getAttributes()], 'سابقه‌ی خرید بازنویسی شد.');

        $log = AuditLog::query()->where('action', 'pricing.updated')->sole();
        $this->assertSame([200_000, 250_000], [$log->properties['before']['prices']['commercial']['advanced'], $log->properties['after']['prices']['commercial']['advanced']]);
        $this->assertSame([20, 25], [$log->properties['before']['discounts'][3], $log->properties['after']['discounts'][3]]);
    }

    public function test_saving_without_a_change_writes_no_audit_row(): void
    {
        $this->save(self::PRICES, self::DISCOUNTS)->assertOk()->assertJsonPath('message', 'چیزی عوض نشده بود.');
        $this->assertSame(0, AuditLog::query()->where('action', 'pricing.updated')->count());
    }

    public function test_a_wrong_or_incomplete_form_saves_nothing(): void
    {
        $cases = [
            'قیمتِ منفی' => [['residential' => ['basic' => -1]], []],
            'قیمتِ صفر' => [['residential' => ['basic' => 0]], []],
            'قیمتِ اعشاری' => [['residential' => ['basic' => 1500.5]], []],
            'قیمتِ متنی' => [['commercial' => ['advanced' => 'زیاد']], []],
            'تخفیفِ صد' => [[], [12 => 100]],
            'تخفیفِ منفی' => [[], [1 => -5]],
            'سطحِ ناشناخته' => [['residential' => ['gold' => 5000]], []],
            'مدتِ ناشناخته' => [[], [18 => 10]],
        ];
        foreach ($cases as $label => [$prices, $discounts]) {
            $status = $this->save(array_replace_recursive(self::PRICES, $prices), array_replace(self::DISCOUNTS, $discounts))->status();
            $this->assertSame(422, $status, $label);
        }

        // فرمِ ناقص: یک سطح یا یک مدت نیامده
        $missing = self::PRICES;
        unset($missing['commercial']['basic']);
        $this->save($missing, self::DISCOUNTS)->assertJsonValidationErrors('prices.commercial.basic');
        $this->save(self::PRICES, array_diff_key(self::DISCOUNTS, [9 => 0]))->assertJsonValidationErrors('discounts.9');

        $this->assertSame(self::PRICES, $this->prices($this->actingAs($this->super)->getJson('/api/v1/system/pricing')->json()));
        $this->assertSame(self::DISCOUNTS, app(UnitPricing::class)->discounts());
    }

    public function test_only_a_reconfirmed_super_admin_changes_prices(): void
    {
        $body = ['version' => 'x', 'prices' => self::PRICES, 'discounts' => self::DISCOUNTS];

        $this->getJson('/api/v1/system/pricing')->assertUnauthorized();
        $this->putJson('/api/v1/system/pricing', $body)->assertUnauthorized();
        foreach ([$this->buyer, User::factory()->create(['complex_id' => $this->complex->id, 'role' => UserRole::Tenant, 'is_active' => true])] as $user) {
            $this->actingAs($user)->getJson('/api/v1/system/pricing')->assertForbidden();
            $this->actingAs($user)->withSession([PasswordConfirmation::KEY => now()->timestamp])->putJson('/api/v1/system/pricing', $body)->assertForbidden();
        }
        $this->flushSession();
        $this->actingAs($this->super)->putJson('/api/v1/system/pricing', $body)->assertStatus(403)->assertJsonPath('code', 'auth.reauth_required');
    }

    /** دو ادمینِ هم‌زمان: دومی فرمِ کهنه دارد و ذخیره‌اش کارِ اولی را بی‌خبر پاک نمی‌کند */
    public function test_a_stale_form_is_refused_instead_of_overwriting(): void
    {
        $version = $this->actingAs($this->super)->getJson('/api/v1/system/pricing')->json('version');
        $this->save(array_replace_recursive(self::PRICES, ['residential' => ['basic' => 55_000]]), self::DISCOUNTS)->assertOk();

        $this->save(array_replace_recursive(self::PRICES, ['residential' => ['advanced' => 110_000]]), self::DISCOUNTS, $version)
            ->assertStatus(409)->assertJsonPath('code', 'pricing.stale');
        $this->assertSame([55_000, 100_000], Plan::query()->where('complex_type', 'residential')->whereIn('tier', ['basic', 'advanced'])->orderBy('unit_price')->pluck('unit_price')->all());
    }

    public function test_an_inactive_plan_keeps_an_editable_price_but_is_not_sold(): void
    {
        $plan = Plan::query()->where('complex_type', 'commercial')->where('tier', PlanTier::Basic)->sole();
        $this->confirmed()->patchJson("/api/v1/system/plans/{$plan->id}/toggle")->assertOk();

        $this->save(array_replace_recursive(self::PRICES, ['commercial' => ['basic' => 120_000]]), self::DISCOUNTS)->assertOk();

        $this->assertSame(120_000, $plan->fresh()->unit_price);
        $this->assertSame(['professional', 'advanced'], app(UnitPricing::class)->plans(ComplexType::Commercial)->map(fn (Plan $p) => $p->tier->value)->all());
    }

    /* ── «خریدها» ──────────────────────────────────────────────────────── */

    public function test_every_kind_of_purchase_is_listed_with_all_the_documents_fields(): void
    {
        $at = Carbon::parse('2026-12-10 09:35:00', 'Asia/Tehran')->utc();
        $this->subscription(['purchase_kind' => 'change', 'units' => 40, 'months' => 6, 'list_amount' => 19_200_000, 'discount_percent' => 30, 'amount' => 13_440_000, 'tracking_code' => 'TRK-77', 'paid_at' => $at], PlanTier::Professional);

        $row = $this->report('1405-09')->assertOk()->assertJsonPath('periodLabel', 'آذر ۱۴۰۵')->json('data.0');

        $this->assertSame(
            ['سارا کاظمی', '09125550001', 'مجتمع نسترن', 'مسکونی', 'تغییر پلن', 'حرفه‌ای', 40, 6, '۱۹,۲۰۰,۰۰۰', 30, '۵,۷۶۰,۰۰۰', '۱۳,۴۴۰,۰۰۰', '۱۴۰۵/۰۹/۱۹', '۰۹:۳۵', 'TRK-77', 'موفق'],
            [$row['buyerName'], $row['buyerPhone'], $row['complexName'], $row['complexTypeLabel'], $row['kindLabel'], $row['planLabel'], $row['units'], $row['months'],
                str_replace('٬', ',', $row['listAmountLabel']), $row['discountPercent'], str_replace('٬', ',', $row['discountLabel']), str_replace('٬', ',', $row['amountLabel']), $row['date'], $row['time'], $row['transactionId'], $row['stateLabel']],
        );
    }

    /** سند: «مجموع خریدهای ماه آذر به همراه جزئیات… و با انتخاب ماه دی، مجموع خریدهای دی» — مرزِ ماه به وقتِ تهران */
    public function test_each_month_sums_only_its_own_successful_purchases_and_the_year_sums_all(): void
    {
        $tehran = fn (string $time) => Carbon::parse($time, 'Asia/Tehran')->utc();
        // اولِ دیِ ۱۴۰۵ = ۲۲ دسامبر ۲۰۲۶
        $this->subscription(['amount' => 1_000_000, 'paid_at' => $tehran('2026-12-21 23:59:30')]);
        $this->subscription(['amount' => 200_000, 'paid_at' => $tehran('2026-12-22 00:00:00'), 'purchase_kind' => 'units']);
        $this->subscription(['amount' => 30_000, 'paid_at' => $tehran('2026-12-23 12:00:00'), 'purchase_kind' => 'renewal']);
        $this->subscription(['amount' => 9_999, 'status' => 'failed', 'paid_at' => null, 'created_at' => $tehran('2026-12-23 12:00:00')]);
        // سالِ دیگر
        $this->subscription(['amount' => 7_000_000, 'paid_at' => $tehran('2026-03-20 23:00:00')]);

        $azar = $this->report('1405-09')->json();
        $this->assertSame([1, 1_000_000], [$azar['summary']['count'], $azar['summary']['total']]);
        $dey = $this->report('1405-10')->json();
        $this->assertSame([2, 230_000, 3], [$dey['summary']['count'], $dey['summary']['total'], $dey['meta']['total']], 'خریدِ ناموفق دیده می‌شود ولی جمع نمی‌شود.');
        $year = $this->report('1405')->assertJsonPath('periodLabel', 'سال ۱۴۰۵')->json();
        $this->assertSame([3, 1_230_000], [$year['summary']['count'], $year['summary']['total']]);

        $overview = $this->actingAs($this->super)->getJson('/api/v1/system/purchases/overview?period=1405')->assertOk()->json();
        $totals = array_column($overview['months'], 'total', 'period');
        $this->assertCount(12, $totals);
        $this->assertSame([1_000_000, 230_000, 0], [$totals['1405-09'], $totals['1405-10'], $totals['1405-01']]);
        $this->assertSame(3, $overview['count']);
        $this->assertContains(1404, $overview['years']);
        $this->assertSame(7_000_000, array_sum(array_column($this->actingAs($this->super)->getJson('/api/v1/system/purchases/overview?period=1404')->json('months'), 'total')));
    }

    /** خریدِ اولیه دو ردیف دارد (قصد و اشتراک) و یک بار شمرده می‌شود؛ هدیه، آزمایشی و بازپرداخت‌شده در جمع نیستند */
    public function test_nothing_is_counted_twice_and_gifts_demos_and_refunds_are_not_income(): void
    {
        $first = $this->subscription(['amount' => 500_000, 'purchase_kind' => null]);
        $this->intent(['amount' => 500_000], CheckoutIntent::COMPLETED, ['subscription_id' => $first->id, 'complex_id' => $this->complex->id, 'paid_at' => now()]);
        $this->subscription(['amount' => 0, 'method' => 'manual']);
        $demo = Complex::factory()->create(['is_demo' => true]);
        $this->subscription(['amount' => 800_000, 'complex_id' => $demo->id]);
        $this->intent(['amount' => 60_000, 'complex_name' => 'ناتمام'], CheckoutIntent::REFUNDED, ['paid_at' => now()]);
        $this->intent(['amount' => 70_000, 'complex_name' => 'ساخته‌نشده'], CheckoutIntent::PAID, ['paid_at' => now()]);

        $data = $this->report()->json();
        $this->assertSame([2, 570_000], [$data['summary']['count'], $data['summary']['total']]);
        $this->assertEqualsCanonicalizing([['خرید اولیه', 'paid'], ['خرید اولیه', 'refunded'], ['خرید اولیه', 'paid']], array_map(fn (array $r) => [$r['kindLabel'], $r['state']], $data['data']));

        $attention = $this->actingAs($this->super)->getJson('/api/v1/system/purchases/overview')->json('attention');
        $this->assertCount(1, $attention);
        $this->assertTrue($attention[0]['refundable']);
    }

    public function test_the_list_filters_searches_and_pages_without_losing_the_totals(): void
    {
        for ($i = 0; $i < 22; $i++) {
            $this->subscription(['amount' => 1_000, 'purchase_kind' => 'renewal']);
        }
        $other = Complex::factory()->create(['type' => ComplexType::Commercial, 'name' => 'برج نگین']);
        $this->subscription(['amount' => 5_000, 'purchase_kind' => 'units', 'complex_id' => $other->id, 'tracking_code' => 'TX998877']);

        $first = $this->report()->json();
        $this->assertSame([20, 23, 2], [count($first['data']), $first['meta']['total'], $first['meta']['lastPage']]);
        $this->assertSame(27_000, $first['summary']['total'], 'جمع باید مالِ کلِ ماه باشد، نه صفحه.');
        $this->assertCount(3, $this->report('', ['page' => 2])->json('data'));

        $units = $this->report('', ['kind' => 'units'])->json();
        $this->assertSame([1, 5_000, null], [$units['meta']['total'], $units['summary']['total'], $units['data'][0]['months']]);
        foreach (['نگین', '۹۹۸۸۷۷', '998877'] as $term) {
            $this->assertSame(1, $this->report('', ['search' => $term])->json('meta.total'), $term);
        }
        $this->assertSame(23, $this->report('', ['search' => '۰۹۱۲۵۵۵۰۰۰۱'])->json('meta.total'));
        // ویژه‌های LIKE جست‌وجو را باز نمی‌کنند
        $this->assertSame(0, $this->report('', ['search' => "x' OR '1'='1"])->json('meta.total'));
        $this->assertSame(0, $this->report('', ['state' => 'failed'])->json('meta.total'));
    }

    public function test_bad_ranges_are_refused_and_nobody_else_sees_the_ledger(): void
    {
        foreach (['1405-13', '1405-00', '2026-12', 'abc', '1405-9', '1405-10-01'] as $period) {
            $this->report($period)->assertJsonValidationErrors('period');
        }
        $this->report('', ['kind' => 'gift'])->assertJsonValidationErrors('kind');

        foreach (['/api/v1/system/purchases', '/api/v1/system/purchases/overview'] as $path) {
            $this->flushSession();
            $this->app['auth']->forgetGuards();
            $this->getJson($path)->assertUnauthorized();
            $this->actingAs($this->buyer)->getJson($path)->assertForbidden();
        }
    }

    /** سند: «تاریخچه خرید و پرداخت نباید از طریق رابط کاربری قابل پاک کردن باشد.» */
    public function test_no_route_deletes_or_edits_a_purchase(): void
    {
        $writes = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($r) => preg_match('#system/(purchases|checkouts|subscriptions)#', $r->uri()) === 1 && str_starts_with($r->uri(), 'api/v1'))
            ->flatMap(fn ($r) => array_map(fn (string $m) => $m.' '.substr($r->uri(), 7), array_diff($r->methods(), ['GET', 'HEAD'])))->sort()->values()->all();

        $this->assertSame([
            'POST system/checkouts/{intent}/refund',
            'POST system/subscriptions/{subscription}/approve',  // ۴۱۰
            'POST system/subscriptions/{subscription}/reject',   // ۴۱۰
        ], $writes);
    }

    /* ── «بازیابی حساب» برداشته شد (ت-۱) ───────────────────────────────── */

    public function test_the_account_recovery_queue_is_gone_but_its_records_stay(): void
    {
        DB::table('account_recovery_requests')->insert(['user_id' => $this->buyer->id, 'old_phone' => '09125550001', 'new_phone' => '09125550002',
            'explanation' => 'سابقه', 'status' => 'pending', 'new_phone_verified_at' => now(), 'created_at' => now(), 'updated_at' => now()]);

        $this->postJson('/api/v1/account-recovery/code', ['new_phone' => '09125550003'])->assertNotFound();
        $this->postJson('/api/v1/account-recovery', [])->assertNotFound();
        $this->confirmed()->getJson('/api/v1/system/account-recovery')->assertNotFound();
        $this->confirmed()->postJson('/api/v1/system/account-recovery/1/approve')->assertNotFound();

        $cards = $this->actingAs($this->super)->getJson('/api/v1/system/overview')->assertOk()->json('cards');
        $this->assertNotContains('recovery_pending', array_column($cards, 'key'));
        $this->assertSame(1, DB::table('account_recovery_requests')->count());
        $this->assertSame('09125550001', $this->buyer->fresh()->phone);
    }

    /* ── کمکی ──────────────────────────────────────────────────────────── */

    /** @param  array<string, mixed>  $query */
    private function report(string $period = '', array $query = [])
    {
        return $this->actingAs($this->super)->getJson('/api/v1/system/purchases?'.http_build_query(array_filter(['period' => $period, ...$query])));
    }

    /** @param  array<string, mixed>  $attributes */
    private function subscription(array $attributes, PlanTier $tier = PlanTier::Basic): Subscription
    {
        $plan = Plan::query()->where('complex_type', 'residential')->where('tier', $tier)->sole();
        $created = $attributes['created_at'] ?? null;
        unset($attributes['created_at']);
        $row = Subscription::withoutEvents(fn () => Subscription::query()->forceCreate([
            'complex_id' => $this->complex->id, 'user_id' => $this->buyer->id, 'plan' => 'pro', 'plan_id' => $plan->id, 'status' => 'active',
            'method' => 'online', 'months' => 1, 'units' => 1, 'paid_at' => now(), 'starts_at' => now(), 'ends_at' => now()->addMonth(), ...$attributes,
        ]));
        if ($created !== null) {
            DB::table('subscriptions')->where('id', $row->id)->update(['created_at' => $created]);
        }

        return $row;
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  array<string, mixed>  $forced
     */
    private function intent(array $attributes, string $status = CheckoutIntent::PENDING, array $forced = []): CheckoutIntent
    {
        $intent = CheckoutIntent::query()->create(['user_id' => $this->buyer->id, 'plan_id' => Plan::query()->where('complex_type', 'residential')->firstOrFail()->id,
            'plan_name' => 'پایه', 'months' => 1, 'complex_name' => 'مجتمع تازه', 'complex_type' => ComplexType::Residential, ...$attributes]);
        DB::table('checkout_intents')->where('id', $intent->id)->update(['status' => $status, ...$forced]);

        return $intent->fresh();
    }

    /**
     * @param  array<string, mixed>  $prices
     * @param  array<int, int>  $discounts
     */
    private function save(array $prices, array $discounts, ?string $version = null)
    {
        $version ??= $this->actingAs($this->super)->getJson('/api/v1/system/pricing')->json('version');

        return $this->confirmed()->putJson('/api/v1/system/pricing', compact('version', 'prices', 'discounts'));
    }

    private function confirmed(): static
    {
        return $this->actingAs($this->super)->withSession([PasswordConfirmation::KEY => now()->timestamp]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, array<string, int>>
     */
    private function prices(array $data): array
    {
        return array_map(fn (array $plans) => array_column($plans, 'unitPrice', 'tier'), array_column($data['types'], 'plans', 'type'));
    }
}
