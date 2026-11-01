<?php

namespace Tests\Feature;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Exceptions\DomainException;
use App\Models\AuditLog;
use App\Models\Bill;
use App\Models\Complex;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\Unit;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\Finance\FinancialInvariants;
use App\Services\Payment\PaymentService;
use App\Services\Payment\RefundLedger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\LegacyWallet;
use Tests\TestCase;

/**
 * بازپرداختِ معوق — جایگزینِ کیف پول (تصمیمِ کارفرما ۲۰۲۶-۱۰-۳۱).
 *
 * پولِ قبض نزدِ مدیرِ مجتمع است، پس هر ریالی که بیش از بدهی گرفته شده «طلبِ پرداخت‌کننده» است: ثبت می‌شود، مدیر به
 * کارتش برمی‌گرداند و «بازپرداخت شد» را با مرجع می‌زند. هیچ ریالی گم نمی‌شود و هیچ کس بیش از سهمش پس نمی‌گیرد.
 */
class RefundLedgerTest extends TestCase
{
    use LegacyWallet;
    use RefreshDatabase;

    private Complex $complex;

    private Unit $unit;

    private User $manager;

    private User $resident;

    protected function setUp(): void
    {
        parent::setUp();

        $this->complex = Complex::factory()->create(['payment_gateway' => 'fake']);
        $this->unit = Unit::factory()->create(['complex_id' => $this->complex->id, 'unit_number' => '۱']);
        $this->manager = $this->person(UserRole::ComplexAdmin, $this->complex);
        $this->resident = $this->person(UserRole::Owner, $this->complex);
        $this->resident->units()->attach($this->unit->id, [
            'complex_id' => $this->complex->id, 'relation' => 'owner', 'share_percent' => 100, 'is_current' => true,
        ]);
    }

    private function person(UserRole $role, Complex $complex): User
    {
        return User::factory()->create([
            'complex_id' => $complex->id, 'role' => $role->value, 'password' => Hash::make('secret123'), 'is_active' => true,
        ]);
    }

    private function bill(float $total, string $period = '1405-04'): Bill
    {
        return Bill::create([
            'complex_id' => $this->complex->id, 'unit_id' => $this->unit->id, 'period' => $period,
            'base_amount' => $total, 'total_amount' => $total, 'paid_amount' => 0, 'due_date' => now()->addDays(10),
        ]);
    }

    private function settledPayment(Bill $bill, User $payer, float $amount): Payment
    {
        $payment = Payment::create([
            'complex_id' => $this->complex->id, 'unit_id' => $this->unit->id, 'bill_id' => $bill->id,
            'user_id' => $payer->id, 'amount' => $amount, 'method' => PaymentMethod::Online,
            'status' => PaymentStatus::Pending, 'period' => $bill->period,
        ]);
        app(PaymentService::class)->settle($payment);

        return $payment;
    }

    /** مازادی که روی هیچ قبضِ بازی ننشست: طلبِ خودِ پرداخت‌کننده، «در انتظار» */
    public function test_a_payment_surplus_is_owed_back_to_the_payer(): void
    {
        $bill = $this->bill(100000);
        $payment = $this->settledPayment($bill, $this->resident, 130000);

        $refund = Refund::withoutGlobalScopes()->sole();
        $this->assertSame($this->resident->id, $refund->user_id);
        $this->assertSame($payment->id, $refund->payment_id);
        $this->assertSame(Refund::REASON_SURPLUS, $refund->reason);
        $this->assertSame(Refund::PENDING, $refund->status);
        $this->assertEqualsWithDelta(30000, (float) $refund->amount, 0.01);
        $this->assertEqualsWithDelta(100000, (float) $bill->fresh()->paid_amount, 0.01);
    }

    /** مازاد اول قبض‌های بازِ دیگرِ همان واحد را می‌پردازد؛ فقط باقی طلب می‌شود */
    public function test_a_surplus_first_pays_the_units_other_open_bills(): void
    {
        $older = $this->bill(50000, '1405-03');
        $bill = $this->bill(100000);

        $this->settledPayment($bill, $this->resident, 170000);

        $this->assertEqualsWithDelta(50000, (float) $older->fresh()->paid_amount, 0.01);
        $this->assertEqualsWithDelta(20000, (float) Refund::withoutGlobalScopes()->sum('amount'), 0.01);
    }

