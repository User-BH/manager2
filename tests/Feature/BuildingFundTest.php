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
use App\Models\Unit;
use App\Models\User;
use App\Services\Account\MembershipLedger;
use App\Services\Finance\FundLedger;
use App\Services\Units\TenureService;
use App\Support\Jalali;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\TestPlans;
use Tests\TestCase;

/**
 * صندوقِ ساختمان (بازنشسته از ۱۶/۱)، ابطال به‌جای حذف، سیاستِ نمایش به ساکنان و مرکزِ گزارش (۱۴/۳؛ سندِ مدیر ۱۳، ۱۴.۴،
 * ۱۵.۲ و ۱۷).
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

        // هزینه و درآمد قابلیتِ حرفه‌ای **تجاری**‌اند (ماتریسِ ۱۶)
        $this->complex = Complex::factory()->commercial()->create();
        TestPlans::subscribe($this->complex, PlanTier::Advanced);
        $this->primary = User::factory()->create(['complex_id' => $this->complex->id, 'role' => UserRole::ComplexAdmin, 'is_active' => true, 'phone' => '09120000001']);
        $invited = User::factory()->create(['complex_id' => null, 'role' => UserRole::Owner, 'is_active' => true, 'phone' => '09120000002']);
        app(MembershipLedger::class)->start($invited, $this->complex, UserRole::Owner, ComplexMembership::SOURCE_INVITATION);
        $this->sub = $invited->fresh();
        app(TenureService::class)->open(Unit::factory()->create(['complex_id' => $this->complex->id, 'unit_number' => '99']), $this->sub, ResidentRelation::Owner);
        $this->unit = Unit::factory()->create(['complex_id' => $this->complex->id, 'unit_number' => '5']);
    }

    /* ── صندوقِ بازنشسته (ت-۱) ───────────────────────────────────────────── */

    /**
     * «صندوقِ ساختمان» در منوهای مرحلهٔ ۱۶ نیست: مسیرهایش با هیچ پلن و نوعی باز نیستند (۴۰۳، بی پیشنهادِ ارتقا)، ولی
     * ردیف‌های دفتر پاک نمی‌شوند. کدش با بازنویسیِ مالی در فاز ۸ برداشته می‌شود.
     */
    public function test_the_fund_is_retired_on_every_plan_and_keeps_its_rows(): void
    {
        $entry = FundEntry::withoutGlobalScopes()->forceCreate([
            'complex_id' => $this->complex->id, 'kind' => FundEntry::OPENING, 'direction' => 'in', 'amount' => 1000,
            'reason' => 'افتتاحیه', 'occurred_on' => now()->toDateString(), 'status' => FundEntry::POSTED, 'requested_by' => $this->primary->id,
        ]);

        $this->as($this->primary)->getJson('/api/v1/fund')->assertForbidden()->assertJsonPath('code', 'plan.feature_unavailable');
        $this->as($this->primary)->postJson('/api/v1/fund/entries', $this->entry('opening', 100))->assertForbidden();
        $this->as($this->primary)->postJson("/api/v1/fund/entries/{$entry->id}/reverse", ['reason' => 'x'])->assertForbidden();

        $this->assertSame(1, FundEntry::withoutGlobalScopes()->count());
        $this->assertNotContains('building_fund', $this->as($this->primary)->getJson('/api/v1/me')->json('user.entitlements'));
    }

    /* ── ابطال به‌جای حذف ──────────────────────────────────────────────── */

    public function test_an_expense_is_voided_with_a_reason_by_the_primary_and_the_row_stays(): void
    {
        $expense = Expense::factory()->create(['complex_id' => $this->complex->id, 'amount' => 80000]);
        $this->grant(ManagerPermission::values());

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

        $this->grant(ManagerPermission::values());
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

        // صندوق بازنشسته است: سیاستِ «مستأجران» هم چیزی نشان نمی‌دهد
        $tenantView = $this->as($tenant)->getJson('/api/v1/community-finance')->assertOk();
        $this->assertNull($tenantView->json('incomes'));
        $this->assertNull($tenantView->json('fund'));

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

        // پلنِ حرفه‌ای: «گزارش‌گیریِ کامل با فایل‌های مختلف» — PDF و Excel هر دو (ماتریسِ ۱۶)
        $pro = Complex::factory()->create();
        TestPlans::subscribe($pro, PlanTier::Professional);
        $proManager = User::factory()->create(['complex_id' => $pro->id, 'role' => UserRole::ComplexAdmin, 'is_active' => true]);
        $this->as($proManager)->get('/reports/export.pdf'.$query)->assertOk();
        $this->as($proManager)->get('/reports/export.xlsx'.$query)->assertOk();

        // پلنِ پایه: پیش‌نمایش آری، هیچ خروجی نه
        $basic = Complex::factory()->create();
        $basicManager = User::factory()->create(['complex_id' => $basic->id, 'role' => UserRole::ComplexAdmin, 'is_active' => true]);
        $this->as($basicManager)->getJson('/api/v1/reports'.$query)->assertOk();
        $this->as($basicManager)->get('/reports/export.pdf'.$query)->assertStatus(402);
        $this->as($basicManager)->get('/reports/financial.pdf')->assertStatus(402);

        $this->as($this->primary)->getJson('/api/v1/reports?type=expenses&from=2020-01-01&to='.now()->toDateString())->assertStatus(422);
        $this->assertSame(4, AuditLog::where('action', 'report.exported')->count());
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
