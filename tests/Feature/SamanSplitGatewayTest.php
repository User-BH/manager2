<?php

namespace Tests\Feature;

use App\Enums\BillStatus;
use App\Enums\OccupancyStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Bill;
use App\Models\Complex;
use App\Models\Payment;
use App\Models\SettlementAccount;
use App\Models\Subscription;
use App\Models\Unit;
use App\Models\User;
use App\Services\Payment\GatewayManager;
use App\Services\Payment\GatewayReturns;
use App\Services\Payment\SamanGateway;
use App\Support\Iban;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\TestPlans;
use Tests\Concerns\UsesSplitGateway;
use Tests\TestCase;

/**
 * درگاهِ سامان با تسهیمِ وجوه (۲۰۲۶-۱۰-۳۱) — «راهنمای درگاهِ پرداختِ اینترنتی» نگارشِ ۳.۶ و «تسویه به چند حساب».
 *
 * قبض از ترمینالِ سکو پرداخت می‌شود و سامان کلِ مبلغ را مستقیم به شبای تأییدشده‌ی مدیر می‌ریزد. هر آزمون یک الزامِ
 * مستند یا تصمیمِ کارفرماست: پلنِ حرفه‌ای یا پیشرفته، حسابِ تأییدشده، ترمینالِ سکو، `SettlementIbanInfo` ِ درست، سنجشِ
 * کاملِ بازگشت، نگه‌داشتنِ `RefNum` و بازپرسی، و چرخه‌ی بررسیِ حساب.
 */
class SamanSplitGatewayTest extends TestCase
{
    use RefreshDatabase;
    use UsesSplitGateway;

    private const TOKEN = 'https://sep.shaparak.ir/onlinepg/onlinepg';

    private const VERIFY = 'https://sep.shaparak.ir/verifyTxnRandomSessionkey/ipg/VerifyTransaction';

    private Complex $complex;

    private User $manager;

    private User $resident;

    private Unit $unit;

    protected function setUp(): void
    {
        parent::setUp();

        $this->complex = Complex::create(['type' => 'residential',
            'name' => 'مجتمع تسهیم', 'slug' => 'split-'.uniqid(), 'currency' => 'toman',
            'charge_due_day' => 10, 'payment_gateway' => 'none',
        ]);

        $this->manager = User::create([
            'complex_id' => $this->complex->id, 'name' => 'مدیر', 'phone' => '09120007001',
            'role' => UserRole::ComplexAdmin, 'password' => Hash::make('secret123'), 'is_active' => true,
        ]);

        $this->resident = User::create([
            'complex_id' => $this->complex->id, 'name' => 'ساکن', 'phone' => '09120007002',
            'role' => UserRole::Owner, 'password' => Hash::make('secret123'), 'is_active' => true,
        ]);

        $this->unit = Unit::withoutGlobalScopes()->create([
            'complex_id' => $this->complex->id, 'unit_number' => '1', 'floor' => 1, 'area' => 100,
            'residents_count' => 2, 'coefficient' => 1,
            'occupancy_status' => OccupancyStatus::OwnerOccupied, 'uses_elevator' => true,
        ]);

        $this->resident->units()->attach($this->unit->id, [
            'complex_id' => $this->complex->id, 'relation' => 'owner', 'share_percent' => 100, 'is_current' => true,
        ]);
    }

    private function subscribe(string $tier): void
    {
        $plan = TestPlans::create(['name' => $tier, 'slug' => $tier.'-'.uniqid(), 'tier' => $tier, 'price' => 1000, 'months' => 12, 'real_gateway' => $tier !== 'basic']);

        Subscription::create([
            'complex_id' => $this->complex->id, 'user_id' => $this->manager->id, 'plan_id' => $plan->id,
            'plan' => 'pro', 'status' => 'active', 'method' => 'receipt', 'amount' => 1000, 'months' => 12,
            'starts_at' => now()->subDay(), 'ends_at' => now()->addYear(),
        ]);
    }

