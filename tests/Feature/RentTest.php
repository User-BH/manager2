<?php

namespace Tests\Feature;

use App\Enums\BillStatus;
use App\Enums\PlanTier;
use App\Enums\ResidentRelation;
use App\Enums\UserRole;
use App\Models\Bill;
use App\Models\BillBatch;
use App\Models\Complex;
use App\Models\RentSchedule;
use App\Models\Subscription;
use App\Models\Unit;
use App\Models\UnitRent;
use App\Models\User;
use App\Notifications\OperationNotification;
use App\Services\Charge\BillIssuer;
use App\Services\Charge\RentDesk;
use App\Services\Units\TenureService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Morilog\Jalali\Jalalian;
use Tests\Concerns\TestPlans;
use Tests\TestCase;

/**
 * اجاره‌بها (۱۶/۹؛ «تجاری - مدیر»، مالی ۱): تعیین به ریال، صدورِ دستی و خودکار، یک اجاره در هر ماه، اصلاح و حذفی که همان
 * لحظه در داشبوردِ واحد دیده می‌شود.
 */
class RentTest extends TestCase
{
    use RefreshDatabase;

    private Complex $complex;

    private User $manager;

    private User $tenant;

    private Unit $rented;

    private Unit $ownerOnly;

    private Unit $unpriced;

    protected function setUp(): void
    {
        parent::setUp();
        // روزِ ۱۰ ِ یک ماهِ جلالی، ظهرِ تهران
        $this->travelTo(CarbonImmutable::parse((new Jalalian(1405, 8, 10, 12))->toCarbon()));
        $this->complex = Complex::factory()->commercial()->create(['currency' => 'toman']);
        TestPlans::subscribe($this->complex, PlanTier::Basic)->forceFill(['ends_at' => now()->addYear()])->save();
        $this->manager = $this->user('09120000001', UserRole::ComplexAdmin);
        [$this->rented, $this->ownerOnly, $this->unpriced] = array_map(fn (string $n) => Unit::factory()->create(['complex_id' => $this->complex->id, 'unit_number' => $n]), ['1', '2', '3']);
        $this->tenant = $this->user('09120000012', UserRole::Tenant);
        $this->tenure($this->rented, $this->user('09120000011', UserRole::Owner), ResidentRelation::Owner);
        $this->tenure($this->rented, $this->tenant, ResidentRelation::Tenant);
        $this->tenure($this->ownerOnly, $this->user('09120000013', UserRole::Owner), ResidentRelation::Owner);
        $this->tenure($this->unpriced, $this->user('09120000014', UserRole::Tenant), ResidentRelation::Tenant);
        $this->price($this->rented, 50_000_000);
        $this->price($this->ownerOnly, 30_000_000);
    }

    /* ── تعیین ─────────────────────────────────────────────────────────── */

    public function test_the_table_lists_every_unit_and_leaves_an_unset_amount_empty(): void
    {
        $rows = collect($this->as($this->manager)->getJson('/api/v1/rents')->assertOk()->json('items'))->keyBy('unitNumber');

        $this->assertSame([50_000_000, null], [$rows['1']['amountRial'], $rows['3']['amountRial']]);
        $this->assertSame($this->tenant->name, $rows['1']['tenant']);
        $this->assertCount(1, $rows['1']['revisions']);
        $this->assertSame(['1'], array_column($this->as($this->manager)->getJson('/api/v1/rents?q='.urlencode($this->tenant->name))->json('items'), 'unitNumber'));
    }

    public function test_setting_a_rent_is_validated_and_traced(): void
    {
        $url = "/api/v1/rents/units/{$this->rented->id}";
        // مجتمعِ تومانی قبضِ کسری ندارد
        $this->as($this->manager)->putJson($url, ['amount_rial' => 50_000_005])->assertStatus(422)->assertJsonValidationErrors('amount_rial');
        $this->as($this->manager)->putJson($url, ['amount_rial' => 50_000_000, 'starts_on' => '2026-10-01', 'ends_on' => '2026-09-01'])->assertStatus(422)->assertJsonValidationErrors('ends_on');

        $this->as($this->manager)->putJson($url, ['amount_rial' => 60_000_000, 'ends_on' => '2027-09-01'])->assertOk();
        $this->as($this->manager)->putJson($url, ['amount_rial' => 60_000_000, 'ends_on' => '2027-09-01'])->assertOk();
        $rent = UnitRent::query()->where('unit_id', $this->rented->id)->sole();
        $this->assertCount(2, $rent->revisions, 'ذخیره‌ی بی‌تغییر ردپا نمی‌سازد.');
        $this->as($this->manager)->putJson($url, ['amount_rial' => null])->assertOk();
        $this->assertNull($rent->fresh()->amount_rial);
    }

