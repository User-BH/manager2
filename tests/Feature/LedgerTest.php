<?php

namespace Tests\Feature;

use App\Enums\ComplexType;
use App\Enums\PlanTier;
use App\Enums\ResidentRelation;
use App\Enums\UserRole;
use App\Exports\ReportExport;
use App\Models\AuditLog;
use App\Models\Complex;
use App\Models\Expense;
use App\Models\Income;
use App\Models\Unit;
use App\Models\UnitLedgerEntry;
use App\Models\User;
use App\Services\Backup\BackupBuilder;
use App\Services\ReportService;
use App\Services\Units\TenureService;
use App\Services\Units\UnitExportContents;
use App\Support\Jalali;
use Illuminate\Foundation\Testing\RefreshDatabase;
use ReflectionMethod;
use Tests\Concerns\TestPlans;
use Tests\TestCase;

/**
 * هزینه‌ها و درآمدها (۱۶/۹؛ «تجاری - مدیر» و «تجاری - واحد»، مالی ۴ و ۵): دفترِ مجتمع و دفترِ خودِ واحد، تاریخچه، حذفِ
 * بی پاک‌شدن، گزارش و خروجی، و این‌که هیچ دفتری به دیگری نمی‌رسد.
 */
class LedgerTest extends TestCase
{
    use RefreshDatabase;

