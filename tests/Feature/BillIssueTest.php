<?php

namespace Tests\Feature;

use App\Enums\BillStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\ResidentRelation;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Bill;
use App\Models\BillBatch;
use App\Models\BillEvent;
use App\Models\BillFile;
use App\Models\Complex;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\Unit;
use App\Models\UnitTenure;
use App\Models\User;
use App\Services\Charge\LatePenalty;
use App\Services\Finance\FinancialInvariants;
use App\Services\Finance\ResidentDebt;
use App\Services\Payment\PaymentService;
use App\Services\Units\TenureService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\IssuesBills;
use Tests\TestCase;

/**
 * «قبوض و شارژ» (۱۶/۸؛ سندِ «مدیر»، مالی ۱): صدور برای همه یا چند واحد با تقسیمِ خودکار، پرداخت‌کننده‌ی مالک یا مستأجر،
 * مهلت و جریمه، فایل، ویرایش و حذفِ کنترل‌شده با وضعیتِ پرداخت، و بازتابِ فوری در داشبوردِ واحد.
 */
class BillIssueTest extends TestCase
{
    use IssuesBills, RefreshDatabase;

    /** عضوِ بی‌واحدِ این آزمون فرمش را نوشته (۱۶/۵)؛ قفلِ واحد موضوعِ این فایل نیست */
    protected bool $membersDeclareUnits = true;

    private Complex $complex;

    private Unit $unit;

    private Unit $second;

    private User $manager;

    private User $owner;

    private User $tenant;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-07-01 08:00:00'));
        Storage::fake('local');