    private function bill(float $amount = 500000, string $period = '1405-04'): Bill
    {
        return Bill::withoutGlobalScopes()->create([
            'complex_id' => $this->complex->id, 'unit_id' => $this->unit->id, 'period' => $period,
            'total_amount' => $amount, 'paid_amount' => 0, 'status' => BillStatus::Unpaid, 'issued_at' => now(),
        ]);
    }

    private function onlinePayment(Bill $bill, ?string $receipt = null): Payment
    {
        $payment = Payment::withoutGlobalScopes()->create([
            'complex_id' => $this->complex->id, 'unit_id' => $this->unit->id, 'bill_id' => $bill->id,
            'user_id' => $this->resident->id, 'amount' => $bill->remaining(), 'method' => PaymentMethod::Online,
            'status' => PaymentStatus::Pending, 'period' => $bill->period, 'gateway' => 'saman', 'ref_id' => 'tok-'.$bill->id,
        ]);
        $payment->forceFill(['gateway_receipt' => $receipt])->save();

        return $payment;
    }

    /** @return array<string, int|string|bool|array<string, int|string>> */
    private function verified(int $rial, string $refNum = 'R-1'): array
    {
        return [
            'ResultCode' => 0, 'Success' => true,
            'TransactionDetail' => ['RefNum' => $refNum, 'TerminalNumber' => (int) self::SPLIT_TERMINAL, 'OrginalAmount' => $rial, 'AffectiveAmount' => $rial],
        ];
    }

    /* ── درگاه کی باز است ──────────────────────────────────────────────── */

    /** تصمیمِ ۲۰۲۶-۱۰-۳۱: پرداختِ اینترنتیِ قبض فقط پلنِ حرفه‌ای و پیشرفته */
    public function test_online_bill_payment_needs_a_professional_or_advanced_plan(): void
    {
        $this->enableSplit($this->complex);
        $gateways = app(GatewayManager::class);

        $this->assertFalse($gateways->isOnlineEnabled($this->complex->fresh()), 'بدون اشتراک باز بود.');

        $this->subscribe('basic');
        $this->assertFalse($gateways->isOnlineEnabled($this->complex->fresh()), 'پلن پایه پرداخت اینترنتی گرفت.');
        $this->assertStringContainsString('حرفه‌ای یا پیشرفته', (string) $gateways->splitBlocker($this->complex->fresh()));

        foreach (['professional', 'advanced'] as $tier) {
            Subscription::query()->update(['status' => 'expired', 'ends_at' => now()->subDay()]);
            $this->subscribe($tier);
            $this->assertTrue($gateways->isOnlineEnabled($this->complex->fresh()), "پلن {$tier} باز نشد.");
            $this->assertInstanceOf(SamanGateway::class, $gateways->for($this->complex->fresh()));
        }
    }

    public function test_the_gateway_stays_closed_without_an_approved_account_or_the_platform_terminal(): void
    {
        $this->subscribe('professional');
        $gateways = app(GatewayManager::class);

        $this->assertFalse($gateways->isOnlineEnabled($this->complex->fresh()), 'بدون حساب تسویه باز بود.');

        foreach ([SettlementAccount::PENDING, SettlementAccount::REJECTED, SettlementAccount::SUSPENDED] as $status) {
            SettlementAccount::query()->delete();
            $this->enableSplit($this->complex, $status);
            $this->assertFalse($gateways->isOnlineEnabled($this->complex->fresh()), "حساب «{$status}» درگاه را باز کرد.");
        }

        SettlementAccount::query()->delete();
        $this->enableSplit($this->complex);
        config(['payment.split.terminal_id' => null]);
        $this->assertFalse($gateways->isOnlineEnabled($this->complex->fresh()), 'بدون ترمینال سکو باز بود.');
    }

    /* ── درخواستِ توکن ─────────────────────────────────────────────────── */