    /** کاهشِ قبضِ پرداخت‌شده: از تازه‌ترین پرداخت‌کننده، هیچ‌کس بیش از سهمش؛ قبض و دفتر هم‌خوان */
    public function test_a_bill_reduction_is_owed_to_the_people_who_paid_it(): void
    {
        $bill = $this->bill(150000);
        $other = $this->person(UserRole::Tenant, $this->complex);
        $this->settledPayment($bill, $this->resident, 60000);
        $this->travel(1)->minutes();
        $this->settledPayment($bill, $other, 40000);

        // مبلغ به ۳۰٬۰۰۰ کم شد: ۷۰٬۰۰۰ اضافه پرداخت شده
        $bill->forceFill(['total_amount' => 30000, 'paid_amount' => 30000])->save();
        $left = app(RefundLedger::class)->oweBillReduction($bill->fresh(), 70000, 'کاهشِ آزمون');

        $this->assertSame(0.0, $left, 'بخشی از بازگشت بی‌صاحب ماند.');
        $owed = Refund::withoutGlobalScopes()->where('reason', Refund::REASON_BILL_REDUCTION)->pluck('amount', 'user_id')->map(fn ($v) => (float) $v);
        $this->assertSame(40000.0, $owed[$other->id], 'تازه‌ترین پرداخت‌کننده سهمِ کاملش را نگرفت.');
        $this->assertSame(30000.0, $owed[$this->resident->id], 'بیش از باقی‌مانده به پرداخت‌کننده‌ی قبلی رسید.');
        // قبض (۳۰٬۰۰۰ پرداخت‌شده) با دفتر (۱۰۰٬۰۰۰ تخصیص − ۷۰٬۰۰۰ بازپرداخت) می‌خواند
        $this->assertSame([], app(FinancialInvariants::class)->billLedgerDrift($this->complex->id), 'قبض با دفتر نمی‌خواند.');

        // کاهشِ بعدی فقط تا پولی که هنوز روی قبض است: سهمِ ادا‌شده‌ی پرداخت‌کننده‌ی تازه دوباره بدهی نمی‌شود
        $this->assertEqualsWithDelta(40000, app(RefundLedger::class)->oweBillReduction($bill->fresh(), 70000, 'دوم'), 0.01);
        $this->assertEqualsWithDelta(40000, (float) Refund::withoutGlobalScopes()->where('user_id', $other->id)->sum('amount'), 0.01);
    }

    /** «بازپرداخت شد» یک بار، با مرجع، با ردِ حسابرسی */
    public function test_a_refund_is_marked_paid_once_with_a_reference(): void
    {
        $this->settledPayment($this->bill(100000), $this->resident, 125000);
        $refund = Refund::withoutGlobalScopes()->sole();

        $this->actingAs($this->manager)->postJson("/api/v1/refunds/{$refund->id}/paid", [])
            ->assertStatus(422)->assertJsonValidationErrors('reference');
        $this->actingAs($this->manager)->postJson("/api/v1/refunds/{$refund->id}/paid", ['reference' => 'TR-98765'])
            ->assertOk()->assertJsonPath('refund.status', Refund::PAID)->assertJsonPath('refund.paidReference', 'TR-98765');
        $this->actingAs($this->manager)->postJson("/api/v1/refunds/{$refund->id}/paid", ['reference' => 'TR-1'])
            ->assertStatus(409);

        $this->assertSame('TR-98765', $refund->fresh()->paid_reference);
        $this->assertSame(1, AuditLog::where('action', 'refund.paid')->count());

        $this->actingAs($this->manager)->getJson('/api/v1/refunds')->assertOk()
            ->assertJsonCount(0, 'refunds')->assertJsonPath('refunded.0.paidReference', 'TR-98765');
    }

