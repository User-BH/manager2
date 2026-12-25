<?php

namespace Tests\Feature;

use App\Enums\PlanTier;
use App\Enums\ResidentRelation;
use App\Enums\UserRole;
use App\Models\Complex;
use App\Models\Unit;
use App\Models\User;
use App\Services\Units\TenureService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\TestPlans;
use Tests\TestCase;

/**
 * ترتیبِ قفل‌های داشبورد (مرحلهٔ ۱۶ · فاز ۱؛ `DashboardLock` و `dashboard-lock`): اطلاعاتِ شخصی ← انقضای اشتراک ←
 * اطلاعاتِ مجتمع/واحد ← ناسازگاریِ ظرفیت (فقط مدیر). هر بار فقط نخستین قفل اثر دارد؛ رفعِ هر قفل بی هیچ کارِ دیگری
 * قفلِ بعدی را نشان می‌دهد (بازسنجیِ خودکار، چیزی ذخیره نمی‌شود).
 */
class DashboardLockTest extends TestCase
{
    use RefreshDatabase;

    private Complex $complex;

    private User $manager;

    private Unit $unit;

    protected function setUp(): void
    {
        parent::setUp();

        $this->complex = Complex::factory()->create();
        TestPlans::subscribe($this->complex, PlanTier::Advanced);
        $this->manager = User::factory()->create(['complex_id' => $this->complex->id, 'role' => UserRole::ComplexAdmin, 'is_active' => true, 'phone' => '09120001000']);
        $this->unit = Unit::factory()->create(['complex_id' => $this->complex->id, 'unit_number' => '1']);
    }

    public function test_the_locks_follow_the_documented_order_and_lift_one_by_one(): void
    {
        $this->manager->forceFill(['first_name' => null])->save();
        $this->expire();
        $this->complex->forceFill(['province' => null])->save();
        $this->complex->forceFill(['units_purchased' => 1])->save();
        $this->owner();
        $second = Unit::factory()->create(['complex_id' => $this->complex->id, 'unit_number' => '2']);
        app(TenureService::class)->open($second, User::factory()->create(['complex_id' => $this->complex->id, 'role' => UserRole::Tenant, 'is_active' => true]), ResidentRelation::Tenant);

        $this->assertLock('personal', 'account.incomplete');

        $this->manager->forceFill(['first_name' => 'مدیر'])->save();
        $this->assertLock('expired', 'subscription.expired');

        TestPlans::subscribe($this->complex, PlanTier::Advanced);
        $this->assertLock('complex_info', 'complex.incomplete');

        $this->complex->forceFill(['province' => 'تهران'])->save();
        $this->assertLock('capacity', 'complex.capacity_mismatch');

        $this->complex->forceFill(['units_purchased' => 2])->save();
        $this->assertNull($this->me($this->manager)->json('user.lock'));
        $this->as($this->manager)->getJson('/api/v1/bill-batches')->assertOk();
    }

    public function test_incomplete_personal_info_closes_every_dashboard_but_the_account(): void
    {
        $owner = $this->owner();
        $owner->forceFill(['last_name' => null])->save();

        $this->as($owner)->getJson('/api/v1/my-bills')->assertStatus(423)->assertJsonPath('code', 'account.incomplete');
        $this->as($owner)->getJson('/api/v1/dashboard')->assertStatus(423);
        $this->as($owner)->getJson('/api/v1/profile')->assertOk();
        $this->as($owner)->getJson('/api/v1/notifications')->assertOk();

        $lock = $this->me($owner)->json('user.lock');
        $this->assertSame(['نام خانوادگی'], $lock['details']['missing']);
        $this->assertStringContainsString('آدمک', $lock['message']);
        $this->assertSame('/profile', $lock['action']['path']);
        $this->assertContains('/profile', $lock['openPaths']);
        $this->assertNotContains('/dashboard', $lock['openPaths']);
    }

