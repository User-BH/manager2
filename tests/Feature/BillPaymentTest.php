<?php

namespace Tests\Feature;

use App\Enums\BillStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\PlanTier;
use App\Enums\ResidentRelation;
use App\Enums\UserRole;
use App\Models\Bill;
use App\Models\Complex;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\Unit;
use App\Models\User;
use App\Notifications\PaymentArrivedNotification;
use App\Notifications\PaymentReviewedNotification;
use App\Services\Finance\FinancialInvariants;
use App\Services\Payment\PaymentService;
use App\Services\Units\TenureService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\Concerns\IssuesBills;
use Tests\Concerns\TestPlans;
use Tests\TestCase;

/**
 * پرداخت، بررسی، تاریخچه و گزارشِ قبض‌ها (۱۶/۸؛ سندِ «مدیر»، مالی ۲ و ۳ و سندِ «واحد»، مالی ۱ و ۲).
 */
class BillPaymentTest extends TestCase
{
    use IssuesBills, RefreshDatabase;

    /** عضوِ بی‌واحدِ این آزمون فرمش را نوشته (۱۶/۵)؛ قفلِ واحد موضوعِ این فایل نیست */
    protected bool $membersDeclareUnits = true;

    private Complex $complex;

    private Unit $unit;

    private User $manager;

    private User $tenant;

    private User $neighbour;

    protected function setUp(): void
    {
        parent::setUp();
        // ۱۰ تیر ۱۴۰۵، ۱۱:۳۰ به وقتِ تهران
        $this->travelTo(CarbonImmutable::parse('2026-07-01 08:00:00'));
        Storage::fake('local');

        $this->complex = Complex::factory()->create(['payment_gateway' => 'fake']);
        TestPlans::subscribe($this->complex, PlanTier::Professional);
        $this->manager = User::factory()->create(['complex_id' => $this->complex->id, 'role' => UserRole::ComplexAdmin, 'is_active' => true]);
        $this->unit = Unit::factory()->create(['complex_id' => $this->complex->id, 'unit_number' => '1']);
        $this->tenant = $this->tenantOf($this->unit, 'مستأجر یک');
        $this->neighbour = $this->tenantOf(Unit::factory()->create(['complex_id' => $this->complex->id, 'unit_number' => '2']), 'مستأجر دو');
    }

    /* ── پرداختِ یکی، چند یا همه ────────────────────────────────────────── */

    public function test_several_bills_are_paid_with_one_bank_transaction(): void
    {
        $bills = [$this->billFor('water', 100000), $this->billFor('gas', 60000), $this->billFor('charge', 40000)];

        $this->as($this->tenant)->post('/pay/online', ['bill_ids' => [$bills[0]->id, $bills[1]->id]])->assertRedirect();
        $payment = Payment::withoutGlobalScopes()->sole();
        $this->assertSame([80000.0, null], [(float) $payment->amount, $payment->bill_id]);

        // دکمه‌ی دوم تراکنشِ دوم نمی‌سازد
        $this->as($this->tenant)->post('/pay/online', ['bill_ids' => [$bills[1]->id, $bills[0]->id]])->assertRedirect();
        $this->assertSame(1, Payment::withoutGlobalScopes()->count());

        app(PaymentService::class)->settle($payment);
        $this->assertSame([BillStatus::Paid, BillStatus::Paid, BillStatus::Unpaid], array_map(fn (Bill $b) => $b->fresh()->status, $bills));
        $this->assertSame([], app(FinancialInvariants::class)->violations($this->complex->id));

        $row = $this->as($this->tenant)->getJson('/api/v1/my-payments')->assertOk()->json('items.0');
        $this->assertSame(['آب', 'گاز'], $row['billNames']);
        $this->assertSame('۱۴۰۵/۰۴/۱۰ ۱۱:۳۰', $row['at']);
    }

    public function test_a_bill_settled_meanwhile_turns_into_a_refund_not_a_lost_payment(): void
    {
        $bills = [$this->billFor('water', 100000), $this->billFor('gas', 60000)];
        $this->as($this->tenant)->post('/pay/online', ['bill_ids' => [$bills[0]->id, $bills[1]->id]])->assertRedirect();
        $online = Payment::withoutGlobalScopes()->sole();

        // پیش از بازگشت از بانک، رسیدِ همان قبضِ آب تأیید شد
        app(PaymentService::class)->settle($this->receiptFor($bills[0], 50000));
        app(PaymentService::class)->settle($online);

        $this->assertSame([50000.0, 30000.0], array_map(fn (Bill $b) => (float) $b->fresh()->paid_amount, $bills));
        $this->assertEquals(50000, Refund::withoutGlobalScopes()->where('user_id', $this->tenant->id)->sum('amount'));
        $this->assertSame([], app(FinancialInvariants::class)->violations($this->complex->id));
    }