    /** `SettlementIbanInfo`: کلِ مبلغ (ریال) به شبای مدیر، `PurchaseId` ِ ۳۰ صفر؛ شبای مقصد روی خودِ پرداخت می‌نشیند */
    public function test_the_token_request_routes_the_whole_amount_to_the_managers_iban(): void
    {
        $this->subscribe('professional');
        $this->enableSplit($this->complex);
        Http::fake([self::TOKEN => Http::response(['status' => 1, 'token' => 'tok-split'])]);
        $bill = $this->bill(500000);

        $this->actingAs($this->resident)->post('/pay/'.$bill->id.'/online')->assertOk();

        $payment = Payment::withoutGlobalScopes()->sole();
        Http::assertSent(fn (HttpRequest $r) => $r->url() === self::TOKEN
            && $r['TerminalId'] === self::SPLIT_TERMINAL
            && $r['Amount'] === 5000000
            && GatewayReturns::owns($payment, (string) $r['ResNum'])
            && $r['RedirectUrl'] === url('/payment/callback')
            && $r['CellNumber'] === '9120007002'
            && $r['SettlementIbanInfo'] === [[
                'IBAN' => self::SPLIT_IBAN, 'Amount' => 5000000, 'PurchaseId' => SamanGateway::NON_GOVERNMENT_PURCHASE_ID,
            ]]);
        $this->assertSame(self::SPLIT_IBAN, $payment->settlement_iban);
        $this->assertSame('tok-split', $payment->ref_id);
    }

    /** خطای ۲۱ (محدودیت‌های مدلِ چندحسابی): پیامِ روشن، پرداخت ناموفق، قبض دست‌نخورده */
    public function test_a_refused_split_is_explained_and_nothing_is_charged(): void
    {
        $this->subscribe('professional');
        $this->enableSplit($this->complex);
        Http::fake([self::TOKEN => Http::response(['status' => -1, 'errorCode' => 21, 'errorDesc' => 'MultiSettlePolicyErrors'])]);
        $bill = $this->bill();

        $response = $this->actingAs($this->resident)->post('/pay/'.$bill->id.'/online');

        $response->assertRedirect();
        $this->assertStringContainsString(urlencode('تقسیم مبلغ'), (string) $response->headers->get('Location'));
        $this->assertSame(PaymentStatus::Failed, Payment::withoutGlobalScopes()->sole()->status);
        $this->assertSame(BillStatus::Unpaid, $bill->fresh()->status);
    }

    public function test_the_settlement_rows_always_sum_to_the_amount_and_never_exceed_nine(): void
    {
        $order = $this->onlinePayment($this->bill(100000));
        Http::fake([self::TOKEN => Http::response(['status' => 1, 'token' => 't'])]);

        (new SamanGateway(['terminal_id' => '9'], 'toman', [
            ['iban' => 'IR1', 'amount' => 3000],
            ['iban' => 'IR2', 'amount' => null],
        ]))->request($order);
        Http::assertSent(fn (HttpRequest $r) => array_column($r['SettlementIbanInfo'], 'Amount') === [30000, 970000]);

        $this->expectExceptionMessage('بیش از 9');
        (new SamanGateway(['terminal_id' => '9'], 'toman', array_fill(0, 10, ['iban' => 'IR1', 'amount' => null])))->request($order);
    }

    /* ── بازگشت و تأیید ───────────────────────────────────────────────── */

    /** `Status` ِ غیرِ ۲، `RefNum` ِ تهی، یا ترمینالِ دیگر: ناموفق، بی پرسیدن از بانک */
    public function test_a_failed_or_foreign_return_is_refused_without_asking_the_bank(): void
    {
        $this->subscribe('professional');
        $this->enableSplit($this->complex);
        Http::fake();

        foreach ([
            ['State' => 'CanceledByUser', 'Status' => '1', 'RefNum' => ''],
            ['State' => 'OK', 'Status' => '3', 'RefNum' => 'R-9'],
            ['State' => 'OK', 'Status' => '2', 'RefNum' => ''],
            ['State' => 'OK', 'Status' => '2', 'RefNum' => 'R-9', 'TerminalId' => '999'],
        ] as $i => $callback) {
            $payment = $this->onlinePayment($this->bill(period: '1405-0'.($i + 1)));
            $this->get('/payment/callback?'.http_build_query($callback + ['ResNum' => GatewayReturns::reservation($payment)]))
                ->assertRedirect('/my-bills?payment=failed');
            $this->assertSame(PaymentStatus::Failed, $payment->fresh()->status);
        }

        Http::assertNothingSent();
    }