    /**
     * سندِ «اطلاعات کاربری» (۱۶/۴): هر پنج فیلد لازم‌اند، در هر داشبوردی — مدیر، واحد و اولیه — و اگر بعداً پاک شوند قفل
     * همان لحظه برمی‌گردد. کدِ ملیِ نامعتبرِ قدیمی «پر» شمرده نمی‌شود.
     */
    public function test_every_required_personal_field_locks_every_dashboard_and_clearing_one_locks_again(): void
    {
        $owner = $this->owner();
        $initial = User::factory()->create(['complex_id' => null, 'role' => UserRole::Owner, 'is_active' => true]);

        foreach (['first_name' => 'نام', 'last_name' => 'نام خانوادگی', 'phone' => 'شماره موبایل', 'birth_date' => 'تاریخ تولد', 'national_id' => 'کد ملی'] as $column => $label) {
            foreach ([$this->manager, $owner, $initial] as $account) {
                $value = $account->fresh()->getRawOriginal($column);
                $account->forceFill([$column => null])->save();
                $this->assertSame([$label], $this->me($account)->json('user.lock.details.missing'), $column);
                $account->forceFill([$column => $value])->save();
                $this->assertNotSame('personal', $this->me($account)->json('user.lock.code'), $column);
            }
        }

        $this->manager->forceFill(['national_id' => '1234567890'])->save();
        $this->assertSame(['کد ملی'], $this->me($this->manager)->json('user.lock.details.missing'));

        // از راهِ واقعی: تکمیل قفل را باز می‌کند و پاک‌کردن در همان فرم برمی‌گرداند
        $body = ['first_name' => 'مدیر', 'last_name' => 'نمونه', 'birth_date' => '1980-01-02'];
        $this->as($this->manager)->putJson('/api/v1/profile', [...$body, 'national_id' => '0012345679'])->assertOk()->assertJsonPath('profile.personalMissing', []);
        $this->as($this->manager)->getJson('/api/v1/units')->assertOk();
        $this->as($this->manager)->putJson('/api/v1/profile', [...$body, 'national_id' => null])->assertOk()->assertJsonPath('profile.personalMissing', ['کد ملی']);
        $this->as($this->manager)->getJson('/api/v1/units')->assertStatus(423)->assertJsonPath('code', 'account.incomplete');
    }

    public function test_an_expired_plan_keeps_the_data_reachable_only_through_overview_renewal_and_backup(): void
    {
        $owner = $this->owner();
        $this->expire();

        $this->as($this->manager)->getJson('/api/v1/bill-batches')->assertStatus(423)->assertJsonPath('code', 'subscription.expired');
        $this->as($this->manager)->getJson('/api/v1/announcements')->assertStatus(423);
        $this->as($this->manager)->getJson('/api/v1/dashboard')->assertOk();
        $this->as($this->manager)->getJson('/api/v1/subscription')->assertOk();
        $this->assertSame('/account', $this->me($this->manager)->json('user.lock.action.path'));

        // عضو تمدید نمی‌کند: پیامِ «با مدیر»، بی دکمه؛ بکاپِ واحدش باز است
        $this->as($owner)->getJson('/api/v1/my-bills')->assertStatus(423)->assertJsonPath('code', 'subscription.expired');
        $this->as($owner)->getJson('/api/v1/unit-exports')->assertOk();
        $this->assertNull($this->me($owner)->json('user.lock.action'));
    }

    public function test_an_incomplete_complex_leaves_only_the_overview_open(): void
    {
        $this->complex->forceFill(['address' => null])->save();

        $this->as($this->manager)->getJson('/api/v1/units')->assertStatus(423)
            ->assertJsonPath('code', 'complex.incomplete')->assertJsonPath('missing', ['آدرس کامل']);
        $this->as($this->manager)->getJson('/api/v1/dashboard')->assertOk();
        $this->as($this->manager)->getJson('/api/v1/sent-invitations')->assertOk();
        $this->as($this->manager)->getJson('/api/v1/complex/information')->assertOk();

        $menu = $this->states($this->manager);
        $this->assertSame('open', $menu['invitations']);
        $this->assertSame('blocked', $menu['residents']);
        $this->assertSame('blocked', $menu['bills']);
        $this->assertSame('open', $menu['support']);
    }