    /* ── صدور ──────────────────────────────────────────────────────────── */

    public function test_issuing_for_all_bills_ready_units_in_the_complex_currency_and_reports_the_rest(): void
    {
        $response = $this->issue()->assertCreated();

        // واحدِ ۲ مستأجر ندارد و اجاره گردنِ مالک نمی‌افتد؛ واحدِ ۳ مبلغ ندارد
        $this->assertCount(2, $response->json('skipped'));
        $bill = Bill::sole();
        $this->assertSame([$this->rented->id, 5_000_000.0], [$bill->unit_id, (float) $bill->total_amount]);
        $this->assertSame(BillBatch::RENT, $bill->batch->kind);
        $mine = $this->as($this->tenant)->getJson('/api/v1/my-bills')->assertOk();
        $this->assertStringContainsString('اجاره‌بها', (string) json_encode($mine->json(), JSON_UNESCAPED_UNICODE));
    }

    public function test_a_unit_gets_one_rent_per_month_until_it_is_removed(): void
    {
        $this->issue()->assertCreated();
        $this->issue()->assertStatus(422);
        $this->issue(['all_units' => false, 'unit_ids' => [$this->rented->id]])->assertStatus(422)->assertJsonValidationErrors('unit_ids');
        // ماهِ دیگر و مالک آزادند
        $this->issue(['period' => '1405-07'])->assertCreated();
        $this->assertSame(2, Bill::count());

        $batch = BillBatch::query()->where('period', '1405-08')->sole();
        $this->as($this->manager)->withConfirmedPassword()->deleteJson("/api/v1/bill-batches/{$batch->id}", ['reason' => 'اشتباه بود'])->assertOk();
        $this->issue()->assertCreated();
    }

    public function test_the_guard_against_a_double_rent_is_in_the_issuer_too(): void
    {
        $this->issue()->assertCreated();
        // گویی فهرستِ «آماده‌ها» پیش از صدورِ هم‌زمانِ دیگری خوانده شده باشد
        $this->expectExceptionMessage('همین حالا صادر شد');
        app(BillIssuer::class)->issue($this->complex, [
            'type' => 'rent', 'total_amount' => 1000, 'split_method' => 'custom', 'shares' => [$this->rented->id => 1000], 'all_units' => false,
            'unit_ids' => [$this->rented->id], 'payer' => 'tenant', 'due_date' => now()->addDay()->toDateString(), 'period' => '1405-08',
        ], null, kind: BillBatch::RENT);
    }

    public function test_selected_units_must_all_be_ready_and_belong_to_the_complex(): void
    {
        $this->issue(['all_units' => false, 'unit_ids' => [$this->rented->id, $this->unpriced->id]])->assertStatus(422);
        $this->issue(['all_units' => false, 'unit_ids' => [Unit::factory()->create()->id]])->assertStatus(422);
        $this->issue(['all_units' => false, 'unit_ids' => []])->assertStatus(422);
        $this->issue(['period' => '1409-01'])->assertStatus(422)->assertJsonValidationErrors('period');
        $this->issue(['due_date' => '2020-01-01'])->assertStatus(422);
        $this->assertSame(0, Bill::count());
        $this->issue(['payer' => 'owner', 'all_units' => false, 'unit_ids' => [$this->ownerOnly->id]])->assertCreated();
        $this->assertSame(3_000_000.0, (float) Bill::sole()->total_amount);
    }

    public function test_a_lease_outside_the_month_is_not_billed(): void
    {
        $this->price($this->rented, 50_000_000, ['ends_on' => (new Jalalian(1405, 7, 30))->toCarbon()->toDateString()]);
        $problems = collect($this->as($this->manager)->getJson('/api/v1/rents/candidates?period=1405-08&payer=tenant')->assertOk()->json('units'))->pluck('problem', 'unitNumber');

        $this->assertSame('مدت اجاره تمام شده است', $problems['1']);
        $this->assertSame('مستأجری ثبت نشده است', $problems['2']);
        $this->assertSame('مبلغ اجاره تعیین نشده است', $problems['3']);
        // در ماهِ پایانی هنوز صادر می‌شود
        $this->issue(['period' => '1405-07'])->assertCreated();
    }