    public function test_someone_elses_bill_in_the_list_stops_the_whole_payment(): void
    {
        $mine = $this->billFor('water', 100000);
        $theirs = Bill::withoutGlobalScopes()->where('batch_id', $mine->batch_id)->where('id', '!=', $mine->id)->sole();

        $this->as($this->tenant)->post('/pay/online', ['bill_ids' => [$mine->id, $theirs->id]])->assertForbidden();
        $this->as($this->tenant)->post('/pay/online', ['bill_ids' => [$mine->id, 999999]])->assertNotFound();
        $this->as($this->tenant)->postJson('/pay/online', ['bill_ids' => []])->assertStatus(422);
        $this->assertSame(0, Payment::withoutGlobalScopes()->count());
    }

    /* ── بررسیِ مدیر ────────────────────────────────────────────────────── */

    public function test_an_approved_receipt_moves_the_person_to_the_paid_table(): void
    {
        $bill = $this->billFor('water', 100000);
        $this->as($this->tenant)->post("/api/v1/pay/{$bill->id}/receipt", ['amount' => 50000, 'receipt' => UploadedFile::fake()->image('r.jpg')], ['Accept' => 'application/json'])->assertSuccessful();

        $unpaid = $this->as($this->manager)->getJson("/api/v1/bill-batches/{$bill->batch_id}/bills?state=unpaid")->assertOk();
        $this->assertSame(['واحد 1', 'واحد 2'], array_column($unpaid->json('items'), 'unitLabel'));
        $this->assertSame([true, false], array_column($unpaid->json('items'), 'receiptWaiting'));

        $payment = Payment::withoutGlobalScopes()->sole();
        $detail = $this->as($this->manager)->getJson("/api/v1/bills/{$bill->id}")->assertOk();
        $this->assertSame($payment->id, $detail->json('payments.0.id'));
        $this->as($this->manager)->postJson("/api/v1/payments/{$payment->id}/approve")->assertOk();
        $this->as($this->manager)->postJson("/api/v1/payments/{$payment->id}/approve")->assertStatus(422);

        $this->assertSame(['واحد 2'], array_column($this->as($this->manager)->getJson("/api/v1/bill-batches/{$bill->batch_id}/bills?state=unpaid")->json('items'), 'unitLabel'));
        $this->assertSame(['واحد 1'], array_column($this->as($this->manager)->getJson("/api/v1/bill-batches/{$bill->batch_id}/bills?state=paid")->json('items'), 'unitLabel'));
        $card = $this->as($this->manager)->getJson('/api/v1/bill-batches')->json('items.0');
        $this->assertSame([1, 1], [$card['paidCount'], $card['unpaidCount']]);
    }

    public function test_the_history_lists_payments_of_a_month_or_a_day_by_the_payment_time(): void
    {
        $water = $this->billFor('water', 100000);
        app(PaymentService::class)->settle($this->receiptFor($water, 20000));
        $this->travelTo(CarbonImmutable::parse('2026-07-01 21:00:00')); // ۱۱ تیر، ۰۰:۳۰ ِ تهران
        app(PaymentService::class)->settle($this->receiptFor($water, 30000));

        $month = $this->as($this->manager)->getJson('/api/v1/payments/history?period=1405-04')->assertOk();
        $this->assertSame([2, 50000.0], [$month->json('meta.total'), (float) $month->json('totalAmount')]);
        $this->assertSame(['آب'], $month->json('items.0.billNames'));
        $this->assertSame('۱۴۰۵/۰۴/۱۱ ۰۰:۳۰', $month->json('items.0.paidAt'));

        $this->assertEquals(20000, $this->as($this->manager)->getJson('/api/v1/payments/history?period=1405-04&day=10')->json('totalAmount'));
        $this->assertEquals(30000, $this->as($this->manager)->getJson('/api/v1/payments/history?period=1405-04&day=11')->json('totalAmount'));
        $this->assertSame([], $this->as($this->manager)->getJson('/api/v1/payments/history?period=1405-03')->json('items'));
        $this->as($this->manager)->getJson('/api/v1/payments/history?period=1405-13')->assertStatus(422);
        $this->as($this->tenant)->getJson('/api/v1/payments/history')->assertForbidden();
    }

    public function test_no_one_can_erase_a_payment(): void
    {
        $payment = $this->receiptFor($this->billFor('water', 100000), 50000);

        foreach ([$this->manager, $this->tenant] as $user) {
            foreach (["/api/v1/payments/{$payment->id}", "/api/v1/my-payments/{$payment->id}"] as $path) {
                $this->assertContains($this->as($user)->deleteJson($path)->status(), [404, 405]);
            }
        }
        $this->assertNotNull($payment->fresh());
    }