    public function test_a_capacity_mismatch_locks_finance_management_and_general_for_the_manager_only(): void
    {
        $owner = $this->owner();
        $second = User::factory()->create(['complex_id' => $this->complex->id, 'role' => UserRole::Owner, 'is_active' => true, 'name' => 'مالک دوم']);
        app(TenureService::class)->open($this->unit, $second, ResidentRelation::Owner, 50);
        $this->complex->forceFill(['units_purchased' => 1])->save();

        $response = $this->as($this->manager)->getJson('/api/v1/bill-batches')->assertStatus(423)->assertJsonPath('code', 'complex.capacity_mismatch');
        $issue = $response->json('issues.0');
        $this->assertSame('unit_roles', $issue['kind']);
        $this->assertSame('1', $issue['unit']);
        $this->assertContains('مالک دوم', $issue['people']);

        // مشخصات (ساکنین) باز است تا همان را اصلاح کند
        $this->as($this->manager)->getJson('/api/v1/units')->assertOk();
        $menu = $this->states($this->manager);
        $this->assertSame('open', $menu['residents']);
        $this->assertSame('blocked', $menu['services']);
        $this->assertSame('blocked', $menu['messenger']);

        // داشبوردِ واحد این خطا را هرگز نمی‌بیند
        $this->as($owner)->getJson('/api/v1/my-bills')->assertOk();
        $this->assertNull($this->me($owner)->json('user.lock'));
    }

    public function test_a_complex_bought_before_unit_counting_is_never_measured(): void
    {
        Unit::factory()->count(3)->create(['complex_id' => $this->complex->id]);
        $this->assertNull($this->complex->fresh()->units_purchased);

        $this->as($this->manager)->getJson('/api/v1/bill-batches')->assertOk();
    }

    public function test_the_super_admin_is_never_locked(): void
    {
        $admin = User::factory()->create(['complex_id' => null, 'role' => UserRole::SuperAdmin, 'is_active' => true]);
        $admin->forceFill(['first_name' => null])->save();

        $this->assertNull($this->me($admin)->json('user.lock'));
    }

    /* ── کمکی ───────────────────────────────────────────────────────────── */

    private function owner(): User
    {
        $owner = User::factory()->create(['complex_id' => $this->complex->id, 'role' => UserRole::Owner, 'is_active' => true, 'name' => 'مالک یک']);
        app(TenureService::class)->open($this->unit, $owner, ResidentRelation::Owner, 50);

        return $owner;
    }

    private function expire(): void
    {
        DB::table('subscriptions')->where('complex_id', $this->complex->id)
            ->update(['starts_at' => now()->subMonths(2), 'ends_at' => now()->subDay()]);
    }

    private function assertLock(string $lock, string $code): void
    {
        $this->assertSame($lock, $this->me($this->manager)->json('user.lock.code'), $lock);
        $this->as($this->manager)->getJson('/api/v1/messenger/conversations')
            ->assertStatus(423)->assertJsonPath('lock', $lock)->assertJsonPath('code', $code);
    }

    private function as(User $user): static
    {
        $this->flushSession();

        return $this->actingAs(User::withoutGlobalScopes()->findOrFail($user->id));
    }

    private function me(User $user): TestResponse
    {
        return $this->as($user)->getJson('/api/v1/me')->assertOk();
    }

    /** @return array<string, string> کلیدِ آیتم ← وضعیت */
    private function states(User $user): array
    {
        return collect($this->me($user)->json('user.menu.sections'))
            ->flatMap(fn (array $s) => $s['items'])->pluck('state', 'key')->all();
    }
}
