<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Bill;
use App\Models\Complex;
use App\Models\Expense;
use App\Models\Unit;
use App\Models\User;
use App\Services\Charge\BillGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * تقسیمِ هزینه بینِ واحدها (۱۴/۲؛ سندِ مدیر ۱۱.۱ تا ۱۱.۶): مساوی با گردکردنِ بی‌گم‌شدن، متراژ با خطای روشن، سفارشی با
 * جمعِ دقیق، واحدهای انتخابی، معافیتِ همین هزینه با دلیل، و نوعِ هزینه.
 */
class ExpenseSplitTest extends TestCase
{
    use RefreshDatabase;

    private Complex $complex;

    private User $manager;

    /** @var array<string, Unit> */
    private array $units = [];

    private string $period = '1405-04';

    protected function setUp(): void
    {
        parent::setUp();

        $this->complex = Complex::factory()->create();
        $this->manager = User::factory()->create(['complex_id' => $this->complex->id, 'role' => UserRole::ComplexAdmin, 'is_active' => true]);
        foreach (['1' => 50, '2' => 100, '10' => 150] as $number => $area) {
            $this->units[$number] = Unit::factory()->create(['complex_id' => $this->complex->id, 'unit_number' => (string) $number, 'area' => $area]);
        }
    }

    public function test_an_equal_split_never_loses_the_rounding_remainder(): void
    {
        $this->expense(['amount' => 100000, 'split_method' => 'by_unit_count'])->assertCreated();

        $this->assertEqualsWithDelta(100000, $this->billed(), 0.01);
    }

    public function test_by_area_is_proportional_and_a_missing_area_is_an_explicit_error(): void
    {
        $this->expense(['amount' => 300000, 'split_method' => 'by_area'])->assertCreated();
        $this->assertEqualsWithDelta(50000, $this->billFor('1'), 0.01);
        $this->assertEqualsWithDelta(150000, $this->billFor('10'), 0.01);

        $this->units['2']->forceFill(['area' => 0])->save();
        $refused = $this->expense(['amount' => 300000, 'split_method' => 'by_area'])->assertStatus(422)->assertJsonValidationErrors('split_method');
        $this->assertStringContainsString('2', $refused->json('message'));
    }

    public function test_a_custom_split_must_add_up_exactly_and_stay_in_this_complex(): void
    {
        $shares = fn (array $map) => array_map(fn ($n, $a) => ['unit_id' => $this->units[$n]->id, 'amount' => $a], array_keys($map), $map);

        $this->expense(['amount' => 100000, 'split_method' => 'custom', 'shares' => $shares(['1' => 30000, '2' => 60000])])
            ->assertStatus(422)->assertJsonValidationErrors('shares');
        $this->expense(['amount' => 100000, 'split_method' => 'custom', 'shares' => [
            ['unit_id' => $this->units['1']->id, 'amount' => 50000], ['unit_id' => $this->units['1']->id, 'amount' => 50000],
        ]])->assertStatus(422);

        $foreign = Unit::factory()->create(['complex_id' => Complex::factory()->create()->id]);
        $this->expense(['amount' => 100000, 'split_method' => 'custom', 'shares' => [['unit_id' => $foreign->id, 'amount' => 100000]]])
            ->assertStatus(422);
        $this->assertSame(0, Expense::withoutGlobalScopes()->count());

        $this->expense(['amount' => 100000, 'split_method' => 'custom', 'shares' => $shares(['1' => 10000, '2' => 20000, '10' => 70000])])->assertCreated();
        $this->assertEqualsWithDelta(70000, $this->billFor('10'), 0.01);
        $this->assertEqualsWithDelta(100000, $this->billed(), 0.01);
    }

    public function test_selected_units_and_a_reasoned_exemption_apply_to_this_expense_only(): void
    {
        $this->expense(['amount' => 90000, 'split_method' => 'by_unit_count', 'target_units' => [$this->units['1']->id, $this->units['2']->id]])->assertCreated();
        $this->expense(['amount' => 60000, 'split_method' => 'by_unit_count', 'exempt' => [['unit_id' => $this->units['1']->id, 'reason' => 'واحدِ خالیِ تعمیری']]])->assertCreated();

        $this->expense(['amount' => 10, 'split_method' => 'by_unit_count', 'exempt' => [['unit_id' => $this->units['1']->id]]])->assertStatus(422);

        // واحدِ ۱: سهمِ هزینه‌ی اول (۴۵٬۰۰۰)، معاف از دومی؛ واحدِ ۱۰: فقط دومی (۳۰٬۰۰۰)
        $this->assertEqualsWithDelta(45000, $this->billFor('1'), 0.01);
        $this->assertEqualsWithDelta(30000, $this->billFor('10'), 0.01);
        $this->assertEqualsWithDelta(150000, $this->billed(), 0.01);
    }

    public function test_the_expense_type_is_recorded_and_other_needs_a_description(): void
    {
        $this->expense(['expense_type' => 'other'])->assertStatus(422)->assertJsonValidationErrors('description');
        $this->expense(['expense_type' => 'elevator'])->assertCreated();

        $this->assertSame('elevator', Expense::withoutGlobalScopes()->sole()->expense_type);
        $this->assertSame('آسانسور', $this->actingAs($this->manager)->getJson('/api/v1/finance?period='.$this->period)->json('expenses.0.typeLabel'));
    }

    public function test_a_standing_charge_rule_cannot_be_custom(): void
    {
        $this->actingAs($this->manager)->postJson('/api/v1/charge-rules', [
            'name' => 'سفارشی', 'type' => 'custom', 'category' => 'owner', 'pool_amount' => 1000,
        ])->assertStatus(422);
    }

    /* ── کمکی ───────────────────────────────────────────────────────────── */

    /** @param array<string, mixed> $overrides */
    private function expense(array $overrides = []): TestResponse
    {
        return $this->actingAs($this->manager)->postJson('/api/v1/finance/expenses', [
            'title' => 'هزینه', 'amount' => 100000, 'category' => 'owner', 'period' => $this->period, ...$overrides,
        ]);
    }

    private function billFor(string $number): float
    {
        app(BillGenerator::class)->generate($this->complex, $this->period);

        return (float) Bill::withoutGlobalScopes()->where('unit_id', $this->units[$number]->id)->where('period', $this->period)->value('total_amount');
    }

    private function billed(): float
    {
        app(BillGenerator::class)->generate($this->complex, $this->period);

        return (float) Bill::withoutGlobalScopes()->where('complex_id', $this->complex->id)->where('period', $this->period)->sum('total_amount');
    }
}