    /** پرداختِ موفق: `RefNum` پیش از تأیید ذخیره، قبض خودکار تسویه — بی تأییدِ دستیِ مدیر */
    public function test_a_verified_split_payment_settles_the_bill_automatically(): void
    {
        $this->subscribe('advanced');
        $this->enableSplit($this->complex);
        Http::fake([self::VERIFY => Http::response($this->verified(5000000, 'R-OK'))]);
        $bill = $this->bill(500000);
        $payment = $this->onlinePayment($bill);

        $this->get('/payment/callback?'.http_build_query([
            'State' => 'OK', 'Status' => '2', 'RefNum' => 'R-OK', 'ResNum' => GatewayReturns::reservation($payment), 'TerminalId' => self::SPLIT_TERMINAL,
        ]))->assertRedirect('/my-bills?payment=success&tracking=R-OK');

        $this->assertSame(PaymentStatus::Success, $payment->fresh()->status);
        $this->assertSame('R-OK', $payment->fresh()->gateway_receipt);
        $this->assertSame(BillStatus::Paid, $bill->fresh()->status);
        Http::assertSent(fn (HttpRequest $r) => $r['TerminalNumber'] === (int) self::SPLIT_TERMINAL && $r['RefNum'] === 'R-OK');
    }

    /** حسابی که میانِ رفتن و بازگشت معلق شد: پولِ کسرشده باز هم تأیید و ثبت می‌شود */
    public function test_a_payment_in_flight_survives_a_suspended_account(): void
    {
        $this->subscribe('professional');
        $account = $this->enableSplit($this->complex);
        Http::fake([self::VERIFY => Http::response($this->verified(5000000, 'R-FLY'))]);
        $bill = $this->bill(500000);
        $payment = $this->onlinePayment($bill);

        $account->forceFill(['status' => SettlementAccount::SUSPENDED])->save();

        $this->get('/payment/callback?'.http_build_query(['State' => 'OK', 'RefNum' => 'R-FLY', 'ResNum' => GatewayReturns::reservation($payment)]))
            ->assertRedirect('/my-bills?payment=success&tracking=R-FLY');
        $this->assertSame(BillStatus::Paid, $bill->fresh()->status);
    }

    /* ── بازبینی (`payments:reconcile`) ───────────────────────────────── */

    /** پاسخِ تأیید نرسید ولی `RefNum` نگه داشته شد: بازبینی دوباره می‌پرسد و تسویه می‌کند */
    public function test_reconcile_settles_a_payment_whose_verify_answer_was_lost(): void
    {
        $this->subscribe('professional');
        $this->enableSplit($this->complex);
        Http::fake([self::VERIFY => Http::response($this->verified(5000000, 'R-LOST'))]);
        $bill = $this->bill(500000);
        $payment = $this->onlinePayment($bill, receipt: 'R-LOST');
        Payment::withoutGlobalScopes()->whereKey($payment->id)->update(['created_at' => now()->subMinutes(20), 'updated_at' => now()->subMinutes(20)]);

        $this->artisan('payments:reconcile')->assertSuccessful();

        $this->assertSame(PaymentStatus::Success, $payment->fresh()->status);
        $this->assertSame('R-LOST', $payment->fresh()->tracking_code);
        $this->assertSame(BillStatus::Paid, $bill->fresh()->status);
    }

    /**
     * بی `RefNum` (بازگشت هرگز نرسید): تا ۳۵ دقیقه نامعلوم و دست‌نخورده؛ پس از آن قطعاً بی‌پول — سامان تراکنشِ
     * تأییدنشده را ۳۰ دقیقه بعد خودش برمی‌گرداند (بندِ ۹).
     */
    public function test_reconcile_waits_for_the_banks_auto_reverse_before_failing_a_silent_payment(): void
    {
        $this->subscribe('professional');
        $this->enableSplit($this->complex);
        Http::fake();
        $payment = $this->onlinePayment($this->bill());

        Payment::withoutGlobalScopes()->whereKey($payment->id)->update(['created_at' => now()->subMinutes(20), 'updated_at' => now()->subMinutes(20)]);
        $this->artisan('payments:reconcile')->assertSuccessful();
        $this->assertSame(PaymentStatus::Pending, $payment->fresh()->status);

        Payment::withoutGlobalScopes()->whereKey($payment->id)->update(['created_at' => now()->subMinutes(40), 'updated_at' => now()->subMinutes(5)]);
        $this->artisan('payments:reconcile')->assertSuccessful();
        $this->assertSame(PaymentStatus::Pending, $payment->fresh()->status, 'کاربر با توکنِ تازه در صفحه‌ی بانک است.');

        Payment::withoutGlobalScopes()->whereKey($payment->id)->update(['updated_at' => now()->subMinutes(40)]);
        $this->artisan('payments:reconcile')->assertSuccessful();
        $this->assertSame(PaymentStatus::Failed, $payment->fresh()->status);
        Http::assertNothingSent();
    }

