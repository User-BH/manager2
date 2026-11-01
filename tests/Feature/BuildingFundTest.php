<?php

namespace Tests\Feature;

use App\Enums\ManagerPermission;
use App\Enums\PlanTier;
use App\Enums\ResidentRelation;
use App\Enums\UserRole;
use App\Exports\ReportExport;
use App\Models\AuditLog;
use App\Models\Complex;
use App\Models\ComplexMembership;
use App\Models\Expense;
use App\Models\FundEntry;
use App\Models\Income;
use App\Models\Payment;
use App\Models\Unit;
use App\Models\User;
use App\Services\Account\MembershipLedger;
use App\Services\Finance\FundLedger;
use App\Services\ReportService;
use App\Services\Units\TenureService;
use App\Support\Jalali;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\TestPlans;
use Tests\TestCase;

/**
 * صندوقِ ساختمان، ابطال به‌جای حذف، سیاستِ نمایش به ساکنان و مرکزِ گزارش (۱۴/۳؛ سندِ مدیر ۱۳، ۱۴.۴، ۱۵.۲ و ۱۷).
 */
class BuildingFundTest extends TestCase
{
    use RefreshDatabase;

    private Complex $complex;

    private User $primary;

    private User $sub;

    private Unit $unit;

    protected function setUp(): void
    {
        parent::setUp();

        $this->complex = Complex::factory()->create();
        TestPlans::subscribe($this->complex, PlanTier::Advanced);
        $this->primary = User::factory()->create(['complex_id' => $this->complex->id, 'role' => UserRole::ComplexAdmin, 'is_active' => true, 'phone' => '09120000001']);
        $invited = User::factory()->create(['complex_id' => null, 'role' => UserRole::Owner, 'is_active' => true, 'phone' => '09120000002']);
        app(MembershipLedger::class)->start($invited, $this->complex, UserRole::ComplexAdmin, ComplexMembership::SOURCE_INVITATION);
        $this->sub = $invited->fresh();
        $this->unit = Unit::factory()->create(['complex_id' => $this->complex->id, 'unit_number' => '5']);
    }

    /* ── دفترِ صندوق ───────────────────────────────────────────────────── */

    public function test_the_balance_comes_from_every_source_once_and_skips_voided_and_pending_rows(): void
    {
        Payment::factory()->successful()->create(['complex_id' => $this->complex->id, 'unit_id' => $this->unit->id, 'amount' => 500000]);
        Payment::factory()->create(['complex_id' => $this->complex->id, 'unit_id' => $this->unit->id, 'amount' => 999999]);
        $this->income(200000);
        $this->income(70000)->forceFill(['voided_at' => now()])->save();
        Expense::factory()->create(['complex_id' => $this->complex->id, 'amount' => 150000]);
        Expense::factory()->create(['complex_id' => $this->complex->id, 'amount' => 40000, 'approval_status' => Expense::PENDING]);

        $this->assertEqualsWithDelta(550000, app(FundLedger::class)->balanceAt($this->complex), 0.01);

        $fund = $this->as($this->primary)->getJson('/api/v1/fund')->assertOk();
        $this->assertEqualsWithDelta(550000, $fund->json('balance'), 0.01);
        $this->assertCount(3, $fund->json('statement.lines'));
        $this->assertEqualsWithDelta(550000, $fund->json('statement.closing'), 0.01);
        // همان عدد در داشبورد
        $this->assertEqualsWithDelta(550000, app(ReportService::class, ['complex' => $this->complex])->fundBalance(), 0.01);
    }

    public function test_the_opening_balance_is_recorded_once_by_the_primary_only(): void
    {
        $this->grant([ManagerPermission::Expenses->value]);

        $this->as($this->sub)->postJson('/api/v1/fund/entries', $this->entry('opening', 100000))->assertForbidden();
        $this->as($this->primary)->postJson('/api/v1/fund/entries', $this->entry('opening', 100000))->assertCreated();
        $this->as($this->primary)->postJson('/api/v1/fund/entries', $this->entry('opening', 5000))->assertStatus(409);

        $this->assertEqualsWithDelta(100000, app(FundLedger::class)->balanceAt($this->complex), 0.01);
    }

