<?php

namespace Tests\Feature;

use App\Enums\BillStatus;
use App\Enums\ChargeRuleType;
use App\Enums\ExpenseCategory;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\ResidentRelation;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Bill;
use App\Models\BillEvent;
use App\Models\ChargeRule;
use App\Models\Complex;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\Unit;
use App\Models\UnitTenure;
use App\Models\User;
use App\Services\Charge\BillGenerator;
use App\Services\Charge\PenaltyCalculator;
use App\Services\Finance\FinancialInvariants;
use App\Services\Payment\PaymentService;
use App\Services\Units\TenureService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * قبض در ۱۴/۲ (سندِ مدیر ۱۱.۸، ۱۱.۱۰، ۱۱.۱۱ و ۱۶): مسئولِ پرداختِ تاریخی، سهمِ هر کس، بدهیِ ساکنِ قبلی، جریمه‌ی
 * یک‌باره با انتسابِ درست، ابطال با اثرِ مالیِ روشن، پیوستِ خصوصی و تاریخچه‌ی تغییرات.
 */
class BillResponsibilityTest extends TestCase
{
    use RefreshDatabase;

    /** عضوِ بی‌واحدِ این آزمون فرمش را نوشته (۱۶/۵)؛ قفلِ واحد موضوعِ این فایل نیست */
    protected bool $membersDeclareUnits = true;

    private Complex $complex;

    private Unit $unit;

    private User $manager;

    private User $owner;

    private User $tenant;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-07-01 08:00:00'));

        $this->complex = Complex::factory()->create(['payment_gateway' => 'fake']);
        $this->manager = User::factory()->create(['complex_id' => $this->complex->id, 'role' => UserRole::ComplexAdmin, 'is_active' => true]);
        $this->unit = Unit::factory()->create(['complex_id' => $this->complex->id, 'unit_number' => '۳']);
        $this->owner = $this->resident(UserRole::Owner, ResidentRelation::Owner);
        $this->tenant = $this->resident(UserRole::Tenant, ResidentRelation::Tenant);

