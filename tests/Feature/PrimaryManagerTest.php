<?php

namespace Tests\Feature;

use App\Enums\ManagerPermission;
use App\Enums\PlanTier;
use App\Enums\ResidentRelation;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Complex;
use App\Models\ComplexMembership;
use App\Models\Expense;
use App\Models\ManagerTransfer;
use App\Models\Unit;
use App\Models\User;
use App\Services\Account\ManagerAuthority;
use App\Services\Account\MembershipLedger;
use App\Services\Units\TenureService;
use App\Support\Jalali;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\TestPlans;
use Tests\TestCase;

/**
 * مدیرِ اصلی، مجوزِ مدیرِ فرعی، صفِ تأییدِ هزینه و انتقالِ مدیریتِ اصلی (مرحلهٔ ۱۴/۱؛ سندِ مدیر ۱۰ و ۱۳.۴؛ تصمیم‌های
 * پ۴، پ۵، پ۱۱ و د-۳).
 */
class PrimaryManagerTest extends TestCase
{
    use RefreshDatabase;

    private Complex $complex;

    private User $primary;

    private User $sub;

    protected function setUp(): void
    {
        parent::setUp();

        $this->complex = Complex::factory()->create(['name' => 'مجتمع اصلی']);
        TestPlans::subscribe($this->complex, PlanTier::Advanced);
        $this->primary = $this->manager('09120000001');
        $this->sub = $this->invitedManager('09120000002');
    }

    /* ── مدیرِ اصلی ─────────────────────────────────────────────────────── */

    public function test_the_first_manager_is_primary_and_the_database_refuses_a_second(): void
    {
        $authority = app(ManagerAuthority::class);

        $this->assertTrue($authority->isPrimary($this->primary, $this->complex->id));
        $this->assertFalse($authority->isPrimary($this->sub, $this->complex->id));
        $this->assertSame($this->primary->id, $authority->primaryOf($this->complex->id)?->id);

        $this->expectException(UniqueConstraintViolationException::class);
        DB::table('complex_memberships')->where('user_id', $this->sub->id)
            ->update(['is_primary' => true, 'primary_key' => (string) $this->complex->id]);
    }

    public function test_an_invited_sub_manager_starts_with_no_permission(): void
    {
        $this->assertSame([], app(ManagerAuthority::class)->permissionsOf($this->sub, $this->complex->id));
        $this->assertSame(ManagerPermission::values(), app(ManagerAuthority::class)->permissionsOf($this->primary, $this->complex->id));
    }

    /** ساختِ مستقیم (داده‌ی نمونه و ابزارِ آزمون، نه دعوت) همان قاعده‌ی مهاجرت را دارد: مدیرِ دوم همه‌ی مجوزها */
    public function test_a_directly_seeded_second_manager_keeps_every_permission(): void
    {
        $user = User::factory()->create(['complex_id' => null, 'role' => UserRole::Owner, 'is_active' => true, 'phone' => '09120000009']);
        app(MembershipLedger::class)->start($user, $this->complex, UserRole::ComplexAdmin, ComplexMembership::SOURCE_DIRECT);

        $this->assertSame(ManagerPermission::values(), app(ManagerAuthority::class)->permissionsOf($user->fresh(), $this->complex->id));
        $this->as($user)->getJson('/api/v1/units')->assertOk();
    }

    public function test_when_the_primary_membership_ends_the_oldest_manager_takes_over(): void
    {
        app(MembershipLedger::class)->end($this->primary, ComplexMembership::END_REMOVED, null, $this->complex->id);

        $this->assertTrue(app(ManagerAuthority::class)->isPrimary($this->sub, $this->complex->id));
    }