    public function test_only_this_complexes_manager_can_settle_a_refund(): void
    {
        $this->settledPayment($this->bill(100000), $this->resident, 125000);
        $refund = Refund::withoutGlobalScopes()->sole();

        $otherComplex = Complex::factory()->create();
        $outsider = $this->person(UserRole::ComplexAdmin, $otherComplex);

        $this->actingAs($this->resident)->postJson("/api/v1/refunds/{$refund->id}/paid", ['reference' => 'TR-1'])->assertForbidden();
        $this->actingAs($outsider)->postJson("/api/v1/refunds/{$refund->id}/paid", ['reference' => 'TR-1'])->assertNotFound();
        $this->assertSame(Refund::PENDING, $refund->fresh()->status);
    }

    /** ساکن فقط طلبِ خودش را می‌بیند */
    public function test_the_resident_sees_only_their_own_refunds_owed(): void
    {
        $neighbour = $this->person(UserRole::Tenant, $this->complex);
        $this->settledPayment($this->bill(100000), $this->resident, 112000);
        $this->settledPayment($this->bill(50000, '1405-05'), $neighbour, 90000);

        $this->actingAs($this->resident)->getJson('/api/v1/my-bills')->assertOk()
            ->assertJsonCount(1, 'refundsOwed')
            ->assertJsonPath('refundsOwed.0.amount', 12000)
            ->assertJsonPath('refundsOwed.0.reasonLabel', 'مازادِ پرداخت');
    }

    public function test_a_refund_can_never_be_deleted(): void
    {
        $this->settledPayment($this->bill(100000), $this->resident, 101000);

        $this->expectException(DomainException::class);
        Refund::withoutGlobalScopes()->sole()->delete();
    }

    /**
     * مانده‌ی کیف‌های فعلی هنگامِ برداشتنِ کیف: خالصِ مثبتِ هر (حساب، مجتمع)، تا سقفِ مانده‌ی کلِ حساب — اعتبارِ مجتمعِ
     * الف که در مجتمعِ ب خرج شده دوباره بدهی نمی‌شود. دفترِ کیف دست نمی‌خورد.
     */
    public function test_existing_wallet_balances_become_refunds_without_double_counting(): void
    {
        $otherComplex = Complex::factory()->create();
        $otherUnit = Unit::factory()->create(['complex_id' => $otherComplex->id, 'unit_number' => '۹']);
        $this->legacyWalletCredit($this->resident, $this->unit, 100000);
        // ۳۰٬۰۰۰ از همان اعتبار در مجتمعِ دیگر خرج شده بود
        WalletTransaction::create([
            'complex_id' => $otherComplex->id, 'unit_id' => $otherUnit->id, 'user_id' => $this->resident->id,
            'direction' => 'debit', 'amount' => 30000, 'balance_after' => 70000, 'source' => 'bill_payment',
        ]);
        $empty = $this->person(UserRole::Owner, $this->complex);
        $this->legacyWalletCredit($empty, $this->unit, 5000);
        WalletTransaction::create([
            'complex_id' => $this->complex->id, 'unit_id' => $this->unit->id, 'user_id' => $empty->id,
            'direction' => 'debit', 'amount' => 5000, 'balance_after' => 0, 'source' => 'bill_payment',
        ]);
        $ledgerBefore = WalletTransaction::withoutGlobalScopes()->count();

        $migration = require base_path('database/migrations/2026_11_01_000001_replace_wallet_with_refunds.php');
        (fn () => $this->convertWalletBalances())->call($migration);

        $refunds = Refund::withoutGlobalScopes()->get();
        $this->assertCount(1, $refunds, 'حسابِ بی‌مانده بازپرداخت گرفت.');
        $this->assertSame($this->complex->id, $refunds[0]->complex_id);
        $this->assertSame(Refund::REASON_WALLET, $refunds[0]->reason);
        $this->assertEqualsWithDelta(70000, (float) $refunds[0]->amount, 0.01);
        $this->assertSame($ledgerBefore, WalletTransaction::withoutGlobalScopes()->count());
    }
}
