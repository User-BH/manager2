<?php

namespace Tests\Feature;

use App\Enums\PlanTier;
use App\Enums\UserRole;
use App\Models\Complex;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\TestPlans;
use Tests\TestCase;

/** صندوقِ ساختمان بازنشسته است (ت-۱): مسیر و قابلیتی ندارد و ردیف‌های قدیمی می‌مانند. هزینه و درآمد: `LedgerTest`. */
class BuildingFundTest extends TestCase
{
    use RefreshDatabase;

    private Complex $complex;

    private User $primary;

    protected function setUp(): void
    {
        parent::setUp();

        // هزینه و درآمد قابلیتِ حرفه‌ای **تجاری**‌اند (ماتریسِ ۱۶)
        $this->complex = Complex::factory()->commercial()->create();
        TestPlans::subscribe($this->complex, PlanTier::Advanced);
        $this->primary = User::factory()->create(['complex_id' => $this->complex->id, 'role' => UserRole::ComplexAdmin, 'is_active' => true, 'phone' => '09120000001']);
    }

    public function test_the_retired_fund_has_no_route_and_keeps_its_rows(): void
    {
        DB::table('fund_entries')->insert([
            'complex_id' => $this->complex->id, 'kind' => 'opening', 'direction' => 'in', 'amount' => 1000,
            'reason' => 'افتتاحیه', 'occurred_on' => now()->toDateString(), 'status' => 'posted', 'requested_by' => $this->primary->id,
        ]);

        $this->as($this->primary)->getJson('/api/v1/fund')->assertNotFound();
        $this->as($this->primary)->postJson('/api/v1/fund/entries', [])->assertNotFound();
        $this->assertSame(1, DB::table('fund_entries')->count());
        $this->assertNotContains('building_fund', $this->as($this->primary)->getJson('/api/v1/me')->json('user.entitlements'));
    }

    private function as(User $user): static
    {
        $this->flushSession();

        return $this->actingAs(User::withoutGlobalScopes()->findOrFail($user->id));
    }
}