        // سهمِ مالکانه ۱۰۰٬۰۰۰ و مستأجرانه ۲۰۰٬۰۰۰
        foreach ([[ExpenseCategory::Owner, 100000], [ExpenseCategory::Tenant, 200000]] as [$category, $amount]) {
            ChargeRule::withoutGlobalScopes()->create([
                'complex_id' => $this->complex->id, 'name' => 'شارژ '.$category->value, 'type' => ChargeRuleType::Fixed,
                'category' => $category, 'config' => ['amount' => $amount], 'is_active' => true,
            ]);
        }
    }

    /* ── مسئولِ پرداخت (۱۱.۸) ───────────────────────────────────────────── */

    public function test_each_party_owes_and_pays_only_their_own_share(): void
    {
        $bill = $this->issue('1405-04');

        $this->assertSame($this->owner->id, $bill->owner_payer_id);
        $this->assertSame($this->tenant->id, $bill->tenant_payer_id);
        $this->assertEqualsWithDelta(100000, $bill->dueFor($this->owner), 0.01);
        $this->assertEqualsWithDelta(200000, $bill->dueFor($this->tenant), 0.01);

        $this->as($this->owner)->getJson("/api/v1/pay/{$bill->id}")->assertOk()
            ->assertJsonPath('bill.yourDue', 100000)->assertJsonPath('bill.remaining', 300000);

        // پرداختِ اینترنتیِ مالک فقط سهمِ خودش
        $this->as($this->owner)->post("/pay/{$bill->id}/online");
        $this->assertEqualsWithDelta(100000, (float) Payment::withoutGlobalScopes()->where('user_id', $this->owner->id)->value('amount'), 0.01);

        // رسیدِ مستأجر تا سقفِ سهمِ خودش
        Storage::fake('local');
        $this->as($this->tenant)->post("/api/v1/pay/{$bill->id}/receipt", [
            'amount' => 300000, 'receipt' => UploadedFile::fake()->image('r.jpg'),
        ], ['Accept' => 'application/json'])->assertStatus(422)->assertJsonValidationErrors('amount');
    }

    public function test_an_owner_occupied_unit_puts_the_whole_bill_on_the_owner(): void
    {
        $this->endTenure($this->tenant);
        $bill = $this->issue('1405-04');

        $this->assertNull($bill->tenant_payer_id);
        $this->assertEqualsWithDelta(300000, $bill->dueFor($this->owner), 0.01);
    }

    public function test_a_new_tenant_never_inherits_the_previous_tenants_bill(): void
    {
        $old = $this->issue('1405-04');
        $this->endTenure($this->tenant);
        $newcomer = $this->resident(UserRole::Tenant, ResidentRelation::Tenant);

        // قبضِ دوره‌ی قبل مسئولِ تاریخی‌اش را نگه می‌دارد، حتی پس از صدورِ دوباره
        app(BillGenerator::class)->generate($this->complex, '1405-04');
        $this->assertSame($this->tenant->id, $old->fresh()->tenant_payer_id);
        $this->assertSame(0.0, $old->fresh()->dueFor($newcomer));

        $next = $this->issue('1405-05');
        $this->assertSame($newcomer->id, $next->tenant_payer_id);
    }

    /* ── جریمه (۱۶): یک بار، با انتسابِ درست ─────────────────────────────── */

    public function test_a_penalty_is_charged_once_and_only_the_increase_later(): void
    {
        $this->complex->forceFill(['penalty_enabled' => true, 'penalty_type' => 'percent_per_day', 'penalty_value' => 1, 'penalty_grace_days' => 0])->save();
        $first = $this->issue('1405-04');

        $this->travelTo(CarbonImmutable::parse('2026-08-20 08:00:00'));
        $second = $this->issue('1405-05');
        $charged = (float) $second->penalty_amount;
        $this->assertGreaterThan(0, $charged);
        $this->assertSame($first->id, collect($second->breakdown)->firstWhere('source_bill_id', $first->id)['source_bill_id']);

        // صدورِ دوباره‌ی همان دوره: همان جریمه، نه دو برابر
        $this->assertEqualsWithDelta($charged, (float) $this->issue('1405-05')->penalty_amount, 0.01);

        // دوره‌ی بعد: فقط افزایشِ جریمه‌ی تجمعیِ همان قبض، نه کلِ آن از نو
        $this->travelTo(CarbonImmutable::parse('2026-09-20 08:00:00'));
        $third = $this->issue('1405-06');
        $fromFirst = collect($third->breakdown)->where('source_bill_id', $first->id)->sum('amount');
        // جریمه‌ی تجمعی تا سررسیدِ همان قبضِ تازه (همان مبنای `BillGenerator`)
        $fullAgain = app(PenaltyCalculator::class)->compute($first->fresh()->remaining(), (int) $first->due_date->diffInDays($third->due_date), $this->complex);
        $this->assertEqualsWithDelta($fullAgain - $charged, $fromFirst, 0.01);
    }

    public function test_the_previous_tenants_overdue_bill_puts_no_penalty_on_the_newcomer(): void
    {
        $this->complex->forceFill(['penalty_enabled' => true, 'penalty_type' => 'fixed', 'penalty_value' => 50000, 'penalty_grace_days' => 0])->save();
        $this->issue('1405-04');
        $this->endTenure($this->tenant);
        $this->resident(UserRole::Tenant, ResidentRelation::Tenant);

        $this->travelTo(CarbonImmutable::parse('2026-08-20 08:00:00'));
        $this->assertSame(0.0, (float) $this->issue('1405-05')->penalty_amount);
    }

    /* ── ابطال (۱۱.۱۱) ─────────────────────────────────────────────────── */

    public function test_voiding_keeps_the_record_owes_back_what_was_paid_and_is_never_reissued(): void
    {
        $bill = $this->issue('1405-04');
        $this->pay($bill, $this->tenant, 200000);
        Storage::fake('local');
        $receipt = Payment::withoutGlobalScopes()->create([
            'complex_id' => $this->complex->id, 'unit_id' => $this->unit->id, 'bill_id' => $bill->id, 'user_id' => $this->owner->id,
            'amount' => 100000, 'method' => PaymentMethod::Receipt, 'status' => PaymentStatus::Pending, 'period' => $bill->period,
        ]);

        $this->as($this->manager)->withConfirmedPassword()->postJson("/api/v1/bills/{$bill->id}/void", [])->assertStatus(422);
        $this->as($this->manager)->withConfirmedPassword()->postJson("/api/v1/bills/{$bill->id}/void", ['reason' => 'واحد خالی بود'])->assertOk();
        $this->as($this->manager)->withConfirmedPassword()->postJson("/api/v1/bills/{$bill->id}/void", ['reason' => 'دوباره'])->assertStatus(409);

        $fresh = $bill->fresh();
        $this->assertSame(BillStatus::Void, $fresh->status);
        $this->assertEqualsWithDelta(300000, (float) $fresh->void_total, 0.01);
        $this->assertSame(0.0, (float) $fresh->total_amount);
        // پولِ گرفته‌شده طلبِ همان پرداخت‌کننده — بازپرداختِ معوق، نه خودکار؛ تراکنش پاک نشد
        $this->assertEqualsWithDelta(200000, (float) Refund::withoutGlobalScopes()->where('user_id', $this->tenant->id)->sum('amount'), 0.01);
        $this->assertSame(1, Payment::withoutGlobalScopes()->where('status', 'success')->count());
        $this->assertSame(PaymentStatus::Rejected, $receipt->fresh()->status);
        $this->assertSame([], app(FinancialInvariants::class)->billLedgerDrift($this->complex->id));

        app(BillGenerator::class)->generate($this->complex, '1405-04');
        $this->assertSame(BillStatus::Void, $fresh->fresh()->status, 'صدورِ دوباره قبضِ باطل را زنده کرد.');
        $this->assertSame(1, AuditLog::where('action', 'bill.voided')->count());
        $this->assertSame(['issued', 'voided'], BillEvent::withoutGlobalScopes()->where('bill_id', $bill->id)->orderBy('id')->pluck('type')->all());
    }

    public function test_only_a_manager_with_bills_permission_voids(): void
    {
        $bill = $this->issue('1405-04');

        $this->as($this->owner)->withConfirmedPassword()->postJson("/api/v1/bills/{$bill->id}/void", ['reason' => 'من'])->assertForbidden();
        $this->assertSame(BillStatus::Unpaid, $bill->fresh()->status);
    }

    /* ── پیوست (۱۱.۱۰) و تاریخچه ─────────────────────────────────────────── */

    public function test_the_attachment_is_private_to_the_manager_and_that_periods_residents(): void
    {
        Storage::fake('local');
        $bill = $this->issue('1405-04');

        $this->as($this->manager)->post("/api/v1/bills/{$bill->id}/attachment", ['attachment' => UploadedFile::fake()->create('x.exe', 10, 'application/x-msdownload')], ['Accept' => 'application/json'])
            ->assertStatus(422);
        $this->as($this->manager)->post("/api/v1/bills/{$bill->id}/attachment", ['attachment' => UploadedFile::fake()->image('bill.jpg')], ['Accept' => 'application/json'])
            ->assertCreated();

        $this->as($this->tenant)->get("/api/v1/bills/{$bill->id}/attachment")->assertOk();
        $this->as($this->manager)->get("/api/v1/bills/{$bill->id}/attachment")->assertOk();

        $stranger = User::factory()->create(['complex_id' => $this->complex->id, 'role' => UserRole::Owner, 'is_active' => true]);
        $this->as($stranger)->get("/api/v1/bills/{$bill->id}/attachment")->assertForbidden();

        $other = Complex::factory()->create();
        $outsider = User::factory()->create(['complex_id' => $other->id, 'role' => UserRole::ComplexAdmin, 'is_active' => true]);
        $this->as($outsider)->get("/api/v1/bills/{$bill->id}/attachment")->assertNotFound();
    }

    public function test_a_reissue_that_changes_the_amount_is_recorded_not_silently_overwritten(): void
    {
        $bill = $this->issue('1405-04');
        ChargeRule::withoutGlobalScopes()->where('complex_id', $this->complex->id)->where('category', 'owner')
            ->update(['config' => json_encode(['amount' => 150000])]);
        $this->issue('1405-04');
        $this->issue('1405-04');

        $events = $this->as($this->manager)->getJson("/api/v1/bills/{$bill->id}")->assertOk()->json('events');
        $this->assertSame(['صدور', 'صدورِ دوباره با مبلغِ تازه'], array_column($events, 'label'));
        $this->assertEquals(300000, $events[1]['oldTotal']);
        $this->assertEquals(350000, $events[1]['newTotal']);
    }

    /* ── رسید و پرداختِ اینترنتیِ هم‌زمان (۱۲.۵) و ترتیبِ عددی (۹) ────────────── */

    public function test_a_receipt_approved_after_the_share_was_paid_online_never_counts_twice(): void
    {
        $bill = $this->issue('1405-04');
        $receipt = Payment::withoutGlobalScopes()->create([
            'complex_id' => $this->complex->id, 'unit_id' => $this->unit->id, 'bill_id' => $bill->id, 'user_id' => $this->tenant->id,
            'amount' => 200000, 'method' => PaymentMethod::Receipt, 'status' => PaymentStatus::Pending, 'period' => $bill->period,
        ]);
        // همان سهم از درگاه پرداخت شد
        $this->pay($bill, $this->tenant, 200000);

        $this->as($this->manager)->postJson("/api/v1/payments/{$receipt->id}/approve")->assertOk();

        // قبض بیش از مبلغش پرداخت‌شده نمی‌شود؛ پولِ دوم طلبِ همان شخص است، نه اعتبارِ دوباره روی قبض
        $this->assertEqualsWithDelta(200000, (float) $bill->fresh()->paid_amount, 0.01);
        $this->assertEqualsWithDelta(200000, (float) Refund::withoutGlobalScopes()->where('user_id', $this->tenant->id)->sum('amount'), 0.01);
        $this->assertSame([], app(FinancialInvariants::class)->billLedgerDrift($this->complex->id));
    }

    public function test_units_are_listed_in_natural_numeric_order(): void
    {
        foreach (['10', '2', '1'] as $number) {
            Unit::factory()->create(['complex_id' => $this->complex->id, 'unit_number' => $number]);
        }

        $numbers = collect($this->as($this->manager)->getJson('/api/v1/units?per_page=50')->assertOk()->json('data'))->pluck('unitNumber')->all();
        $this->assertSame(['1', '2', '10'], array_values(array_intersect($numbers, ['1', '2', '10'])));
    }

    /* ── کمکی ───────────────────────────────────────────────────────────── */

    private function issue(string $period): Bill
    {
        app(BillGenerator::class)->generate($this->complex, $period);

        return Bill::withoutGlobalScopes()->where('unit_id', $this->unit->id)->where('period', $period)->firstOrFail();
    }

    private function pay(Bill $bill, User $payer, float $amount): void
    {
        $payment = Payment::withoutGlobalScopes()->create([
            'complex_id' => $this->complex->id, 'unit_id' => $this->unit->id, 'bill_id' => $bill->id, 'user_id' => $payer->id,
            'amount' => $amount, 'method' => PaymentMethod::Online, 'status' => PaymentStatus::Pending, 'period' => $bill->period,
        ]);
        app(PaymentService::class)->settle($payment);
    }

    private function resident(UserRole $role, ResidentRelation $relation): User
    {
        $user = User::factory()->create(['complex_id' => $this->complex->id, 'role' => $role, 'is_active' => true]);
        app(TenureService::class)->open($this->unit, $user, $relation, 100, now()->subYear());

        return $user;
    }

    private function endTenure(User $user): void
    {
        $tenure = UnitTenure::withoutGlobalScopes()->where('user_id', $user->id)->where('is_current', true)->firstOrFail();
        app(TenureService::class)->close($tenure, now());
    }

    private function as(User $user): static
    {
        $this->flushSession();

        return $this->actingAs(User::withoutGlobalScopes()->findOrFail($user->id));
    }
}