    public function test_a_sub_managers_withdrawal_waits_for_the_primary_and_cannot_overdraw(): void
    {
        $this->as($this->primary)->postJson('/api/v1/fund/entries', $this->entry('opening', 100000))->assertCreated();
        $this->grant([ManagerPermission::Expenses->value]);

        $this->as($this->sub)->postJson('/api/v1/fund/entries', $this->entry('withdrawal', 60000))
            ->assertCreated()->assertJsonPath('entry.status', FundEntry::PENDING);
        $this->assertEqualsWithDelta(100000, app(FundLedger::class)->balanceAt($this->complex), 0.01, 'برداشتِ در انتظار از صندوق کم شد.');

        $id = FundEntry::withoutGlobalScopes()->where('status', FundEntry::PENDING)->sole()->id;
        $this->as($this->sub)->postJson("/api/v1/fund/entries/{$id}/decide", ['approve' => true])->assertForbidden();
        $this->as($this->primary)->postJson("/api/v1/fund/entries/{$id}/decide", ['approve' => false])->assertStatus(422);
        $this->as($this->primary)->postJson("/api/v1/fund/entries/{$id}/decide", ['approve' => true])->assertOk();
        $this->as($this->primary)->postJson("/api/v1/fund/entries/{$id}/decide", ['approve' => true])->assertStatus(409);
        $this->assertEqualsWithDelta(40000, app(FundLedger::class)->balanceAt($this->complex), 0.01);

        // بیش از موجودی، حتی برای مدیرِ اصلی
        $this->as($this->primary)->postJson('/api/v1/fund/entries', $this->entry('withdrawal', 50000))->assertStatus(422);
        $this->assertSame(1, AuditLog::where('action', 'fund.withdrawal_approved')->count());
    }

    public function test_a_posted_row_is_reversed_once_and_never_deleted(): void
    {
        $id = $this->as($this->primary)->postJson('/api/v1/fund/entries', $this->entry('adjustment', 30000, ['direction' => 'in']))
            ->assertCreated()->json('entry.id');

        $this->as($this->primary)->postJson("/api/v1/fund/entries/{$id}/reverse", ['reason' => 'ثبتِ اشتباه'])->assertCreated();
        $this->as($this->primary)->postJson("/api/v1/fund/entries/{$id}/reverse", ['reason' => 'ثبتِ اشتباه'])->assertStatus(409);
        $reversal = FundEntry::withoutGlobalScopes()->where('kind', FundEntry::REVERSAL)->sole();
        $this->as($this->primary)->postJson("/api/v1/fund/entries/{$reversal->id}/reverse", ['reason' => 'دوباره'])->assertStatus(422);

        $this->assertSame(2, FundEntry::withoutGlobalScopes()->count());
        $this->assertEqualsWithDelta(0, app(FundLedger::class)->balanceAt($this->complex), 0.01);
    }

    public function test_the_fund_belongs_to_the_professional_plan_and_to_this_complex(): void
    {
        $other = Complex::factory()->create();
        TestPlans::subscribe($other, PlanTier::Advanced);
        $foreignManager = User::factory()->create(['complex_id' => $other->id, 'role' => UserRole::ComplexAdmin, 'is_active' => true]);
        $id = $this->as($this->primary)->postJson('/api/v1/fund/entries', $this->entry('opening', 1000))->json('entry.id');

        $this->as($foreignManager)->postJson("/api/v1/fund/entries/{$id}/reverse", ['reason' => 'نفوذ'])->assertNotFound();

        $basic = Complex::factory()->create();
        $basicManager = User::factory()->create(['complex_id' => $basic->id, 'role' => UserRole::ComplexAdmin, 'is_active' => true]);
        $this->as($basicManager)->getJson('/api/v1/fund')->assertStatus(402);
    }

    /* ── ابطال به‌جای حذف ──────────────────────────────────────────────── */

