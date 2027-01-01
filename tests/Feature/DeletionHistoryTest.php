<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Complex;
use App\Models\DeletionRecord;
use App\Models\User;
use App\Services\Auth\PasswordConfirmation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** «حذف شده‌ها» ِ سوپر ادمین («جزئیات ۸»، بندِ ۱) */
class DeletionHistoryTest extends TestCase
{
    use RefreshDatabase;

    private Complex $complex;

    private User $admin;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();
        $this->complex = Complex::factory()->create(['name' => 'برج نور']);
        $this->admin = User::factory()->create(['complex_id' => null, 'role' => UserRole::SuperAdmin, 'is_active' => true, 'name' => 'ادمین ساکنا']);
        $this->manager = User::factory()->create(['complex_id' => $this->complex->id, 'role' => UserRole::ComplexAdmin, 'is_active' => true, 'name' => 'پریسا رادان', 'phone' => '09120001122']);
    }

    private function asAdmin(?User $admin = null): self
    {
        return $this->actingAs($admin ?? $this->admin)->withSession([PasswordConfirmation::KEY => now()->timestamp]);
    }

    public function test_a_deleted_user_stays_in_the_history_with_the_exact_time(): void
    {
        // ۱۴۰۵/۱۰/۱۱ ساعت ۱۹:۲۰ به وقتِ تهران
        Carbon::setTestNow('2027-01-01 15:50:00');
        $this->asAdmin()->deleteJson('/api/v1/system/members/'.$this->manager->id)->assertOk();

        $this->asAdmin()->getJson('/api/v1/system/members/deleted')->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.name', 'پریسا رادان')
            ->assertJsonPath('data.0.phone', '09120001122')
            ->assertJsonPath('data.0.deletedAt', '۱۴۰۵/۱۰/۱۱ ۱۹:۲۰')
            ->assertJsonPath('data.0.deletedBy', 'ادمین ساکنا')
            ->assertJsonPath('data.0.complexes.0.name', 'برج نور');
    }

    public function test_a_deleted_complex_keeps_its_manager_and_reason(): void
    {
        $this->asAdmin()->deleteJson('/api/v1/system/complexes/'.$this->complex->id, ['reason' => 'به درخواست مدیر'])->assertOk();

        $this->asAdmin()->getJson('/api/v1/system/complexes/deleted')->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.name', 'برج نور')
            ->assertJsonPath('data.0.manager', 'پریسا رادان')
            ->assertJsonPath('data.0.members', 1)
            ->assertJsonPath('data.0.reason', 'به درخواست مدیر');
        $this->asAdmin()->getJson('/api/v1/system/complexes?status=closed')->assertJsonPath('meta.total', 1);
    }

    public function test_month_year_and_search_narrow_the_history(): void
    {
        $row = fn (string $name, string $at): DeletionRecord => DeletionRecord::create(['kind' => DeletionRecord::USER, 'subject_id' => 1, 'name' => $name, 'deleted_at' => $at]);
        $row('اول دی', '2026-12-21 20:31:00'); // ۱۴۰۵/۱۰/۰۱ ۰۰:۰۱
        $row('آخر آذر', '2026-12-21 20:29:00'); // ۱۴۰۵/۰۹/۳۰ ۲۳:۵۹
        $row('پارسال', '2026-01-10 10:00:00'); // ۱۴۰۴/۱۰

        $names = fn (string $query): array => array_column($this->asAdmin()->getJson('/api/v1/system/members/deleted?'.$query)->assertOk()->json('data'), 'name');
        $this->assertSame(['اول دی', 'آخر آذر', 'پارسال'], $names(''));
        $this->assertSame(['اول دی'], $names('date=1405-10'));
        $this->assertSame(['اول دی', 'آخر آذر'], $names('date=1405'));
        $this->assertSame(['پارسال'], $names('q='.urlencode('پارسال')));
        $this->asAdmin()->getJson('/api/v1/system/members/deleted?date=1405-13')->assertStatus(422);
    }

    public function test_the_demo_admin_and_the_real_admin_do_not_see_each_others_history(): void
    {
        $demo = User::factory()->create(['complex_id' => null, 'role' => UserRole::SuperAdmin, 'is_active' => true]);
        $demo->forceFill(['is_demo' => true])->save();
        DeletionRecord::create(['kind' => DeletionRecord::USER, 'subject_id' => 1, 'name' => 'نمونه', 'is_demo' => true, 'deleted_at' => now()]);

        $this->asAdmin()->getJson('/api/v1/system/members/deleted')->assertJsonPath('meta.total', 0);
        $this->asAdmin($demo)->getJson('/api/v1/system/members/deleted')->assertJsonPath('data.0.name', 'نمونه');
        $this->actingAs($this->manager)->getJson('/api/v1/system/members/deleted')->assertForbidden();
    }

    public function test_deletions_before_the_table_are_brought_in(): void
    {
        $migration = require database_path('migrations/2027_01_11_000001_create_deletion_records_table.php');
        $migration->down();
        DB::table('audit_logs')->insert(['user_id' => $this->admin->id, 'action' => 'member.erased', 'description' => 'x', 'created_at' => '2026-12-01 08:00:00',
            'properties' => json_encode(['user_id' => 77, 'name' => 'قدیمی', 'phone' => '09121112233', 'role' => 'owner'])]);
        DB::table('complexes')->where('id', $this->complex->id)->update(['closed_at' => '2026-12-02 08:00:00', 'suspension_reason' => 'دلیل']);
        $migration->up();

        $this->asAdmin()->getJson('/api/v1/system/members/deleted')->assertJsonPath('data.0.name', 'قدیمی')->assertJsonPath('data.0.deletedBy', 'ادمین ساکنا');
        $this->asAdmin()->getJson('/api/v1/system/complexes/deleted')->assertJsonPath('data.0.manager', 'پریسا رادان')->assertJsonPath('data.0.reason', 'دلیل');
    }
}