    /* ── حسابِ تسویه: مدیر و سوپر ادمین ───────────────────────────────── */

    public function test_iban_validation_checks_the_control_digits(): void
    {
        $this->assertTrue(Iban::valid(self::SPLIT_IBAN));
        $this->assertTrue(Iban::valid('ir82 0540 1026 8002 0817 9090 02'));
        $this->assertTrue(Iban::valid('۸۲۰۵۴۰۱۰۲۶۸۰۰۲۰۸۱۷۹۰۹۰۰۲'));
        $this->assertFalse(Iban::valid('IR820540102680020817909003'), 'رقم کنترل نادرست پذیرفته شد.');
        $this->assertFalse(Iban::valid('IR8205401026800208179090'));
        $this->assertSame('IR82 **** **** 9002', Iban::masked(self::SPLIT_IBAN));
    }

    /** مقصدِ پولِ ساکنان: تأییدِ دوباره، شبای معتبر، «در انتظار»، و گزارشِ ممیزیِ بی شبای کامل */
    public function test_the_manager_submits_the_account_for_review(): void
    {
        $payload = ['iban' => self::SPLIT_IBAN, 'holder_name' => 'مدیر مجتمع'];

        $this->actingAs($this->manager)->putJson('/api/v1/settlement-account', $payload)
            ->assertStatus(403)->assertJsonPath('code', 'auth.reauth_required');

        $this->actingAs($this->manager)->withConfirmedPassword()
            ->putJson('/api/v1/settlement-account', ['iban' => 'IR820540102680020817909003', 'holder_name' => 'مدیر مجتمع'])
            ->assertStatus(422)->assertJsonValidationErrors('iban');

        $this->actingAs($this->manager)->withConfirmedPassword()->putJson('/api/v1/settlement-account', $payload)
            ->assertOk()->assertJsonPath('account.status', SettlementAccount::PENDING);

        $audit = AuditLog::where('action', 'settlement.submitted')->sole();
        $this->assertStringNotContainsString(self::SPLIT_IBAN, json_encode($audit->properties, JSON_UNESCAPED_UNICODE) ?: '');

        $this->actingAs($this->manager)->getJson('/api/v1/settlement-account')
            ->assertOk()->assertJsonPath('account.iban', self::SPLIT_IBAN)->assertJsonPath('onlineBills.enabled', false);
    }

    public function test_only_the_complex_manager_can_touch_the_account(): void
    {
        $this->actingAs($this->resident)->getJson('/api/v1/settlement-account')->assertForbidden();
        $this->actingAs($this->resident)->withConfirmedPassword()
            ->putJson('/api/v1/settlement-account', ['iban' => self::SPLIT_IBAN, 'holder_name' => 'ساکن'])->assertForbidden();
        $this->actingAs($this->manager)->getJson('/api/v1/system/settlement-accounts')->assertForbidden();
        $this->assertSame(0, SettlementAccount::count());
    }