    public function test_an_expense_is_voided_with_a_reason_by_the_primary_and_the_row_stays(): void
    {
        $expense = Expense::factory()->create(['complex_id' => $this->complex->id, 'amount' => 80000]);
        $this->grant([ManagerPermission::Expenses->value, ManagerPermission::Reports->value]);

        $this->as($this->sub)->postJson("/api/v1/finance/expenses/{$expense->id}/void", ['reason' => 'تکراری'])->assertForbidden();
        $this->as($this->primary)->postJson("/api/v1/finance/expenses/{$expense->id}/void", [])->assertStatus(422);
        $this->as($this->primary)->postJson("/api/v1/finance/expenses/{$expense->id}/void", ['reason' => 'تکراری'])->assertOk();
        $this->as($this->primary)->postJson("/api/v1/finance/expenses/{$expense->id}/void", ['reason' => 'تکراری'])->assertStatus(409);
        $this->as($this->primary)->deleteJson("/api/v1/finance/expenses/{$expense->id}")->assertNotFound();

        $row = Expense::withoutGlobalScopes()->findOrFail($expense->id);
        $this->assertNotNull($row->voided_at);
        $this->assertSame('تکراری', $row->void_reason);
        $this->assertSame(0.0, (float) $this->as($this->primary)->getJson('/api/v1/finance?period='.$expense->period)->json('expenseTotal'));
        $this->assertSame(1, AuditLog::where('action', 'expense.voided')->count());
    }

    public function test_an_income_is_voided_and_leaves_totals_and_the_fund(): void
    {
        $income = $this->income(90000);

        $this->as($this->primary)->postJson("/api/v1/finance/incomes/{$income->id}/void", ['reason' => 'برگشتیِ بانک'])->assertOk();

        $this->assertSame(0, Income::count());
        $this->assertSame(1, Income::withoutGlobalScopes()->count());
        $this->assertEqualsWithDelta(0, app(FundLedger::class)->balanceAt($this->complex), 0.01);
    }

    public function test_an_income_records_its_type(): void
    {
        $this->as($this->primary)->postJson('/api/v1/finance/incomes', [
            'title' => 'اجاره‌ی پشت‌بام', 'amount' => 120000, 'period' => Jalali::currentPeriod(), 'income_type' => 'antenna',
        ])->assertCreated();
        $this->as($this->primary)->postJson('/api/v1/finance/incomes', [
            'title' => 'x', 'amount' => 1, 'period' => Jalali::currentPeriod(), 'income_type' => 'bitcoin',
        ])->assertStatus(422);

        $this->assertSame('antenna', Income::sole()->income_type);
    }

    /* ── نمایش به ساکنان ──────────────────────────────────────────────── */