    public function test_existing_complexes_get_the_buyer_as_primary_and_everyone_else_every_permission(): void
    {
        $complex = Complex::factory()->create();
        $first = $this->manager('09121110001', $complex);
        $buyer = $this->manager('09121110002', $complex);
        DB::table('subscriptions')->insert([
            'complex_id' => $complex->id, 'user_id' => $buyer->id, 'plan' => 'pro', 'status' => 'active', 'method' => 'online',
            'amount' => 1, 'months' => 1, 'starts_at' => now(), 'ends_at' => now()->addMonth(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        // وضعیتِ پیش از ۱۴/۱: هیچ اصلی، هیچ مجوز
        DB::table('complex_memberships')->where('complex_id', $complex->id)
            ->update(['is_primary' => false, 'primary_key' => null, 'permissions' => null]);

        $migration = require base_path('database/migrations/2026_11_01_000004_primary_manager_permissions_and_expense_approval.php');
        (fn () => $this->backfillPrimaries())->call($migration);

        $authority = app(ManagerAuthority::class);
        $this->assertTrue($authority->isPrimary($buyer, $complex->id), 'خریدار اصلی نشد.');
        $this->assertSame(ManagerPermission::values(), $authority->permissionsOf($first, $complex->id), 'مدیرِ قدیمی دسترسی از دست داد.');
    }

    /* ── مجوزِ مدیرِ فرعی ──────────────────────────────────────────────── */

    public function test_a_sub_manager_reaches_only_what_was_granted_and_revocation_is_immediate(): void
    {
        $this->as($this->sub)->getJson('/api/v1/bills')->assertForbidden()->assertJsonPath('permission', 'bills');
        $this->as($this->sub)->getJson('/api/v1/units')->assertForbidden();

        $this->grant([ManagerPermission::Bills->value, ManagerPermission::ResidentsView->value]);
        $this->as($this->sub)->getJson('/api/v1/bills')->assertOk();
        $this->as($this->sub)->getJson('/api/v1/units')->assertOk();
        // دیدن ≠ تغییر (۱۰.۲)
        $this->as($this->sub)->postJson('/api/v1/units', ['unit_number' => '۹'])->assertForbidden();
        $this->as($this->sub)->getJson('/api/v1/payments')->assertForbidden();

        $this->grant([]);
        $this->as($this->sub)->getJson('/api/v1/bills')->assertForbidden();

        $this->assertSame(2, AuditLog::where('action', 'manager.permissions_changed')->count());
    }

    public function test_only_the_primary_manages_managers_settings_money_accounts_and_the_plan(): void
    {
        $this->grant(ManagerPermission::values());
        $sub = $this->as($this->sub)->withConfirmedPassword();

        $sub->putJson("/api/v1/managers/{$this->primary->id}/permissions", ['permissions' => []])->assertForbidden();
        $this->as($this->sub)->withConfirmedPassword()->postJson('/api/v1/managers', ['phone' => '09129998877'])->assertForbidden();
        $this->as($this->sub)->withConfirmedPassword()->deleteJson("/api/v1/managers/{$this->primary->id}")->assertForbidden();
        $this->as($this->sub)->putJson('/api/v1/settings', [])->assertForbidden();
        $this->as($this->sub)->getJson('/api/v1/settlement-account')->assertForbidden();
        $this->as($this->sub)->getJson('/api/v1/backups')->assertForbidden();
        $this->as($this->sub)->withConfirmedPassword()->postJson('/api/v1/managers/transfer', ['user_id' => $this->primary->id])->assertForbidden();
        $this->as($this->sub)->post('/subscription/checkout', ['plan' => 'test-advanced', 'months' => 12])->assertForbidden();

        $this->assertTrue(app(ManagerAuthority::class)->isPrimary($this->primary, $this->complex->id));
    }

    public function test_the_primary_cannot_be_given_or_stripped_of_permissions(): void
    {
        $this->as($this->primary)->withConfirmedPassword()
            ->putJson("/api/v1/managers/{$this->primary->id}/permissions", ['permissions' => []])
            ->assertStatus(422);
        $this->as($this->primary)->withConfirmedPassword()
            ->putJson("/api/v1/managers/{$this->sub->id}/permissions", ['permissions' => ['everything']])
            ->assertStatus(422);
    }

    /* ── صفِ تأییدِ هزینه (د-۳) ───────────────────────────────────────── */

    public function test_a_sub_managers_expense_waits_for_the_primary_and_counts_only_after_approval(): void
    {
        $this->grant([ManagerPermission::Expenses->value, ManagerPermission::Reports->value]);

        $this->as($this->sub)->postJson('/api/v1/finance/expenses', $this->expense(300000))
            ->assertCreated()->assertJsonPath('approvalStatus', Expense::PENDING);
        $this->assertSame(0.0, (float) $this->as($this->sub)->getJson('/api/v1/finance')->json('expenseTotal'), 'هزینه‌ی در انتظار اثرِ مالی گذاشت.');

        $queue = $this->as($this->primary)->getJson('/api/v1/finance/expenses/pending')->assertOk();
        $this->assertTrue($queue->json('canDecide'));
        $id = $queue->json('pending.0.id');

        // مدیرِ فرعی تصمیم نمی‌گیرد
        $this->as($this->sub)->postJson("/api/v1/finance/expenses/{$id}/approve")->assertForbidden();

        $this->as($this->primary)->postJson("/api/v1/finance/expenses/{$id}/approve")->assertOk();
        $this->as($this->primary)->postJson("/api/v1/finance/expenses/{$id}/approve")->assertStatus(409);
        $this->assertSame(300000.0, (float) $this->as($this->primary)->getJson('/api/v1/finance')->json('expenseTotal'));
        $this->assertSame(1, AuditLog::where('action', 'expense.approved')->count());
    }

    public function test_a_rejected_expense_needs_a_reason_and_never_counts(): void
    {
        $this->grant([ManagerPermission::Expenses->value]);
        $this->as($this->sub)->postJson('/api/v1/finance/expenses', $this->expense(50000))->assertCreated();
        $id = Expense::withoutGlobalScope(Expense::APPROVAL_SCOPE)->sole()->id;

        $this->as($this->primary)->postJson("/api/v1/finance/expenses/{$id}/reject", [])->assertStatus(422);
        $this->as($this->primary)->postJson("/api/v1/finance/expenses/{$id}/reject", ['reason' => 'فاکتور ندارد'])->assertOk();

        $this->assertSame(0, Expense::count());
        $mine = $this->as($this->sub)->getJson('/api/v1/finance/expenses/pending')->assertOk();
        $this->assertFalse($mine->json('canDecide'));
        $this->assertSame('ردشده', $mine->json('decided.0.statusLabel'));
        $this->assertSame('فاکتور ندارد', $mine->json('decided.0.note'));
    }

    public function test_the_primarys_own_expense_is_recorded_directly(): void
    {
        $this->as($this->primary)->postJson('/api/v1/finance/expenses', $this->expense(70000))
            ->assertCreated()->assertJsonPath('approvalStatus', Expense::APPROVED);

        $this->assertSame(1, Expense::count());
    }

    /* ── انتقالِ مدیریتِ اصلی (پ۵) ─────────────────────────────────────── */

    public function test_both_sides_confirm_with_their_own_code_and_the_roles_swap_atomically(): void
    {
        $resident = $this->resident('09123334444');
        $transfer = $this->startTransfer($resident);

        // کدِ طرفِ دیگر به کارِ این طرف نمی‌آید (کد پیش از `as()` گرفته می‌شود: `codeFor` خودش کاربر را عوض می‌کند)
        $primaryCode = $this->codeFor($this->primary, $transfer);
        $this->as($resident)->postJson("/api/v1/manager-transfer/{$transfer}/confirm", [
            'code' => $primaryCode, 'previous_role' => 'sub_manager',
        ])->assertStatus(422);

        $primaryCode = $this->codeFor($this->primary, $transfer);
        $this->as($this->primary)->postJson("/api/v1/manager-transfer/{$transfer}/confirm", ['code' => $primaryCode])
            ->assertOk()->assertJsonPath('transfer.status', ManagerTransfer::PENDING);
        $this->assertTrue(app(ManagerAuthority::class)->isPrimary($this->primary, $this->complex->id), 'پیش از تأییدِ دوم جابه‌جا شد.');

        $residentCode = $this->codeFor($resident, $transfer);
        $this->as($resident)->postJson("/api/v1/manager-transfer/{$transfer}/confirm", [
            'code' => $residentCode, 'previous_role' => 'sub_manager',
        ])->assertOk()->assertJsonPath('transfer.status', ManagerTransfer::COMPLETED);

        $authority = app(ManagerAuthority::class);
        $this->assertTrue($authority->isPrimary($resident, $this->complex->id));
        $this->assertFalse($authority->isPrimary($this->primary, $this->complex->id));
        $this->assertSame(ManagerPermission::values(), $authority->permissionsOf($this->primary, $this->complex->id));
        $this->assertSame(1, ComplexMembership::withoutGlobalScopes()->where('complex_id', $this->complex->id)->where('is_primary', true)->count());
        $this->assertSame(1, AuditLog::where('action', 'manager.primary_transferred')->count());
    }

    public function test_the_previous_primary_can_become_a_plain_resident_only_with_a_unit(): void
    {
        $successor = $this->sub;
        $transfer = $this->startTransfer($successor);
        $this->confirmBoth($transfer, $successor, 'resident')->assertStatus(422)->assertJsonPath('code', 'manager.transfer_no_unit');
        $this->assertTrue(app(ManagerAuthority::class)->isPrimary($this->primary, $this->complex->id), 'تغییرِ نیمه‌کاره ماند.');

        $unit = Unit::factory()->create(['complex_id' => $this->complex->id, 'unit_number' => '۴']);
        app(TenureService::class)->open($unit, $this->primary, ResidentRelation::Owner, 100, now()->subYear());
        $this->confirmBoth($transfer, $successor, 'resident')->assertOk();

        $this->assertSame(UserRole::Owner, ComplexMembership::withoutGlobalScopes()->live()
            ->where('user_id', $this->primary->id)->where('complex_id', $this->complex->id)->value('role'));
        $this->assertTrue(app(ManagerAuthority::class)->isPrimary($successor, $this->complex->id));
    }

    public function test_a_stale_expired_or_foreign_transfer_changes_nothing(): void
    {
        $resident = $this->resident('09123335555');
        $transfer = $this->startTransfer($resident);

        // انتقالِ بازِ دوم پذیرفته نیست
        $this->as($this->primary)->withConfirmedPassword()->postJson('/api/v1/managers/transfer', ['user_id' => $this->sub->id])->assertStatus(409);

        // شخصِ سوم: نیست
        $this->as($this->sub)->postJson("/api/v1/manager-transfer/{$transfer}/confirm", ['code' => '123456'])->assertNotFound();

        // گیرنده رفت: تأییدِ دوم ۴۰۹ و هیچ تغییری
        $primaryCode = $this->codeFor($this->primary, $transfer);
        $this->as($this->primary)->postJson("/api/v1/manager-transfer/{$transfer}/confirm", ['code' => $primaryCode])->assertOk();
        app(MembershipLedger::class)->end($resident, ComplexMembership::END_REMOVED, null, $this->complex->id);
        $this->assertTrue(app(ManagerAuthority::class)->isPrimary($this->primary, $this->complex->id));

        // مهلت گذشت: بسته
        $this->travel(ManagerTransfer::TTL_MINUTES + 1)->minutes();
        $this->as($this->primary)->getJson('/api/v1/manager-transfer')->assertOk()->assertJsonPath('transfer', null);
        $this->assertSame(ManagerTransfer::EXPIRED, ManagerTransfer::withoutGlobalScopes()->find($transfer)->status);
    }

    /* ── کمکی ───────────────────────────────────────────────────────────── */

    private function manager(string $phone, ?Complex $complex = null): User
    {
        return User::factory()->create([
            'complex_id' => ($complex ?? $this->complex)->id, 'role' => UserRole::ComplexAdmin, 'is_active' => true, 'phone' => $phone,
        ]);
    }

    /** مدیرِ فرعی از راهِ جریانِ محصول (دعوت ← پذیرش) — بی مجوز */
    private function invitedManager(string $phone): User
    {
        $user = User::factory()->create(['complex_id' => null, 'role' => UserRole::Owner, 'is_active' => true, 'phone' => $phone]);
        app(MembershipLedger::class)->start($user, $this->complex, UserRole::ComplexAdmin, ComplexMembership::SOURCE_INVITATION);

        return $user->fresh();
    }

    private function resident(string $phone): User
    {
        $user = User::factory()->create(['complex_id' => $this->complex->id, 'role' => UserRole::Owner, 'is_active' => true, 'phone' => $phone]);
        $unit = Unit::factory()->create(['complex_id' => $this->complex->id, 'unit_number' => substr($phone, -3)]);
        app(TenureService::class)->open($unit, $user, ResidentRelation::Owner, 100, now()->subYear());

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

    private function startTransfer(User $target): int
    {
        return (int) $this->as($this->primary)->withConfirmedPassword()
            ->postJson('/api/v1/managers/transfer', ['user_id' => $target->id])->assertCreated()->json('transfer.id');
    }

    private function codeFor(User $party, int $transfer): string
    {
        DB::table('otp_codes')->delete();

        return (string) $this->as($party)->postJson("/api/v1/manager-transfer/{$transfer}/code")->assertOk()->json('devCode');
    }

    private function confirmBoth(int $transfer, User $target, string $previousRole): TestResponse
    {
        $row = ManagerTransfer::withoutGlobalScopes()->find($transfer);
        if ($row->from_confirmed_at === null) {
            $code = $this->codeFor($this->primary, $transfer);
            $this->as($this->primary)->postJson("/api/v1/manager-transfer/{$transfer}/confirm", ['code' => $code])->assertOk();
        }

        $code = $this->codeFor($target, $transfer);

        return $this->as($target)->postJson("/api/v1/manager-transfer/{$transfer}/confirm", [
            'code' => $code, 'previous_role' => $previousRole,
        ]);
    }

    /** @return array<string, mixed> */
    private function expense(int $amount): array
    {
        return ['title' => 'تعمیر پمپ', 'amount' => $amount, 'category' => 'owner', 'period' => Jalali::currentPeriod()];
    }
}