    /** چرخه‌ی سوپر ادمین: تأیید ← درگاه باز؛ تعلیق ← بسته؛ تغییرِ شبا ← دوباره «در انتظار» و بسته */
    public function test_the_super_admin_review_cycle_opens_and_closes_the_gateway(): void
    {
        config(['payment.split.terminal_id' => self::SPLIT_TERMINAL]);
        $this->subscribe('professional');
        $admin = User::create([
            'name' => 'مدیر سامانه', 'phone' => '09120007009', 'role' => UserRole::SuperAdmin,
            'password' => Hash::make('secret123'), 'is_active' => true,
        ]);
        $gateways = app(GatewayManager::class);

        $this->actingAs($this->manager)->withConfirmedPassword()
            ->putJson('/api/v1/settlement-account', ['iban' => self::SPLIT_IBAN, 'holder_name' => 'مدیر مجتمع'])->assertOk();
        $account = SettlementAccount::sole();

        $this->actingAs($admin)->postJson("/api/v1/system/settlement-accounts/{$account->id}/reject", [])
            ->assertStatus(422)->assertJsonValidationErrors('note');
        $this->actingAs($admin)->postJson("/api/v1/system/settlement-accounts/{$account->id}/approve")
            ->assertOk()->assertJsonPath('account.status', SettlementAccount::ACTIVE);
        $this->assertTrue($gateways->isOnlineEnabled($this->complex->fresh()));

        // دوباره تأییدِ همان حساب: وضعیت عوض شده
        $this->actingAs($admin)->postJson("/api/v1/system/settlement-accounts/{$account->id}/approve")->assertStatus(409);

        $this->actingAs($admin)->postJson("/api/v1/system/settlement-accounts/{$account->id}/suspend", ['note' => 'بررسی دوباره'])
            ->assertOk()->assertJsonPath('account.status', SettlementAccount::SUSPENDED);
        $this->assertFalse($gateways->isOnlineEnabled($this->complex->fresh()));

        $this->actingAs($admin)->postJson("/api/v1/system/settlement-accounts/{$account->id}/approve")->assertOk();
        $this->assertTrue($gateways->isOnlineEnabled($this->complex->fresh()));

        $this->actingAs($this->manager)->withConfirmedPassword()
            ->putJson('/api/v1/settlement-account', ['iban' => self::SPLIT_IBAN, 'holder_name' => 'صاحب جدید'])
            ->assertOk()->assertJsonPath('account.status', SettlementAccount::PENDING);
        $this->assertFalse($gateways->isOnlineEnabled($this->complex->fresh()), 'تغییر صاحب حساب درگاه را باز گذاشت.');

        $this->actingAs($admin)->getJson('/api/v1/system/settlement-accounts')
            ->assertOk()->assertJsonPath('data.0.complexName', 'مجتمع تسهیم')->assertJsonPath('data.0.status', SettlementAccount::PENDING);
        // تأیید، تعلیق، تأییدِ دوباره — تلاشِ ناموفق ثبت نمی‌شود
        $this->assertSame(3, AuditLog::where('action', 'like', 'settlement.%')->where('action', '!=', 'settlement.submitted')->count());
    }

    /**
     * 🔴 کارتِ کارت‌به‌کارت — تنها راهِ پرداخت پیش از تأییدِ تسهیم — با ذخیره‌ی تنظیمات پاک نمی‌شود.
     *
     * پاسخِ تنظیمات کارت را برنمی‌گرداند و فرم فیلدش را نداشت؛ ذخیره‌ی بی این کلیدها کارت را تهی می‌کرد.
     */
    public function test_saving_settings_never_wipes_the_card_details(): void
    {
        $payload = [
            'name' => 'مجتمع تسهیم', 'currency' => 'toman', 'payment_gateway' => 'none',
        ];

        $this->actingAs($this->manager)->withConfirmedPassword()->putJson('/api/v1/settings', $payload + [
            'card_number' => '6037-9911-2233-4455', 'card_holder' => 'مدیر مجتمع', 'card_bank' => 'ملی',
        ])->assertOk();

        // کلاینتِ قدیمی: بی کلیدهای کارت
        $this->actingAs($this->manager)->putJson('/api/v1/settings', array_merge($payload, ['name' => 'نام جدید']))->assertOk();

        $this->actingAs($this->manager)->getJson('/api/v1/settings')->assertOk()
            ->assertJsonPath('settings.card_number', '6037-9911-2233-4455')
            ->assertJsonPath('settings.card_holder', 'مدیر مجتمع')
            ->assertJsonPath('settings.name', 'نام جدید');
    }
}