    public function test_residents_see_only_what_the_policy_opens_to_their_role_and_never_private_fields(): void
    {
        Expense::factory()->create(['complex_id' => $this->complex->id, 'amount' => 80000, 'vendor' => 'فروشنده‌ی محرمانه', 'description' => 'شرحِ داخلی']);
        $this->income(30000);
        $owner = $this->resident('09120000011', ResidentRelation::Owner);
        $tenant = $this->resident('09120000012', ResidentRelation::Tenant);

        $closed = $this->as($owner)->getJson('/api/v1/community-finance')->assertOk();
        $this->assertFalse($closed->json('shared'));
        $this->assertNull($closed->json('expenses'));

        $this->grant([ManagerPermission::Expenses->value]);
        $this->as($this->sub)->putJson('/api/v1/finance/visibility', ['expenses' => 'all', 'incomes' => 'owners', 'fund' => 'tenants'])->assertForbidden();
        $this->as($this->primary)->putJson('/api/v1/finance/visibility', ['expenses' => 'all', 'incomes' => 'owners', 'fund' => 'tenants'])->assertOk();

        $ownerView = $this->as($owner)->getJson('/api/v1/community-finance')->assertOk();
        $this->assertCount(1, $ownerView->json('expenses'));
        $this->assertCount(1, $ownerView->json('incomes'));
        $this->assertNull($ownerView->json('fund'));
        // متنِ رمزگشایی‌شده، نه `getContent()`: JSON حرفِ فارسی را به کدِ یونیکد می‌نویسد و سنجشِ «نیست» پوچ می‌شد
        $ownerText = (string) json_encode($ownerView->json(), JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('درآمد', $ownerText);
        $this->assertStringNotContainsString('محرمانه', $ownerText);
        $this->assertStringNotContainsString('شرحِ داخلی', $ownerText);

        $tenantView = $this->as($tenant)->getJson('/api/v1/community-finance')->assertOk();
        $this->assertNull($tenantView->json('incomes'));
        $this->assertNotNull($tenantView->json('fund.balance'));

        $this->as($this->primary)->getJson('/api/v1/community-finance')->assertForbidden();
    }

    /* ── مرکزِ گزارش ──────────────────────────────────────────────────── */

    public function test_report_exports_follow_the_plan_and_neutralise_formulas(): void
    {
        Expense::factory()->create(['complex_id' => $this->complex->id, 'title' => '=HYPERLINK("http://evil")', 'amount' => 1000, 'spend_date' => now()]);
        $query = '?type=expenses&from='.now()->subDays(3)->toDateString().'&to='.now()->toDateString();

        $preview = $this->as($this->primary)->getJson('/api/v1/reports'.$query)->assertOk();
        $this->assertSame(1, (int) $preview->json('totals.count'));

        $this->as($this->primary)->get('/reports/export.pdf'.$query)->assertOk();
        $this->as($this->primary)->get('/reports/export.xlsx'.$query)->assertOk();
        $this->assertSame("'=HYPERLINK(\"http://evil\")", ReportExport::safe('=HYPERLINK("http://evil")'));
        $this->assertSame("'-2+3", ReportExport::safe('-2+3'));
        $this->assertSame(1000.0, ReportExport::safe(1000.0));

        // پلنِ حرفه‌ای: PDF آری، Excel نه
        $pro = Complex::factory()->create();
        TestPlans::subscribe($pro, PlanTier::Professional);
        $proManager = User::factory()->create(['complex_id' => $pro->id, 'role' => UserRole::ComplexAdmin, 'is_active' => true]);
        $this->as($proManager)->get('/reports/export.pdf'.$query)->assertOk();
        $this->as($proManager)->get('/reports/export.xlsx'.$query)->assertStatus(402);

        // پلنِ پایه: پیش‌نمایش آری، هیچ خروجی نه
        $basic = Complex::factory()->create();
        $basicManager = User::factory()->create(['complex_id' => $basic->id, 'role' => UserRole::ComplexAdmin, 'is_active' => true]);
        $this->as($basicManager)->getJson('/api/v1/reports'.$query)->assertOk();
        $this->as($basicManager)->get('/reports/export.pdf'.$query)->assertStatus(402);
        $this->as($basicManager)->get('/reports/financial.pdf')->assertStatus(402);

        $this->as($this->primary)->getJson('/api/v1/reports?type=expenses&from=2020-01-01&to='.now()->toDateString())->assertStatus(422);
        $this->assertSame(3, AuditLog::where('action', 'report.exported')->count());
    }

    /* ── کمکی ───────────────────────────────────────────────────────────── */

    private function income(float $amount): Income
    {
        return Income::create(['complex_id' => $this->complex->id, 'title' => 'درآمد', 'amount' => $amount, 'period' => Jalali::currentPeriod(), 'received_date' => now()]);
    }

    /** @param  array<string, mixed>  $extra
     * @return array<string, mixed> */
    private function entry(string $kind, float $amount, array $extra = []): array
    {
        return ['kind' => $kind, 'amount' => $amount, 'reason' => 'ردیفِ آزمون', 'occurred_on' => now()->toDateString(), ...$extra];
    }

    private function resident(string $phone, ResidentRelation $relation): User
    {
        $role = $relation === ResidentRelation::Owner ? UserRole::Owner : UserRole::Tenant;
        $user = User::factory()->create(['complex_id' => $this->complex->id, 'role' => $role, 'is_active' => true, 'phone' => $phone]);
        $unit = Unit::factory()->create(['complex_id' => $this->complex->id, 'unit_number' => substr($phone, -3)]);
        app(TenureService::class)->open($unit, $user, $relation, 100, now()->subYear());

        return $user;
    }

    /** @param  list<string>  $permissions */
    private function grant(array $permissions): void
    {
        $this->as($this->primary)->withConfirmedPassword()
            ->putJson("/api/v1/managers/{$this->sub->id}/permissions", ['permissions' => $permissions])->assertOk();
    }

    private function as(User $user): static
    {
        $this->flushSession();

        return $this->actingAs(User::withoutGlobalScopes()->findOrFail($user->id));
    }
}