    /* ── اصلاح ─────────────────────────────────────────────────────────── */

    public function test_an_issued_rent_is_edited_through_its_own_door_and_reaches_the_unit_at_once(): void
    {
        $this->issue()->assertCreated();
        $batch = BillBatch::sole();
        $form = ['payer' => 'tenant', 'due_date' => now()->addDays(20)->toDateString(), 'amounts' => [$this->rented->id => 4_000_000]];

        // فرمِ قبض نوع و تقسیمِ اجاره را عوض می‌کرد
        $this->as($this->manager)->postJson("/api/v1/bill-batches/{$batch->id}", ['type' => 'charge', 'total_amount' => 1000, 'split_method' => 'equal', 'all_units' => 1, 'payer' => 'tenant', 'due_date' => now()->addDays(20)->toDateString()])->assertStatus(422);
        $this->as($this->manager)->putJson("/api/v1/rents/batches/{$batch->id}", ['amounts' => [$this->ownerOnly->id => 1000]] + $form)->assertStatus(422);
        $this->as($this->manager)->putJson("/api/v1/rents/batches/{$batch->id}", $form)->assertOk();

        $this->assertSame(4_000_000.0, (float) Bill::sole()->fresh()->total_amount);
        $this->assertSame(BillBatch::RENT, $batch->fresh()->kind);

        Bill::query()->update(['paid_amount' => 4_000_000, 'status' => BillStatus::Paid]);
        $changed = ['amounts' => [$this->rented->id => 5_500_000]] + $form;
        $this->as($this->manager)->putJson("/api/v1/rents/batches/{$batch->id}", $changed)->assertStatus(409);
        $this->as($this->manager)->putJson("/api/v1/rents/batches/{$batch->id}", $changed + ['acknowledge_payments' => true])->assertOk();
    }

    /* ── صدورِ خودکار ──────────────────────────────────────────────────── */

    public function test_the_schedule_issues_once_on_its_day_and_tells_the_manager(): void
    {
        Notification::fake();
        $this->schedule(['day' => 15])->assertOk();
        $this->artisan('rents:issue')->assertSuccessful();
        $this->assertSame(0, Bill::withoutGlobalScopes()->count());

        // روزِ ۱۵ سرور خاموش بود؛ روزِ ۱۷ همان ماه صادر می‌شود
        $this->travelTo(CarbonImmutable::parse((new Jalalian(1405, 8, 17, 1))->toCarbon()));
        $this->artisan('rents:issue');
        $this->artisan('rents:issue');
        $this->assertSame(1, Bill::withoutGlobalScopes()->count());
        $this->assertSame('1405-08', Bill::withoutGlobalScopes()->sole()->period);
        Notification::assertSentTo($this->manager, OperationNotification::class);
        $this->assertSame(1, RentSchedule::withoutGlobalScopes()->sole()->last_result['issued']);

        $this->travelTo(CarbonImmutable::parse((new Jalalian(1405, 9, 15, 1))->toCarbon()));
        $this->artisan('rents:issue');
        $this->assertSame(2, Bill::withoutGlobalScopes()->count());
    }

    public function test_a_day_that_already_passed_starts_next_month(): void
    {
        $this->schedule(['day' => 5])->assertOk();
        $this->artisan('rents:issue');
        $this->assertSame(0, Bill::withoutGlobalScopes()->count());
        $this->assertSame('۵ آذر ۱۴۰۵', $this->as($this->manager)->getJson('/api/v1/rents/schedule')->json('schedule.nextLabel'));
    }

    public function test_the_last_day_of_a_short_month_stands_for_the_31st(): void
    {
        $this->schedule(['day' => 31])->assertOk();
        $this->travelTo(CarbonImmutable::parse((new Jalalian(1405, 8, 30, 1))->toCarbon()));
        $this->artisan('rents:issue');
        $this->assertSame(1, Bill::withoutGlobalScopes()->count());
    }