    public function test_each_unit_sees_only_its_own_payments_and_receipts(): void
    {
        $bill = $this->billFor('water', 100000);
        $payment = $this->receiptFor($bill, 50000);
        Storage::disk('local')->put($payment->receipt_path, 'x');

        $this->as($this->tenant)->get("/api/v1/my-payments/{$payment->id}/receipt")->assertOk();
        $this->as($this->neighbour)->get("/api/v1/my-payments/{$payment->id}/receipt")->assertForbidden();
        $this->assertSame([], $this->as($this->neighbour)->getJson('/api/v1/my-payments')->json('items'));
    }

    /** «جزئیات ۲»، بندهای ۱۵ و ۱۶: تا پنج فایل؛ مدیر خبر می‌شود؛ قبض تا تأیید باز می‌ماند */
    public function test_a_receipt_with_several_files_reaches_the_manager_and_the_bill_stays_open_until_approval(): void
    {
        $bill = $this->billFor('water', 100000);
        $share = (int) $bill->total_amount;
        $files = [UploadedFile::fake()->image('r.jpg'), UploadedFile::fake()->createWithContent('جزئیات.xlsx', "PK\x03\x04".str_repeat("\0", 60))];
        $url = "/api/v1/pay/{$bill->id}/receipt";
        $this->as($this->tenant)->post($url, ['amount' => $share, 'receipts' => array_map(fn (int $i) => UploadedFile::fake()->image("{$i}.jpg"), range(1, 6))], ['Accept' => 'application/json'])->assertStatus(422);
        $this->as($this->tenant)->post($url, ['amount' => $share], ['Accept' => 'application/json'])->assertStatus(422)->assertJsonValidationErrors('receipts');
        $this->as($this->tenant)->post($url, ['amount' => $share, 'receipts' => $files], ['Accept' => 'application/json'])->assertCreated();
        $this->assertCount(2, Storage::disk('local')->allFiles('receipts'));

        $notice = $this->manager->notifications()->where('type', PaymentArrivedNotification::class)->sole()->data;
        $this->assertSame(['payment.receipt', 'واحد ۱ رسید واریز فرستاد'], [$notice['type'], $notice['title']]);
        $this->assertSame("/payments/{$bill->batch_id}/bills/{$bill->id}", $notice['operationUrl']);
        $this->assertSame(0, $this->neighbour->notifications()->where('type', PaymentArrivedNotification::class)->count());

        $this->assertSame([[$bill->id, true]], collect($this->as($this->tenant)->getJson('/api/v1/my-bills?state=open')->json('data'))->map(fn (array $b) => [$b['id'], $b['receiptWaiting']])->all());
        $sent = $this->as($this->manager)->getJson("/api/v1/bills/{$bill->id}")->json('payments.0.receiptFiles');
        $this->assertSame([['r.jpg', true], ['جزئیات.xlsx', false]], array_map(fn (array $f) => [$f['name'], $f['isImage']], $sent));

        $second = $sent[1]['url'];
        $this->as($this->manager)->get($second)->assertOk();
        $this->as($this->tenant)->get($second)->assertOk();
        $this->as($this->neighbour)->get($second)->assertForbidden();

        $this->as($this->manager)->postJson('/api/v1/payments/'.Payment::withoutGlobalScopes()->sole()->id.'/approve')->assertOk();
        $this->assertSame([], $this->as($this->tenant)->getJson('/api/v1/my-bills?state=open')->json('data'));
        $this->assertSame('paid', $bill->fresh()->status->value);
    }

    public function test_the_manager_hears_of_an_online_payment_once(): void
    {
        $bill = $this->billFor('water', 100000);
        $payment = Payment::withoutGlobalScopes()->create([
            'complex_id' => $bill->complex_id, 'unit_id' => $bill->unit_id, 'bill_id' => $bill->id, 'user_id' => $this->tenant->id,
            'amount' => $bill->total_amount, 'method' => 'online', 'status' => 'pending', 'period' => $bill->period,
        ]);
        app(PaymentService::class)->completeOnline($payment, 'TRK-1');
        app(PaymentService::class)->completeOnline($payment, 'TRK-1');

        $notice = $this->manager->notifications()->where('type', PaymentArrivedNotification::class)->sole()->data;
        $this->assertSame(['payment.online', 'واحد ۱ از درگاه پرداخت کرد'], [$notice['type'], $notice['title']]);
        $this->assertSame('پرداخت شما ثبت شد', $this->tenant->notifications()->where('type', PaymentReviewedNotification::class)->sole()->data['title']);
    }

    /* ── گزارش ──────────────────────────────────────────────────────────── */