    private Complex $complex;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();
        $this->complex = Complex::factory()->commercial()->create();
        TestPlans::subscribe($this->complex, PlanTier::Professional);
        $this->manager = User::factory()->create(['complex_id' => $this->complex->id, 'role' => UserRole::ComplexAdmin, 'is_active' => true, 'phone' => '09120000001', 'name' => 'مدیر']);
    }

    public function test_an_entry_takes_its_month_from_its_date_and_enters_the_totals(): void
    {
        $day = Jalali::periodRange(Jalali::shiftPeriod(Jalali::currentPeriod(), -1), 5)[0]->copy()->addHours(12)->toDateString();
        $this->as($this->manager)->postJson('/api/v1/ledger/expenses', $this->form(['date' => $day, 'period' => '1390-01', 'created_by' => 999]))->assertCreated();

        $expense = Expense::sole();
        $this->assertSame(Jalali::shiftPeriod(Jalali::currentPeriod(), -1), $expense->period);
        $this->assertSame($this->manager->id, $expense->created_by);
        $this->assertSame(70000.0, (new ReportService($this->complex))->monthlyExpense($expense->period));

        $page = $this->as($this->manager)->getJson('/api/v1/ledger/expenses?period='.$expense->period)->assertOk();
        $this->assertEquals(70000, $page->json('summary.total'));
        $this->assertNull($page->json('summary.previous'));
        // سالِ تنها: همه‌ی ماه‌های همان سال، نه همه‌ی سال‌ها
        $year = $this->as($this->manager)->getJson('/api/v1/ledger/expenses?period='.substr((string) $expense->period, 0, 4))->assertOk();
        $this->assertEquals(70000, $year->json('summary.total'));
        $this->assertStringEndsWith('-12', $year->json('summary.months.11.period'));
        $this->assertSame([], $this->as($this->manager)->getJson('/api/v1/ledger/expenses?period=1404')->assertOk()->json('items'));
        $this->assertSame('مالیات', $page->json('summary.types.0.label'));
        $this->assertCount(12, $page->json('summary.months'));
        $this->assertEquals(70000, $page->json('summary.months.11.total'));
        $this->assertSame([], $this->as($this->manager)->getJson('/api/v1/ledger/expenses?period='.Jalali::currentPeriod())->json('items'));
    }

    public function test_the_form_is_validated_on_the_server(): void
    {
        foreach ([['title' => ''], ['amount' => 0], ['amount' => -5], ['amount' => 1.5], ['type' => 'bitcoin'], ['type' => 'goods'], ['date' => now()->addDays(3)->toDateString()], ['date' => 'دیروز']] as $bad) {
            $this->as($this->manager)->postJson('/api/v1/ledger/expenses', $this->form($bad))->assertStatus(422)->assertJsonValidationErrors(array_key_first($bad) === 'date' ? 'dates.0' : array_key_first($bad));
        }
        $this->as($this->manager)->postJson('/api/v1/ledger/budget', $this->form())->assertNotFound();
        $this->assertSame(0, Expense::count());
    }

    public function test_an_edit_leaves_a_readable_trace_and_an_unchanged_save_does_not(): void
    {
        $id = $this->as($this->manager)->postJson('/api/v1/ledger/expenses', $this->form())->json('item.id');

        $this->as($this->manager)->putJson("/api/v1/ledger/expenses/{$id}", $this->form())->assertOk()->assertJsonPath('item.revisions', []);
        $edited = $this->as($this->manager)->putJson("/api/v1/ledger/expenses/{$id}", $this->form(['amount' => 90000]))->assertOk();

        $this->assertCount(1, $edited->json('item.revisions'));
        $this->assertSame('مدیر', $edited->json('item.revisions.0.by'));
        $this->assertSame('مبلغ: '.Jalali::money(70000).' ریال ← '.Jalali::money(90000).' ریال', $edited->json('item.revisions.0.text'));
        $this->assertSame(1, AuditLog::where('action', 'expense.edited')->count());
    }

    public function test_a_removed_entry_leaves_the_totals_and_stays_in_the_history(): void
    {
        $id = $this->as($this->manager)->postJson('/api/v1/ledger/incomes', $this->form(['type' => 'antenna']))->json('item.id');

        $this->as($this->manager)->deleteJson("/api/v1/ledger/incomes/{$id}")->assertStatus(422);
        $this->as($this->manager)->deleteJson("/api/v1/ledger/incomes/{$id}", ['reason' => 'تکراری بود'])->assertOk();
        $this->as($this->manager)->deleteJson("/api/v1/ledger/incomes/{$id}", ['reason' => 'تکراری بود'])->assertNotFound();
        $this->as($this->manager)->putJson("/api/v1/ledger/incomes/{$id}", $this->form(['type' => 'antenna']))->assertNotFound();

        $this->assertSame(0, Income::count());
        $this->assertSame(1, Income::withoutGlobalScopes()->count());
        $removed = $this->as($this->manager)->getJson('/api/v1/ledger/incomes?removed=1')->assertOk();
        $this->assertSame('تکراری بود', $removed->json('items.0.removeReason'));
        $this->assertNull($removed->json('summary'));
        $this->assertSame(1, AuditLog::where('action', 'income.voided')->count());
    }

    public function test_search_and_category_narrow_the_list_and_its_total(): void
    {
        $this->as($this->manager)->postJson('/api/v1/ledger/expenses', $this->form(['title' => 'تعمیر پمپ', 'type' => 'repair', 'amount' => 1000]));
        $this->as($this->manager)->postJson('/api/v1/ledger/expenses', $this->form(['title' => 'حقوق نگهبان', 'type' => 'salary', 'amount' => 5000]));

        $found = $this->as($this->manager)->getJson('/api/v1/ledger/expenses?q='.urlencode('پمپ'))->assertOk();
        $this->assertSame(['تعمیر پمپ'], array_column($found->json('items'), 'title'));
        $this->assertEquals(1000, $found->json('summary.total'));
        $this->assertSame(['حقوق نگهبان'], array_column($this->as($this->manager)->getJson('/api/v1/ledger/expenses?type=salary')->json('items'), 'title'));
    }

    /* ── چند روز و دسته‌ی دلخواه («جزئیات ۳»، بندِ ۸) ───────────────────── */

    public function test_one_entry_over_several_days_is_shared_exactly_and_edited_together(): void
    {
        $day = fn (int $ago): string => now()->subDays($ago)->toDateString();
        $send = fn (array $extra) => $this->as($this->manager)->postJson('/api/v1/ledger/expenses', ['date' => null, 'dates' => [$day(1), $day(3), $day(2)], ...array_diff_key($this->form(), ['date' => 0]), ...$extra]);

        // همان مبلغ برای هر روز
        $send(['title' => 'هر روز', 'amount' => 500])->assertCreated();
        $this->assertEquals(1500, Expense::where('title', 'هر روز')->sum('amount'));

        // تقسیمِ مساوی: جمع همان مبلغ می‌ماند
        $id = $send(['title' => 'مساوی', 'amount' => 1000, 'spread' => 'equal'])->assertCreated()->json('item.id');
        $this->assertEqualsCanonicalizing([334.0, 333.0, 333.0], Expense::where('title', 'مساوی')->pluck('amount')->map(floatval(...))->all());
        $this->assertSame(1, Expense::where('title', 'مساوی')->distinct()->count('group_id'));

        // تقسیمِ دلخواه: جمعِ نادرست و روزِ بیگانه رد می‌شود
        $send(['spread' => 'custom', 'amount' => 1000, 'amounts' => [$day(1) => 500, $day(2) => 100, $day(3) => 100]])->assertStatus(422)->assertJsonValidationErrors('amounts');
        $send(['spread' => 'custom', 'amount' => 1000, 'amounts' => [$day(1) => 500, $day(9) => 500]])->assertStatus(422);
        $send(['dates' => [$day(1), $day(1)]])->assertStatus(422);
        $send(['dates' => array_map($day, range(1, 94))])->assertStatus(422)->assertJsonValidationErrors('dates');

        // صفحه‌ی ویرایش همه‌ی روزهای همین ثبت را می‌آورد
        $form = $this->as($this->manager)->getJson("/api/v1/ledger/expenses/{$id}")->assertOk();
        $this->assertSame([$day(3), $day(2), $day(1)], array_column($form->json('days'), 'date'));

        // یک روز کم، یک روز جابه‌جا: هیچ ردیفی پاک نمی‌شود و جمع‌ها درست می‌مانند
        $this->as($this->manager)->putJson("/api/v1/ledger/expenses/{$id}", [...array_diff_key($this->form(), ['date' => 0]), 'title' => 'مساوی', 'amount' => 900, 'dates' => [$day(3), $day(5)], 'spread' => 'custom', 'amounts' => [$day(3) => 600, $day(5) => 300]])->assertOk();
        $rows = Expense::where('title', 'مساوی')->orderBy('spend_date')->get();
        $this->assertSame([300.0, 600.0], $rows->pluck('amount')->map(floatval(...))->all());
        $this->assertSame(1, Expense::withoutGlobalScopes()->where('title', 'مساوی')->whereNotNull('voided_at')->count());

        // حذفِ یک روز به روزِ دیگر کاری ندارد
        $this->as($this->manager)->deleteJson('/api/v1/ledger/expenses/'.$rows[0]->id, ['reason' => 'اشتباه'])->assertOk();
        $this->assertSame([600.0], Expense::where('title', 'مساوی')->pluck('amount')->map(floatval(...))->all());
    }

    public function test_the_other_category_takes_its_own_name(): void
    {
        $this->as($this->manager)->postJson('/api/v1/ledger/expenses', $this->form(['type' => 'other', 'type_note' => '']))->assertStatus(422)->assertJsonValidationErrors('type_note');
        $this->as($this->manager)->postJson('/api/v1/ledger/expenses', $this->form(['type' => 'other', 'type_note' => 'خرید گل']))->assertCreated()->assertJsonPath('item.typeLabel', 'خرید گل');
        // دسته‌ی آماده نامِ دلخواه نگه نمی‌دارد
        $this->as($this->manager)->postJson('/api/v1/ledger/expenses', $this->form(['type' => 'escalator', 'type_note' => 'چیز دیگر']))->assertCreated()->assertJsonPath('item.typeLabel', 'پله‌برقی');

        $this->assertCount(1, $this->as($this->manager)->getJson('/api/v1/ledger/expenses?type=other')->json('items'));
        $types = array_column($this->as($this->manager)->getJson('/api/v1/ledger/expenses/form')->assertOk()->json('types'), 'value');
        $this->assertGreaterThan(30, count($types));
        $this->assertSame('other', end($types));
    }

    /* ── دفترِ خودِ واحد ───────────────────────────────────────────────── */

    public function test_a_units_book_is_private_even_from_the_manager_and_the_other_resident_of_the_unit(): void
    {
        $unit = Unit::factory()->create(['complex_id' => $this->complex->id, 'unit_number' => '5']);
        $owner = $this->resident('09120000011', ResidentRelation::Owner, $unit);
        $tenant = $this->resident('09120000012', ResidentRelation::Tenant, $unit);

        $id = $this->as($tenant)->postJson('/api/v1/my-ledger/expenses', $this->form(['title' => 'خرید محرمانه', 'type' => 'goods', 'user_id' => $owner->id, 'complex_id' => 999]))->assertCreated()->json('item.id');
        $this->assertSame([$tenant->id, $this->complex->id], [UnitLedgerEntry::sole()->user_id, UnitLedgerEntry::sole()->complex_id]);

        // دیگری نه می‌بیند، نه ویرایش و نه حذف می‌کند
        $this->assertSame([], $this->as($owner)->getJson('/api/v1/my-ledger/expenses')->assertOk()->json('items'));
        $this->as($owner)->getJson("/api/v1/my-ledger/expenses/{$id}")->assertNotFound();
        $this->as($this->manager)->getJson("/api/v1/ledger/expenses/{$id}")->assertNotFound();
        $this->as($owner)->putJson("/api/v1/my-ledger/expenses/{$id}", $this->form(['type' => 'goods']))->assertNotFound();
        $this->as($owner)->deleteJson("/api/v1/my-ledger/expenses/{$id}", ['reason' => 'حمله'])->assertNotFound();
        $this->as($tenant)->putJson("/api/v1/my-ledger/incomes/{$id}", $this->form(['type' => 'sales']))->assertNotFound();

        // مدیر: نه مسیرِ واحد، نه جمعِ خودش، نه لاگ، نه بکاپِ مجتمع
        $this->as($this->manager)->getJson('/api/v1/my-ledger/expenses')->assertForbidden();
        $this->assertEquals(0, $this->as($this->manager)->getJson('/api/v1/ledger/expenses')->json('summary.total'));
        $this->as($tenant)->getJson('/api/v1/ledger/expenses')->assertForbidden();
        $this->as($tenant)->deleteJson("/api/v1/my-ledger/expenses/{$id}", ['reason' => 'اشتباه بود'])->assertOk();
        $this->assertSame(0, AuditLog::withoutGlobalScopes()->where('action', 'like', 'expense.%')->count());
        $backup = json_encode((new ReflectionMethod(BackupBuilder::class, 'complexSnapshot'))->invoke(app(BackupBuilder::class), $this->complex), JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString('خرید محرمانه', (string) $backup);
    }

    public function test_the_units_own_export_carries_its_book(): void
    {
        $tenant = $this->resident('09120000012', ResidentRelation::Tenant, Unit::factory()->create(['complex_id' => $this->complex->id, 'unit_number' => '5']));
        $this->as($tenant)->postJson('/api/v1/my-ledger/incomes', $this->form(['title' => 'فروش روز', 'type' => 'sales']))->assertCreated();

        $data = app(UnitExportContents::class)->collect($tenant->fresh(), $this->complex);
        $this->assertSame('فروش روز', $data['incomes'][0]['title']);
        $this->assertSame([], $data['expenses']);
    }

    /* ── گزارش ─────────────────────────────────────────────────────────── */

    public function test_the_report_and_its_files_carry_the_same_rows(): void
    {
        $this->as($this->manager)->postJson('/api/v1/ledger/expenses', $this->form(['title' => '=HYPERLINK("http://evil")']));
        $period = Jalali::currentPeriod();
        $from = Jalali::shiftPeriod($period, -2);

        $report = $this->as($this->manager)->getJson("/api/v1/ledger/expenses/report?from={$from}&to={$period}")->assertOk();
        $this->assertSame(1, $report->json('count'));
        $this->assertCount(3, $report->json('months'));
        $this->assertEquals(70000, $report->json('total'));

        foreach (['pdf', 'xlsx'] as $format) {
            $this->as($this->manager)->get("/reports/expenses.{$format}?from={$from}&to={$period}")->assertOk();
            // بازه‌ی خالی هم فایلِ سالم می‌دهد
            $this->as($this->manager)->get("/reports/incomes.{$format}")->assertOk();
        }
        $this->assertSame("'=HYPERLINK(\"http://evil\")", ReportExport::safe('=HYPERLINK("http://evil")'));
        $this->assertSame(1000.0, ReportExport::safe(1000.0));
        $this->assertSame(4, AuditLog::where('action', 'report.exported')->count());

        $this->as($this->manager)->getJson("/api/v1/ledger/expenses/report?from={$period}&to={$from}")->assertStatus(422);
        $this->as($this->manager)->getJson('/api/v1/ledger/expenses/report?from='.Jalali::shiftPeriod($period, -40).'&to='.$period)->assertStatus(422);
    }

    public function test_a_unit_downloads_only_its_own_report(): void
    {
        $tenant = $this->resident('09120000012', ResidentRelation::Tenant, Unit::factory()->create(['complex_id' => $this->complex->id, 'unit_number' => '5']));

        $this->as($tenant)->get('/my-reports/expenses.pdf')->assertOk();
        $this->as($tenant)->get('/my-reports/incomes.xlsx')->assertOk();
        $this->as($tenant)->get('/reports/expenses.pdf')->assertForbidden();
        $this->as($this->manager)->get('/my-reports/expenses.pdf')->assertForbidden();
        $this->assertSame(0, AuditLog::withoutGlobalScopes()->where('action', 'report.exported')->count());
    }

    /* ── نوع و پلن ─────────────────────────────────────────────────────── */

    public function test_residential_and_basic_complexes_are_refused(): void
    {
        $residential = Complex::factory()->create(['type' => ComplexType::Residential]);
        TestPlans::subscribe($residential, PlanTier::Advanced);
        $manager = User::factory()->create(['complex_id' => $residential->id, 'role' => UserRole::ComplexAdmin, 'is_active' => true]);
        $this->as($manager)->getJson('/api/v1/ledger/expenses')->assertForbidden();
        $this->as($manager)->get('/reports/expenses.pdf')->assertForbidden();

        $basic = Complex::factory()->commercial()->create();
        TestPlans::subscribe($basic, PlanTier::Basic);
        $basicManager = User::factory()->create(['complex_id' => $basic->id, 'role' => UserRole::ComplexAdmin, 'is_active' => true]);
        $this->as($basicManager)->postJson('/api/v1/ledger/expenses', $this->form())->assertStatus(402);
        $this->assertSame(0, Expense::withoutGlobalScopes()->count());
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function form(array $overrides = []): array
    {
        return $overrides + ['title' => 'مالیات فصل', 'amount' => 70000, 'type' => 'tax', 'date' => now()->toDateString(), 'description' => null];
    }

    private function resident(string $phone, ResidentRelation $relation, Unit $unit): User
    {
        $user = User::factory()->create(['complex_id' => $this->complex->id, 'role' => $relation === ResidentRelation::Owner ? UserRole::Owner : UserRole::Tenant, 'is_active' => true, 'phone' => $phone]);
        app(TenureService::class)->open($unit, $user, $relation, 100, now()->subYear());

        return $user;
    }

    private function as(User $user): static
    {
        $this->flushSession();

        return $this->actingAs(User::withoutGlobalScopes()->findOrFail($user->id));
    }
}