    public function test_the_schedule_is_silent_when_off_or_when_the_plan_has_lapsed_and_keeps_its_month(): void
    {
        $this->schedule(['day' => 12, 'is_active' => false])->assertOk();
        $this->travelTo(CarbonImmutable::parse((new Jalalian(1405, 8, 12, 1))->toCarbon()));
        $this->artisan('rents:issue');
        RentSchedule::withoutGlobalScopes()->update(['is_active' => true, 'last_period' => null]);
        Subscription::withoutGlobalScopes()->where('complex_id', $this->complex->id)->update(['ends_at' => now()->subDay()]);
        $this->artisan('rents:issue');

        $this->assertSame(0, Bill::withoutGlobalScopes()->count());
        $this->assertNull(RentSchedule::withoutGlobalScopes()->sole()->last_period, 'ماهِ صادرنشده نباید مصرف شود.');
    }

    public function test_a_scheduled_unit_list_skips_a_unit_that_is_not_ready(): void
    {
        $this->schedule(['day' => 12, 'all_units' => false, 'unit_ids' => [$this->rented->id, $this->unpriced->id]])->assertOk();
        $this->schedule(['all_units' => false, 'unit_ids' => [Unit::factory()->create()->id]])->assertStatus(422);
        $this->travelTo(CarbonImmutable::parse((new Jalalian(1405, 8, 12, 1))->toCarbon()));
        $this->artisan('rents:issue');

        $this->assertSame($this->rented->id, Bill::withoutGlobalScopes()->sole()->unit_id);
        $this->assertCount(1, RentSchedule::withoutGlobalScopes()->sole()->last_result['skipped']);
    }

    /* ── مرزها ─────────────────────────────────────────────────────────── */

    public function test_rent_is_only_for_the_primary_manager_of_a_commercial_complex(): void
    {
        $this->as($this->tenant)->getJson('/api/v1/rents')->assertForbidden();
        $this->as($this->tenant)->postJson('/api/v1/rents/issue', [])->assertForbidden();

        $residential = Complex::factory()->create();
        TestPlans::subscribe($residential, PlanTier::Advanced);
        $other = User::factory()->create(['complex_id' => $residential->id, 'role' => UserRole::ComplexAdmin, 'is_active' => true]);
        $this->as($other)->getJson('/api/v1/rents')->assertForbidden()->assertJsonPath('code', 'plan.feature_unavailable');
        $this->as($other)->putJson("/api/v1/rents/units/{$this->rented->id}", ['amount_rial' => 10_000])->assertNotFound();
        $this->assertSame(50_000_000, UnitRent::withoutGlobalScopes()->where('unit_id', $this->rented->id)->sole()->amount_rial);
    }

    public function test_bills_and_rents_have_their_own_lists_and_the_review_has_both(): void
    {
        $this->issue()->assertCreated();
        $count = fn (string $query): int => count($this->as($this->manager)->getJson('/api/v1/bill-batches?period=1405-08'.$query)->assertOk()->json('items'));

        $this->assertSame([1, 0, 1], [$count('&kind=rent'), $count('&kind=bill'), $count('')]);
    }

    /** @param  array<string, mixed>  $overrides */
    private function issue(array $overrides = []): TestResponse
    {
        return $this->as($this->manager)->postJson('/api/v1/rents/issue', $overrides + [
            'period' => '1405-08', 'payer' => 'tenant', 'all_units' => true, 'due_date' => now()->addDays(10)->toDateString(),
        ]);
    }

    /** @param  array<string, mixed>  $overrides */
    private function schedule(array $overrides = []): TestResponse
    {
        return $this->as($this->manager)->putJson('/api/v1/rents/schedule', $overrides + [
            'is_active' => true, 'day' => 15, 'due_days' => 7, 'payer' => 'tenant', 'all_units' => true,
        ]);
    }

    /** @param  array<string, mixed>  $extra */
    private function price(Unit $unit, int $rial, array $extra = []): void
    {
        app(RentDesk::class)->set($unit, ['amount_rial' => $rial] + $extra, $this->manager);
    }

    private function user(string $phone, UserRole $role): User
    {
        return User::factory()->create(['complex_id' => $this->complex->id, 'role' => $role, 'is_active' => true, 'phone' => $phone, 'name' => 'کاربر '.substr($phone, -2)]);
    }

    private function tenure(Unit $unit, User $user, ResidentRelation $relation): void
    {
        app(TenureService::class)->open($unit, $user, $relation, 100, now()->subYear());
    }

    private function as(User $user): static
    {
        $this->flushSession();

        return $this->actingAs(User::withoutGlobalScopes()->findOrFail($user->id));
    }
}