    public function test_the_manager_report_has_every_share_with_its_payment_time_and_the_unit_report_only_its_own(): void
    {
        $water = $this->billFor('water', 100000);
        $this->billFor('gas', 60000);
        app(PaymentService::class)->settle($this->receiptFor($water, 50000));

        $report = $this->as($this->manager)->getJson('/api/v1/reports/bills?from=1405-04&to=1405-04')->assertOk();
        $this->assertEquals(['count' => 4, 'billed' => 160000, 'paid' => 50000, 'remaining' => 110000, 'penalty' => 0], $report->json('totals'));
        $paid = collect($report->json('rows'))->firstWhere('id', $water->id);
        $this->assertSame(['آب', '1', 'مستأجر یک', '۱۴۰۵/۰۴/۱۰ ۱۱:۳۰'], [$paid['name'], $paid['unit'], $paid['payer'], $paid['paidAt']]);
        $this->assertEquals([['label' => 'واحد 1', 'total' => 80000, 'paid' => 50000], ['label' => 'واحد 2', 'total' => 80000, 'paid' => 0]], $report->json('units'));
        $this->assertSame(1, $this->as($this->manager)->getJson('/api/v1/reports/bills?state=paid')->json('totals.count'));

        $mine = $this->as($this->neighbour)->getJson('/api/v1/my-reports/bills')->assertOk();
        $this->assertSame(['2'], array_values(array_unique(array_column($mine->json('rows'), 'unit'))));
        $this->assertStringNotContainsString('مستأجر یک', (string) json_encode($mine->json(), JSON_UNESCAPED_UNICODE));
        $this->as($this->tenant)->getJson('/api/v1/reports/bills')->assertForbidden();
    }

    public function test_the_files_carry_charts_and_neutralise_formulas(): void
    {
        $this->billFor('other', 100000, ['title' => '=HYPERLINK("http://evil")']);

        $pdf = $this->as($this->manager)->get('/reports/bills.pdf')->assertOk();
        $this->assertStringStartsWith('%PDF', (string) $pdf->getContent());

        $file = $this->as($this->manager)->get('/reports/bills.xlsx')->assertOk()->baseResponse->getFile()->getPathname();
        $reader = IOFactory::createReader('Xlsx');
        $reader->setIncludeCharts(true);
        $book = $reader->load($file);
        $this->assertSame(['سهم واحدها', 'جمع قبض‌ها', 'جزئیات'], $book->getSheetNames());
        $this->assertSame(1, $book->getSheet(0)->getChartCount());
        $this->assertSame("'=HYPERLINK(\"http://evil\")", $book->getSheet(2)->getCell('A4')->getValue());

        $this->as($this->tenant)->get('/my-reports/bills.pdf')->assertOk();
        $this->as($this->tenant)->get('/my-reports/bills.xlsx')->assertOk();
        $this->as($this->tenant)->get('/reports/bills.pdf')->assertForbidden();
        $this->as($this->manager)->get('/my-reports/bills.pdf')->assertForbidden();
    }

    public function test_an_empty_or_too_long_range_is_answered_clearly(): void
    {
        $this->as($this->manager)->get('/reports/bills.pdf?from=1404-01')->assertOk();
        $this->as($this->manager)->get('/reports/bills.xlsx?from=1404-01')->assertOk();
        $this->as($this->manager)->getJson('/api/v1/reports/bills?from=1402-01&to=1405-04')->assertStatus(422);
        $this->as($this->manager)->getJson('/api/v1/reports/bills?from=1405-04&to=1405-01')->assertStatus(422);
    }

    /* ── کمکی ───────────────────────────────────────────────────────────── */

    /** @param  array<string, mixed>  $extra */
    private function billFor(string $type, int $total, array $extra = []): Bill
    {
        return Bill::withoutGlobalScopes()->where('batch_id', $this->issueBatch($this->complex, ['type' => $type, 'total_amount' => $total] + $extra)->id)
            ->where('unit_id', $this->unit->id)->firstOrFail();
    }

    private function receiptFor(Bill $bill, int $amount): Payment
    {
        return Payment::withoutGlobalScopes()->create([
            'complex_id' => $this->complex->id, 'unit_id' => $bill->unit_id, 'bill_id' => $bill->id, 'user_id' => $this->tenant->id, 'amount' => $amount,
            'method' => PaymentMethod::Receipt, 'status' => PaymentStatus::Pending, 'period' => $bill->period, 'receipt_path' => 'receipts/r.jpg',
        ]);
    }

    private function tenantOf(Unit $unit, string $name): User
    {
        $user = User::factory()->create(['complex_id' => $this->complex->id, 'role' => UserRole::Tenant, 'is_active' => true, 'name' => $name]);
        app(TenureService::class)->open($unit, $user, ResidentRelation::Tenant, 100, now()->subYear());

        return $user;
    }

    private function as(User $user): static
    {
        $this->flushSession();

        return $this->actingAs(User::withoutGlobalScopes()->findOrFail($user->id));
    }
}