        $this->complex = Complex::factory()->create(['payment_gateway' => 'fake']);
        $this->manager = User::factory()->create(['complex_id' => $this->complex->id, 'role' => UserRole::ComplexAdmin, 'is_active' => true]);
        $this->unit = Unit::factory()->create(['complex_id' => $this->complex->id, 'unit_number' => '2', 'area' => 100]);
        $this->second = Unit::factory()->create(['complex_id' => $this->complex->id, 'unit_number' => '10', 'area' => 50]);
        $this->owner = $this->resident(UserRole::Owner, ResidentRelation::Owner);
        $this->tenant = $this->resident(UserRole::Tenant, ResidentRelation::Tenant);
    }

    /* ── صدور ───────────────────────────────────────────────────────────── */

    public function test_the_manager_writes_only_the_total_and_the_shares_reach_the_units(): void
    {
        $form = ['type' => 'water', 'split_method' => 'area', 'description' => 'قبض تیر'] + $this->billForm();

        $preview = $this->as($this->manager)->postJson('/api/v1/bill-batches/preview', $form)->assertOk();
        $this->assertSame([['2', 200000], ['10', 100000]], array_map(fn ($r) => [$r['unitNumber'], $r['amount']], $preview->json('rows')));
        $this->assertSame($this->tenant->name, $preview->json('rows.0.payer'));
        $this->assertSame(0, Bill::withoutGlobalScopes()->count(), 'پیش‌نمایش قبض ساخت.');

        $id = $this->as($this->manager)->postJson('/api/v1/bill-batches', $form)->assertCreated()->json('id');

        $card = $this->as($this->manager)->getJson('/api/v1/bill-batches')->assertOk()->json('items.0');
        $this->assertSame([$id, 'آب', 2, 0, 2], [$card['id'], $card['name'], $card['unitsCount'], $card['paidCount'], $card['unpaidCount']]);
        $this->assertEquals(300000, $card['totalAmount']);

        $mine = $this->as($this->tenant)->getJson('/api/v1/my-bills?state=open')->assertOk();
        $this->assertSame('آب', $mine->json('data.0.name'));
        $this->assertSame('قبض تیر', $mine->json('data.0.description'));
        $this->assertEquals(200000, $mine->json('totalDebt'));
        $this->assertSame('bill.issued', $this->tenant->notifications()->sole()->data['type']);
        $this->assertSame(1, AuditLog::where('action', 'bill.issued')->count());
    }

    public function test_several_bills_live_side_by_side_in_one_month(): void
    {
        $this->issueBatch($this->complex, ['type' => 'water']);
        $this->issueBatch($this->complex, ['type' => 'gas', 'all_units' => false, 'unit_ids' => [$this->unit->id]]);

        $this->assertSame(2, Bill::withoutGlobalScopes()->where('unit_id', $this->unit->id)->count());
        $this->assertSame(1, Bill::withoutGlobalScopes()->where('unit_id', $this->second->id)->count());
        $this->assertSame([], app(FinancialInvariants::class)->violations($this->complex->id));
    }

    public function test_the_form_is_checked_on_the_server(): void
    {
        foreach ([
            'type' => ['type' => 'rent'],
            'title' => ['type' => 'other'],
            'total_amount' => ['total_amount' => -5],
            'split_method' => ['split_method' => 'position'],
            'unit_ids' => ['all_units' => false, 'unit_ids' => []],
            'payer' => ['payer' => 'manager'],
            'due_date' => ['due_date' => now()->subDay()->toDateString()],
            'penalty_value' => ['penalty_type' => 'percent', 'penalty_value' => 101],
            'files.0' => ['files' => [UploadedFile::fake()->create('x.exe', 10, 'application/x-msdownload')]],
        ] as $field => $bad) {
            $this->as($this->manager)->post('/api/v1/bill-batches', $bad + $this->billForm(), ['Accept' => 'application/json'])
                ->assertStatus(422)->assertJsonValidationErrors($field);
        }
        $this->assertSame(0, BillBatch::withoutGlobalScopes()->count());
        $this->assertSame([], Storage::disk('local')->allFiles('bills'));
    }

    public function test_a_double_click_issues_one_bill(): void
    {
        $this->as($this->manager)->postJson('/api/v1/bill-batches', $this->billForm())->assertCreated();
        $this->as($this->manager)->postJson('/api/v1/bill-batches', $this->billForm())->assertStatus(409)->assertJsonPath('code', 'bill.repeated');

        $this->travel(1)->minutes();
        $this->as($this->manager)->postJson('/api/v1/bill-batches', $this->billForm())->assertCreated();
        $this->assertSame(2, BillBatch::withoutGlobalScopes()->count());
    }

    public function test_only_a_primary_manager_reaches_the_bills(): void
    {
        $batch = $this->issueBatch($this->complex);

        foreach ([['GET', ''], ['POST', ''], ['POST', '/preview'], ['GET', '/options'], ['GET', '/'.$batch->id], ['POST', '/'.$batch->id], ['DELETE', '/'.$batch->id], ['GET', '/'.$batch->id.'/bills']] as [$method, $path]) {
            $this->as($this->owner)->withConfirmedPassword()->json($method, '/api/v1/bill-batches'.$path, $this->billForm() + ['reason' => 'حمله'])->assertForbidden();
        }
        $this->assertFalse($batch->fresh()->isVoid());
    }

    /* ── پرداخت‌کننده ───────────────────────────────────────────────────── */

    public function test_a_bill_belongs_only_to_the_chosen_payer(): void
    {
        $water = $this->billOf($this->issueBatch($this->complex, ['type' => 'water', 'total_amount' => 200000]));
        $repair = $this->billOf($this->issueBatch($this->complex, ['type' => 'renovation', 'payer' => 'owner_first', 'total_amount' => 100000]));

        $this->assertSame([null, $this->tenant->id], [$water->owner_payer_id, $water->tenant_payer_id]);
        $this->assertSame([$this->owner->id, null], [$repair->owner_payer_id, $repair->tenant_payer_id]);
        $this->assertSame([0.0, 100000.0], [$water->dueFor($this->owner), $water->dueFor($this->tenant)]);

        $this->assertSame(['بازسازی و نوسازی'], array_column($this->as($this->owner)->getJson('/api/v1/my-bills')->json('data'), 'name'));
        $this->assertSame(['آب'], array_column($this->as($this->tenant)->getJson('/api/v1/my-bills')->json('data'), 'name'));
        $this->assertSame(50000.0, app(ResidentDebt::class)->total($this->owner));

        // مالک سهمِ مستأجر را نمی‌پردازد و مستأجر سهمِ مالک را
        $this->as($this->owner)->post("/api/v1/pay/{$water->id}/receipt", ['amount' => 5000, 'receipt' => UploadedFile::fake()->image('r.jpg')], ['Accept' => 'application/json'])
            ->assertStatus(422);
        $this->as($this->tenant)->post("/pay/{$repair->id}/online")->assertRedirectContains('error=');
        $this->assertSame(0, Payment::withoutGlobalScopes()->count());
    }

    /** «جزئیات ۲»، بندِ ۱۴: چهار پرداخت‌کننده روی چهار جورِ واحد */
    public function test_each_payer_choice_reaches_exactly_the_right_person(): void
    {
        $unit = fn (string $n): Unit => Unit::factory()->create(['complex_id' => $this->complex->id, 'unit_number' => $n]);
        [$ownerOnly, $tenantOnly, $empty] = [$unit('21'), $unit('22'), $unit('23')];
        $owner = $this->resident(UserRole::Owner, ResidentRelation::Owner, $ownerOnly);
        $tenant = $this->resident(UserRole::Tenant, ResidentRelation::Tenant, $tenantOnly);
        $payers = function (string $payer, Unit ...$units): array {
            $batch = $this->issueBatch($this->complex, ['payer' => $payer, 'all_units' => false, 'unit_ids' => array_map(fn (Unit $u) => $u->id, $units)]);

            return $batch->bills()->orderBy('unit_id')->get()->map(fn (Bill $b) => [$b->payer, $b->owner_payer_id ?? $b->tenant_payer_id])->all();
        };

        $this->assertSame([['owner', $this->owner->id], ['owner', $owner->id]], $payers('owner', $this->unit, $ownerOnly));
        $this->assertSame([['tenant', $this->tenant->id], ['tenant', $tenant->id]], $payers('tenant', $this->unit, $tenantOnly));
        $this->assertSame([['owner', $this->owner->id], ['owner', $owner->id], ['tenant', $tenant->id]], $payers('owner_first', $this->unit, $ownerOnly, $tenantOnly));
        $this->assertSame([['tenant', $this->tenant->id], ['owner', $owner->id], ['tenant', $tenant->id]], $payers('tenant_first', $this->unit, $ownerOnly, $tenantOnly));
        // واحدِ خالی در حالتِ «اول … بعد …» بی پرداخت‌کننده می‌ماند تا نخستین ساکنش
        $this->assertSame([[null, null]], $payers('tenant_first', $empty));

        // انتخابِ دقیق هیچ‌وقت گردنِ دیگری نمی‌افتد: صدور رد می‌شود و واحد نام برده می‌شود
        $count = Bill::withoutGlobalScopes()->count();
        foreach (['owner' => [$tenantOnly, '۲۲'], 'tenant' => [$ownerOnly, '۲۱']] as $payer => [$lacking, $number]) {
            $form = ['payer' => $payer, 'all_units' => false, 'unit_ids' => [$this->unit->id, $lacking->id]] + $this->billForm();
            foreach (['bill-batches/preview', 'bill-batches'] as $path) {
                $message = $this->as($this->manager)->postJson('/api/v1/'.$path, $form)->assertStatus(422)->json('errors.payer.0');
                $this->assertStringContainsString('ندارند: '.$number.'.', $message);
            }
        }
        $this->assertSame($count, Bill::withoutGlobalScopes()->count());
    }

    /** مبلغِ فرم ریال است و قبض به واحدِ پولِ مجتمع می‌نشیند؛ درخواستِ بی `amounts_in` همان معنای پیشین را دارد */
    public function test_amounts_written_in_rial_are_converted_exactly_once(): void
    {
        // مجتمعی که هنوز تبدیل نشده (بکاپِ قدیمی)
        $this->complex->forceFill(['currency' => 'toman'])->save();
        $form = ['total_amount' => 3_000_000, 'amounts_in' => 'rial', 'penalty_type' => 'fixed', 'penalty_value' => 50_000] + $this->billForm();
        $this->assertEquals(300_000, $this->as($this->manager)->postJson('/api/v1/bill-batches/preview', $form)->assertOk()->json('total'));
        $this->as($this->manager)->postJson('/api/v1/bill-batches', $form)->assertCreated();
        $batch = BillBatch::withoutGlobalScopes()->sole();
        $this->assertSame([300_000.0, 5_000.0], [(float) $batch->total_amount, (float) $batch->penalty_value]);
        $this->assertSame(10, $this->as($this->manager)->getJson('/api/v1/bill-batches/options')->assertOk()->json('rialRate'));

        $this->as($this->manager)->postJson('/api/v1/bill-batches', ['total_amount' => 3_000_005] + $form)->assertStatus(422)->assertJsonValidationErrors('total_amount');
        $shares = [$this->unit->id => 1_000_000, $this->second->id => 2_000_000];
        $this->as($this->manager)->postJson('/api/v1/bill-batches', ['split_method' => 'custom', 'shares' => $shares, 'type' => 'water'] + $form)->assertCreated();
        $this->assertEquals([100_000, 200_000], BillBatch::withoutGlobalScopes()->latest('id')->first()->bills()->orderBy('unit_id')->pluck('base_amount')->map(fn ($v) => (int) $v)->all());

        // مجتمعِ ریالی ضریب ندارد
        $this->complex->forceFill(['currency' => 'rial'])->save();
        $this->assertEquals(3_000_000, $this->as($this->manager)->postJson('/api/v1/bill-batches/preview', $form)->assertOk()->json('total'));
    }

    /** روشِ تقسیم عدد نمی‌سازد: واحدِ بی متراژ یا بی تعدادِ ساکن نام برده می‌شود */
    public function test_a_split_with_missing_unit_information_is_refused_by_name(): void
    {
        $this->second->forceFill(['area' => 0, 'residents_count' => 0])->save();
        foreach (['area' => 'متراژ', 'persons' => 'تعداد ساکنان'] as $method => $what) {
            $message = $this->as($this->manager)->postJson('/api/v1/bill-batches', ['split_method' => $method] + $this->billForm())->assertStatus(422)->json('errors.split_method.0');
            $this->assertStringContainsString($what.' این واحدها در «اطلاعات واحد» ثبت نشده است: ۱۰.', $message);
        }
        // واحدِ تازه هم تا کسی ننویسد «یک نفر» نیست
        $this->assertSame(0, (int) Unit::create(['complex_id' => $this->complex->id, 'unit_number' => '30'])->fresh()->residents_count);
    }

    public function test_a_new_tenant_never_inherits_the_previous_tenants_bill(): void
    {
        $old = $this->billOf($this->issueBatch($this->complex));
        $this->endTenure($this->tenant);
        $newcomer = $this->resident(UserRole::Tenant, ResidentRelation::Tenant);

        $this->assertSame($this->tenant->id, $old->fresh()->tenant_payer_id);
        $this->assertSame(0.0, $old->fresh()->dueFor($newcomer));
        $this->assertSame([], $this->as($newcomer)->getJson('/api/v1/my-bills')->json('data'));
        $this->assertSame($newcomer->id, $this->billOf($this->issueBatch($this->complex, ['type' => 'gas']))->tenant_payer_id);
    }

    /* ── جریمه ──────────────────────────────────────────────────────────── */

    public function test_a_daily_penalty_grows_once_per_day_and_missed_days_are_caught_up(): void
    {
        $bill = $this->billOf($this->issueBatch($this->complex, ['penalty_type' => 'percent_per_day', 'penalty_value' => 1]));
        $penalty = app(LatePenalty::class);

        $this->travelTo($bill->due_date->copy()->setTime(20, 0));
        $this->assertSame(0, $penalty->run(), 'روز آخر مهلت دیرکرد نیست.');

        $this->travel(3)->days();
        $penalty->run();
        $penalty->run();
        $this->assertEquals(4500, $bill->fresh()->penalty_amount);
        $this->assertEquals(154500, $bill->fresh()->total_amount);

        $this->travel(2)->days();
        $this->artisan('bills:penalize')->assertSuccessful();
        // جریمه از جریمه گرفته نمی‌شود: پنج روز × ۱٪ ِ ۱۵۰٬۰۰۰
        $this->assertEquals(7500, $bill->fresh()->penalty_amount);
        $this->assertSame([], app(FinancialInvariants::class)->violations($this->complex->id));
    }

    public function test_a_fixed_penalty_is_charged_once_and_not_while_a_receipt_waits_for_the_manager(): void
    {
        $bill = $this->billOf($this->issueBatch($this->complex, ['penalty_type' => 'fixed', 'penalty_value' => 20000]));
        $receipt = $this->receipt($bill, $this->tenant, 150000);
        $this->travelTo($bill->due_date->copy()->addDays(4));

        app(LatePenalty::class)->run();
        $this->assertEquals(0, $bill->fresh()->penalty_amount, 'تأخیر بررسی مدیر گردن ساکن افتاد.');

        $this->as($this->manager)->postJson("/api/v1/payments/{$receipt->id}/reject")->assertOk();
        app(LatePenalty::class)->run();
        $this->travel(5)->days();
        app(LatePenalty::class)->run();
        $this->assertEquals(20000, $bill->fresh()->penalty_amount);
        $this->assertSame(1, BillEvent::withoutGlobalScopes()->where('bill_id', $bill->id)->where('type', BillEvent::PENALIZED)->count());
    }

    /* ── ویرایش ─────────────────────────────────────────────────────────── */

    public function test_an_edit_reaches_the_units_at_once_with_its_history(): void
    {
        $batch = $this->issueBatch($this->complex);
        $bill = $this->billOf($batch);

        $this->as($this->manager)->postJson("/api/v1/bill-batches/{$batch->id}", ['total_amount' => 500000, 'due_date' => now()->addDays(20)->toDateString()] + $this->billForm())->assertOk();

        $this->assertEquals(250000, $this->as($this->tenant)->getJson('/api/v1/my-bills')->json('totalDebt'));
        $events = $this->as($this->manager)->getJson("/api/v1/bills/{$bill->id}")->assertOk()->json('events');
        $this->assertSame(['صدور', 'ویرایش'], array_column($events, 'label'));
        $this->assertEquals([150000, 250000], [$events[1]['oldTotal'], $events[1]['newTotal']]);
        $history = $this->as($this->manager)->getJson("/api/v1/bill-batches/{$batch->id}")->json('history');
        $this->assertStringContainsString('مبلغ کل: ۳۰۰,۰۰۰ ریال ← ۵۰۰,۰۰۰ ریال', $history[0]['details']);
        $this->assertSame($this->manager->name, $history[0]['by']);
    }

    public function test_editing_only_the_text_never_changes_anyones_share(): void
    {
        $batch = $this->issueBatch($this->complex, ['split_method' => 'area']);
        // متراژ و واحدِ تازه پس از صدور: شرح که عوض شود، سهمِ کسی عوض نمی‌شود
        $this->unit->update(['area' => 900]);
        Unit::factory()->create(['complex_id' => $this->complex->id, 'unit_number' => '11', 'area' => 10]);

        $this->as($this->manager)->postJson("/api/v1/bill-batches/{$batch->id}", ['split_method' => 'area', 'description' => 'اصلاح شرح'] + $this->billForm())->assertOk();

        $this->assertEquals([200000, 100000], $batch->bills()->orderBy('id')->pluck('total_amount')->map(fn ($v) => (int) $v)->all());
    }

    public function test_changing_units_adds_and_removes_shares(): void
    {
        $batch = $this->issueBatch($this->complex, ['all_units' => false, 'unit_ids' => [$this->unit->id]]);
        $first = $this->billOf($batch);

        $this->as($this->manager)->postJson("/api/v1/bill-batches/{$batch->id}", ['all_units' => false, 'unit_ids' => [$this->second->id]] + $this->billForm())->assertOk();

        $this->assertSame(BillStatus::Void, $first->fresh()->status);
        $this->assertSame([], $this->as($this->tenant)->getJson('/api/v1/my-bills')->json('data'));
        $this->assertSame([$this->second->id], $batch->activeBills()->pluck('unit_id')->all());
        $this->assertEquals(300000, $batch->activeBills()->sum('total_amount'));
        $this->assertSame([], app(FinancialInvariants::class)->violations($this->complex->id));
    }

    public function test_lowering_a_paid_share_needs_a_clear_yes_and_owes_the_difference_back(): void
    {
        $batch = $this->issueBatch($this->complex);
        $bill = $this->billOf($batch);
        $this->pay($bill, $this->tenant, 150000);
        $lower = ['total_amount' => 200000] + $this->billForm();

        $this->as($this->manager)->postJson("/api/v1/bill-batches/{$batch->id}", $lower)->assertStatus(409)->assertJsonPath('code', 'bill.payments_affected');
        $this->assertEquals(300000, $batch->fresh()->total_amount, 'ویرایش ردشده نیمه‌کاره ذخیره شد.');

        $this->as($this->manager)->postJson("/api/v1/bill-batches/{$batch->id}", $lower + ['acknowledge_payments' => true])->assertOk();
        $this->assertSame(BillStatus::Paid, $bill->fresh()->status);
        $this->assertEquals(100000, $bill->fresh()->paid_amount);
        $this->assertEquals(50000, Refund::withoutGlobalScopes()->where('user_id', $this->tenant->id)->sum('amount'));

        // و افزایش: قبضِ تسویه‌شده دوباره بدهکار می‌شود
        $this->as($this->manager)->postJson("/api/v1/bill-batches/{$batch->id}", ['total_amount' => 260000, 'acknowledge_payments' => true] + $this->billForm())->assertOk();
        $this->assertSame(BillStatus::Partial, $bill->fresh()->status);
        $this->assertNull($bill->fresh()->paid_at);
        $this->assertEquals(30000, $bill->fresh()->remaining());
        $this->assertSame([], app(FinancialInvariants::class)->violations($this->complex->id));
    }

    public function test_the_payer_is_locked_once_money_or_a_receipt_arrived(): void
    {
        $batch = $this->issueBatch($this->complex);
        $this->as($this->manager)->postJson("/api/v1/bill-batches/{$batch->id}", ['payer' => 'owner_first'] + $this->billForm())->assertOk();
        $bill = $this->billOf($batch);
        $this->assertSame([$this->owner->id, null], [$bill->owner_payer_id, $bill->tenant_payer_id]);

        $this->receipt($bill, $this->owner, 150000);
        $this->as($this->manager)->postJson("/api/v1/bill-batches/{$batch->id}", $this->billForm())->assertStatus(409)->assertJsonPath('code', 'bill.payer_locked');
        $this->assertSame($this->owner->id, $bill->fresh()->owner_payer_id);
    }

    public function test_a_longer_deadline_forgives_the_penalty_of_an_open_bill(): void
    {
        $form = ['penalty_type' => 'fixed', 'penalty_value' => 20000] + $this->billForm();
        $batch = $this->issueBatch($this->complex, $form);
        $this->travelTo($batch->due_date->copy()->addDays(2));
        app(LatePenalty::class)->run();
        $this->assertEquals(170000, $this->billOf($batch)->total_amount);

        $this->as($this->manager)->postJson("/api/v1/bill-batches/{$batch->id}", ['due_date' => now()->addDays(5)->toDateString()] + $form)->assertOk();
        $this->assertEquals([150000, 0], [(int) $this->billOf($batch)->total_amount, (int) $this->billOf($batch)->penalty_amount]);
    }

    /* ── حذف ────────────────────────────────────────────────────────────── */

    public function test_deleting_a_bill_clears_the_units_and_owes_back_what_was_paid(): void
    {
        $batch = $this->issueBatch($this->complex);
        $bill = $this->billOf($batch);
        $this->pay($bill, $this->tenant, 100000);
        $receipt = $this->receipt($bill, $this->tenant, 50000);

        $this->as($this->manager)->deleteJson("/api/v1/bill-batches/{$batch->id}", ['reason' => 'اشتباه بود'])->assertOk();
        $this->as($this->manager)->deleteJson("/api/v1/bill-batches/{$batch->id}", ['reason' => 'دوباره'])->assertStatus(409);
        $this->as($this->manager)->postJson("/api/v1/bill-batches/{$batch->id}", $this->billForm())->assertStatus(409);

        $fresh = $bill->fresh();
        $this->assertSame([BillStatus::Void, 0.0, 150000.0], [$fresh->status, (float) $fresh->total_amount, (float) $fresh->void_total]);
        $this->assertEquals(100000, Refund::withoutGlobalScopes()->where('user_id', $this->tenant->id)->sum('amount'));
        $this->assertSame(PaymentStatus::Rejected, $receipt->fresh()->status);
        $this->assertSame([], $this->as($this->tenant)->getJson('/api/v1/my-bills')->json('data'));
        $this->assertSame([], $this->as($this->manager)->getJson('/api/v1/bill-batches')->json('items'));
        // در تاریخچه می‌ماند، با مبلغ و دلیل
        $removed = $this->as($this->manager)->getJson('/api/v1/bill-batches?with_removed=1')->json('items.0');
        $this->assertTrue($removed['isVoid']);
        $this->assertEquals([300000, 'اشتباه بود', $this->manager->name, 2], [$removed['totalAmount'], $removed['removed']['reason'], $removed['removed']['by'], $removed['removed']['unitsCount']]);
        $this->assertEquals([150000, 150000], array_column($this->as($this->manager)->getJson("/api/v1/bill-batches/{$batch->id}")->json('batch.units'), 'amount'));
        // سابقه می‌ماند: ردیف‌ها، پرداخت و رویدادها
        $this->assertSame(2, Bill::withoutGlobalScopes()->count());
        $this->assertSame(1, Payment::withoutGlobalScopes()->where('status', 'success')->count());
        $this->assertSame([], app(FinancialInvariants::class)->violations($this->complex->id));
    }

    public function test_one_units_share_can_be_deleted_and_an_edit_never_brings_it_back(): void
    {
        $batch = $this->issueBatch($this->complex);
        $bill = $this->billOf($batch);

        $this->as($this->manager)->withConfirmedPassword()->postJson("/api/v1/bills/{$bill->id}/void", ['reason' => 'واحد خالی بود'])->assertOk();
        $this->as($this->manager)->withConfirmedPassword()->postJson("/api/v1/bills/{$bill->id}/void", ['reason' => 'دوباره'])->assertStatus(409);
        $this->assertFalse($batch->fresh()->isVoid());
        $this->assertFalse($batch->fresh()->all_units);

        $last = $batch->activeBills()->sole();
        $this->as($this->manager)->withConfirmedPassword()->postJson("/api/v1/bills/{$last->id}/void", ['reason' => 'آخرین سهم'])->assertOk();
        $this->assertTrue($batch->fresh()->isVoid(), 'قبض بدون سهم باز ماند.');
    }

    /** «جزئیات ۲»، بندهای ۱۳ و ۱۴: نه رمز، نه دلیلِ اجباری */
    public function test_deleting_asks_for_neither_a_password_nor_a_reason(): void
    {
        $batch = $this->issueBatch($this->complex);

        $this->as($this->manager)->deleteJson("/api/v1/bill-batches/{$batch->id}", ['reason' => '  '])->assertOk();
        $this->assertTrue($batch->fresh()->isVoid());
        $this->assertNull($batch->fresh()->void_reason);
        $this->as($this->owner)->deleteJson('/api/v1/bill-batches/'.$this->issueBatch($this->complex, ['type' => 'water'])->id)->assertForbidden();
    }

    /* ── فایل ───────────────────────────────────────────────────────────── */

    public function test_bill_images_are_private_to_the_manager_and_the_billed_people(): void
    {
        $this->as($this->manager)->post('/api/v1/bill-batches', ['files' => [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.png')], 'all_units' => 0, 'unit_ids' => [$this->unit->id]] + $this->billForm(), ['Accept' => 'application/json'])
            ->assertCreated();
        $file = BillFile::withoutGlobalScopes()->orderBy('id')->firstOrFail();
        $this->assertSame(2, BillFile::withoutGlobalScopes()->count());

        $this->as($this->tenant)->get("/api/v1/bill-files/{$file->id}")->assertOk();
        $this->as($this->manager)->get("/api/v1/bill-files/{$file->id}")->assertOk();

        $neighbour = $this->resident(UserRole::Owner, ResidentRelation::Owner, $this->second);
        $this->as($neighbour)->get("/api/v1/bill-files/{$file->id}")->assertForbidden();
        $this->as($neighbour)->deleteJson("/api/v1/bill-files/{$file->id}")->assertForbidden();

        $outsider = User::factory()->create(['complex_id' => Complex::factory()->create()->id, 'role' => UserRole::ComplexAdmin, 'is_active' => true]);
        $this->as($outsider)->get("/api/v1/bill-files/{$file->id}")->assertNotFound();

        $this->as($this->manager)->deleteJson("/api/v1/bill-files/{$file->id}")->assertOk();
        Storage::disk('local')->assertMissing($file->path);
    }

    public function test_office_files_are_accepted_by_content_and_a_disguised_file_is_not(): void
    {
        $send = fn (UploadedFile ...$files) => $this->as($this->manager)->post('/api/v1/bill-batches', ['files' => $files, 'type' => ['water', 'gas', 'charge'][count($files) % 3]] + $this->billForm(), ['Accept' => 'application/json']);
        $zip = "PK\x03\x04".str_repeat("\0", 60);
        $ole = "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1".str_repeat("\0", 600);

        $send(
            UploadedFile::fake()->createWithContent('a.docx', $zip), UploadedFile::fake()->createWithContent('b.xlsx', $zip),
            UploadedFile::fake()->createWithContent('c.pptx', $zip), UploadedFile::fake()->createWithContent('d.ppt', $ole),
        )->assertCreated();
        $file = BillFile::withoutGlobalScopes()->orderBy('id')->firstOrFail();
        $this->assertStringEndsWith('.docx', $file->path);
        $this->assertStringContainsString('attachment', (string) $this->as($this->manager)->get("/api/v1/bill-files/{$file->id}")->assertOk()->headers->get('Content-Disposition'));

        $send(UploadedFile::fake()->createWithContent('x.docx', '<html><script>alert(1)</script></html>'))->assertStatus(422);
        $send(UploadedFile::fake()->createWithContent('x.php', $zip))->assertStatus(422);
        $send(...array_map(fn (int $i) => UploadedFile::fake()->image("{$i}.jpg"), range(1, 6)))->assertStatus(422)->assertJsonValidationErrors('files');
    }

    public function test_a_refused_bill_leaves_no_file_behind(): void
    {
        $this->unit->update(['area' => 0]);

        $this->as($this->manager)->post('/api/v1/bill-batches', ['split_method' => 'area', 'files' => [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.jpg')]] + $this->billForm(), ['Accept' => 'application/json'])
            ->assertStatus(422);

        $this->assertSame([], Storage::disk('local')->allFiles('bills'));
    }

    /* ── کمکی ───────────────────────────────────────────────────────────── */

    private function billOf(BillBatch $batch, ?Unit $unit = null): Bill
    {
        return Bill::withoutGlobalScopes()->where('batch_id', $batch->id)->where('unit_id', ($unit ?? $this->unit)->id)->firstOrFail();
    }

    private function receipt(Bill $bill, User $payer, int $amount): Payment
    {
        return Payment::withoutGlobalScopes()->create([
            'complex_id' => $this->complex->id, 'unit_id' => $bill->unit_id, 'bill_id' => $bill->id, 'user_id' => $payer->id, 'amount' => $amount,
            'method' => PaymentMethod::Receipt, 'status' => PaymentStatus::Pending, 'period' => $bill->period, 'receipt_path' => 'receipts/r.jpg',
        ]);
    }

    private function pay(Bill $bill, User $payer, float $amount): void
    {
        app(PaymentService::class)->settle(Payment::withoutGlobalScopes()->create([
            'complex_id' => $this->complex->id, 'unit_id' => $bill->unit_id, 'bill_id' => $bill->id, 'user_id' => $payer->id,
            'amount' => $amount, 'method' => PaymentMethod::Online, 'status' => PaymentStatus::Pending, 'period' => $bill->period,
        ]));
    }

    private function resident(UserRole $role, ResidentRelation $relation, ?Unit $unit = null): User
    {
        $user = User::factory()->create(['complex_id' => $this->complex->id, 'role' => $role, 'is_active' => true]);
        app(TenureService::class)->open($unit ?? $this->unit, $user, $relation, 100, now()->subYear());

        return $user;
    }

    private function endTenure(User $user): void
    {
        app(TenureService::class)->close(UnitTenure::withoutGlobalScopes()->where('user_id', $user->id)->where('is_current', true)->firstOrFail(), now());
    }

    private function as(User $user): static
    {
        $this->flushSession();

        return $this->actingAs(User::withoutGlobalScopes()->findOrFail($user->id));
    }
}
