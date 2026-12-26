<?php

namespace Tests\Feature;

use App\Enums\PlanTier;
use App\Enums\ResidentRelation;
use App\Enums\UserRole;
use App\Models\Complex;
use App\Models\ComplexMembership;
use App\Models\Unit;
use App\Models\UnitDeclaration;
use App\Models\User;
use App\Notifications\CapacityFullNotification;
use App\Services\Account\MembershipLedger;
use App\Services\Dashboard\CapacityCheck;
use App\Services\Units\UnitDeclarations;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\TestPlans;
use Tests\TestCase;

/**
 * «ساکنین» طبقِ سندِ «جزئیات ۱»، بندِ ۱۲: غیرفعال کردنِ کاربر، حذف و فهرستِ حذف‌شده‌ها، سقفِ مدیرانِ اصلی، خبرِ پر شدنِ
 * ظرفیت، و این‌که داشبوردِ مدیر بی‌دلیل قفل نشود.
 */
class MemberDisableTest extends TestCase
{
    use RefreshDatabase;

    /** اعلام‌ها را خودِ آزمون می‌سازد */
    protected bool $membersDeclareUnits = false;

    private Complex $complex;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();
        $this->complex = Complex::factory()->create(['name' => 'برج یک']);
        $this->complex->forceFill(['units_purchased' => 2])->save();
        TestPlans::subscribe($this->complex, PlanTier::Advanced);
        $this->manager = $this->person(UserRole::ComplexAdmin, 'مدیر برج');
    }

    /* ── غیرفعال کردنِ کاربر ──────────────────────────────────────────────── */

    public function test_disabling_closes_everything_but_support_in_this_complex_only_and_can_be_undone(): void
    {
        $owner = $this->resident('آرش', '1', 'owner');
        $other = Complex::factory()->create(['name' => 'برج دو']);
        app(MembershipLedger::class)->start($owner, $other, UserRole::Owner, ComplexMembership::SOURCE_DIRECT, activate: false);
        $this->declare($owner, $other, '9', 'owner');

        $this->as($this->manager)->patchJson("/api/v1/residents/{$owner->id}/toggle-active")
            ->assertOk()->assertJsonPath('resident.isActive', false);

        // عضو می‌ماند و داشبوردش همان داشبوردِ واحد است
        $me = $this->as($owner)->getJson('/api/v1/me')->assertOk();
        $me->assertHeader('X-Sakena-Context', $this->complex->id.':owner:disabled');
        $this->assertSame(['unit', 'disabled'], [$me->json('user.dashboard'), $me->json('user.lock.code')]);
        $open = collect($me->json('user.menu.sections'))->flatMap(fn (array $s) => $s['items'])->where('state', 'open')->pluck('key')->all();
        $this->assertSame(['support'], $open);

        foreach (['dashboard', 'my-bills', 'my-unit/information', 'community-calendar', 'assistant/history', 'notifications', 'messenger/conversations', 'rules'] as $path) {
            $this->as($owner)->getJson('/api/v1/'.$path)->assertStatus(423)->assertJsonPath('code', 'membership.disabled');
        }
        foreach (['support/tickets', 'profile'] as $path) {
            $this->as($owner)->getJson('/api/v1/'.$path)->assertOk();
        }

        // داشبوردِ مجتمعِ دیگرش دست نخورده است
        $this->as($owner)->postJson('/api/v1/account/context', ['complex_id' => $other->id])->assertOk();
        $this->actingAs($owner->fresh())->getJson('/api/v1/my-bills')->assertOk();
        $this->actingAs($owner->fresh())->getJson('/api/v1/notifications')->assertOk();

        $this->as($this->manager)->patchJson("/api/v1/residents/{$owner->id}/toggle-active")->assertOk()->assertJsonPath('resident.isActive', true);
        $this->as($owner)->postJson('/api/v1/account/context', ['complex_id' => $this->complex->id])->assertOk();
        $this->actingAs($owner->fresh())->getJson('/api/v1/my-bills')->assertOk();
        $this->assertDatabaseHas('audit_logs', ['action' => 'membership.disabled', 'subject_id' => $owner->id]);
    }

    public function test_only_this_complexes_primary_manager_disables(): void
    {
        $owner = $this->resident('آرش', '1', 'owner');
        $tenant = $this->resident('بهار', '1', 'tenant');
        $stranger = User::factory()->create(['complex_id' => Complex::factory()->create()->id, 'role' => UserRole::ComplexAdmin, 'is_active' => true]);

        $this->as($tenant)->patchJson("/api/v1/residents/{$owner->id}/toggle-active")->assertForbidden();
        $this->as($stranger)->patchJson("/api/v1/residents/{$owner->id}/toggle-active")->assertForbidden();
        $this->assertNull($this->membership($owner)->disabled_at);
    }

    /* ── حذف و «کاربران حذف شده» ───────────────────────────────────────────── */

    public function test_a_removed_member_loses_the_dashboard_and_is_listed_with_the_details_of_that_moment(): void
    {
        $owner = $this->resident('آرش محمدی', '5ب', 'owner', '09121110000');
        $waiting = $this->resident('سارا', '5ب', 'owner', '09121110001');
        $this->travelTo(now('Asia/Tehran')->setTime(14, 35));

        $this->as($this->manager)->deleteJson("/api/v1/residents/{$owner->id}")->assertOk();

        $this->assertNull($owner->fresh()->complex_id);
        $this->assertNotContains($owner->id, array_column($this->as($this->manager)->getJson('/api/v1/residents')->json('data'), 'id'));

        // نام و شماره‌ی حساب بعداً عوض می‌شود؛ سابقه همان لحظه را نگه می‌دارد
        $owner->fresh()->forceFill(['first_name' => 'نام', 'last_name' => 'تازه', 'phone' => '09129999999'])->save();
        $row = $this->as($this->manager)->getJson('/api/v1/residents/removed')->assertOk()->assertJsonCount(1, 'data')->json('data.0');
        $this->assertSame(['آرش محمدی', '09121110000', '5ب', 'مالک', 'مدیر برج', false],
            [$row['name'], $row['phone'], $row['unit'], $row['roleLabel'], $row['removedBy'], $row['rejoined']]);
        $this->assertStringContainsString('۱۴:۳۵', $row['removedAt']);

        foreach (['محمدی' => 1, '0912111' => 1, '۵ب' => 1, 'مالک واحد ۵ب' => 1, 'سارا' => 0, '5' => 0] as $search => $count) {
            $this->as($this->manager)->getJson('/api/v1/residents/removed?search='.urlencode((string) $search))->assertOk()->assertJsonCount($count, 'data');
        }

        // فقط مدیرِ همین مجتمع
        $this->as($waiting)->getJson('/api/v1/residents/removed')->assertForbidden();
        $stranger = User::factory()->create(['complex_id' => Complex::factory()->create()->id, 'role' => UserRole::ComplexAdmin, 'is_active' => true]);
        $this->as($stranger)->getJson('/api/v1/residents/removed')->assertOk()->assertJsonCount(0, 'data');
    }

    /* ── ظرفیت ─────────────────────────────────────────────────────────────── */

    public function test_the_primary_managers_hear_once_when_the_last_seat_is_taken_and_the_next_person_never_enters(): void
    {
        Notification::fake();
        foreach ([['1', 'owner'], ['1', 'tenant'], ['2', 'owner']] as $i => [$unit, $relation]) {
            $this->resident('ساکن '.$i, $unit, $relation);
        }
        $code = (string) str((string) (string) $this->as($this->manager)->postJson('/api/v1/invite-link')->assertSuccessful()->json('link'))->after('#');

        $fourth = $this->registrant();
        $this->as($fourth)->postJson('/api/v1/join-link/enter', ['code' => $code])->assertCreated();
        Notification::assertSentToTimes($this->manager, CapacityFullNotification::class, 1);

        $fifth = $this->registrant();
        $this->as($fifth)->postJson('/api/v1/join-link/enter', ['code' => $code])->assertConflict()->assertJsonPath('code', 'membership.capacity_full');
        $this->assertNull($fifth->fresh()->complex_id);
        $this->assertFalse(ComplexMembership::withoutGlobalScopes()->where('user_id', $fifth->id)->exists());
        Notification::assertSentToTimes($this->manager, CapacityFullNotification::class, 1);
    }

    public function test_a_promoted_member_leaves_the_count_and_frees_both_the_seat_and_the_unit(): void
    {
        $owner = $this->resident('آرش', '1', 'owner');
        foreach ([['1', 'tenant'], ['2', 'owner'], ['2', 'tenant']] as $i => [$unit, $relation]) {
            $this->resident('ساکن '.$i, $unit, $relation);
        }
        $this->assertSame(0, app(CapacityCheck::class)->seatsLeft($this->complex->fresh()));

        $this->as($this->manager)->withSession(['auth.password_confirmed_at' => time()])->postJson("/api/v1/managers/{$owner->id}/primary")->assertOk();
        $this->assertSame(1, app(CapacityCheck::class)->seatsLeft($this->complex->fresh()));

        // نفرِ تازه همان جای خالی‌شده‌ی واحد ۱ را می‌گیرد و هیچ ناسازگاری نیست
        $newcomer = $this->resident('تازه‌وارد', '1', 'owner');
        $this->assertNotNull(UnitDeclaration::withoutGlobalScopes()->where('user_id', $newcomer->id)->sole()->unit_id);
        $this->assertSame([], app(CapacityCheck::class)->issues($this->complex->fresh()));
    }

    public function test_a_complex_has_at_most_five_primary_managers(): void
    {
        $this->complex->forceFill(['units_purchased' => 5])->save();
        foreach (range(1, 4) as $i) {
            $this->as($this->manager)->withSession(['auth.password_confirmed_at' => time()])->postJson('/api/v1/managers/'.$this->resident('مدیر '.$i, (string) $i, 'owner')->id.'/primary')->assertOk();
        }

        $sixth = $this->resident('ششمی', '5', 'owner');
        $this->as($this->manager)->withSession(['auth.password_confirmed_at' => time()])->postJson("/api/v1/managers/{$sixth->id}/primary")->assertConflict()->assertJsonPath('code', 'manager.primary_limit');
        $this->assertSame(UserRole::Owner, $this->membership($sixth)->role);
    }

    /** «الکی داشبوردِ مدیر قفل نشود»: شماره‌ی بزرگ، پسوندِ حرفی و واحدِ خالی‌شده ناسازگاری نیستند */
    public function test_the_manager_is_locked_only_for_real_mismatches_and_opens_at_once(): void
    {
        $a = $this->resident('آرش', '101', 'owner');
        $this->resident('بهار', '5', 'owner');
        $this->assertNull($this->lock());

        // ۵ و ۵ب دو واحدند؛ سومین شماره‌ی متفاوت از ظرفیتِ دو واحد می‌گذرد
        $c = $this->resident('کاوه', '5ب', 'owner');
        $lock = $this->lock();
        $this->assertSame('capacity', $lock['code']);
        $this->assertStringContainsString('3 شماره واحد متفاوت', $lock['details']['issues'][0]['message']);
        $this->assertSame('/residents', $lock['action']['path']);
        foreach (['community-calendar', 'assistant/history', 'bill-batches', 'announcements', 'messenger/conversations'] as $path) {
            $this->as($this->manager)->getJson('/api/v1/'.$path)->assertStatus(423)->assertJsonPath('code', 'complex.capacity_mismatch');
        }
        foreach (['dashboard', 'residents', 'phone-book', 'rules'] as $path) {
            $this->as($this->manager)->getJson('/api/v1/'.$path)->assertOk();
        }

        // خودِ ساکن اصلاح می‌کند: همان لحظه باز
        $this->declare($c, $this->complex, '5', 'tenant');
        $this->assertNull($this->lock());

        // ساکنِ ۱۰۱ می‌رود؛ ردیفِ واحدش برای سابقه می‌ماند ولی جای «۷» را نمی‌گیرد
        $this->as($this->manager)->deleteJson("/api/v1/residents/{$a->id}")->assertOk();
        $new = $this->resident('نو', '7', 'owner');
        $this->assertSame(3, Unit::withoutGlobalScopes()->where('complex_id', $this->complex->id)->count());
        $this->assertNotNull(UnitDeclaration::withoutGlobalScopes()->where('user_id', $new->id)->sole()->unit_id);
        $this->assertNull($this->lock());

        // سه نفر روی یک شماره
        $this->resident('سوم', '5', 'owner');
        $this->assertStringContainsString('از واحد 5، 3 نفر', $this->lock()['details']['issues'][0]['message']);
    }

    /** ثبتِ مدیر فقط برای خودِ مدیر است؛ فرمِ ساکن در داشبوردش همان می‌ماند */
    public function test_what_the_manager_registers_never_changes_the_residents_own_form(): void
    {
        $owner = $this->resident('آرش', '1', 'owner');
        $data = $this->as($this->manager)->getJson("/api/v1/residents/{$owner->id}/overview")->assertOk();
        $values = $data->json('sources.owner.values');
        $this->assertSame(80, $values['area']);

        $this->as($this->manager)->putJson("/api/v1/units/{$data->json('unit.id')}/information", [...$values, 'area' => 222])->assertOk();

        $this->as($this->manager)->getJson("/api/v1/residents/{$owner->id}/overview")
            ->assertJsonPath('registered.values.area', 222)->assertJsonPath('sources.owner.values.area', 80);
        $this->as($owner)->getJson('/api/v1/my-unit/information')->assertOk()->assertJsonPath('values.area', 80);
    }

    /* ── کمکی ──────────────────────────────────────────────────────────── */

    /** @return array<string, mixed>|null */
    private function lock(): ?array
    {
        return $this->as($this->manager)->getJson('/api/v1/me')->assertOk()->json('user.lock');
    }

    private function resident(string $name, string $unit, string $relation, ?string $phone = null): User
    {
        $user = $this->person($relation === 'owner' ? UserRole::Owner : UserRole::Tenant, $name, $phone);
        $this->declare($user, $this->complex, $unit, $relation);

        return $user->fresh();
    }

    private function declare(User $user, Complex $complex, string $unit, string $relation): void
    {
        app(UnitDeclarations::class)->save($user, $complex->fresh(), $unit, ResidentRelation::from($relation), [
            'floor' => 1, 'area' => 80, 'rooms_count' => 2, 'block' => '1', 'residents_count' => 2,
        ]);
    }

    private function person(UserRole $role, string $name, ?string $phone = null): User
    {
        return User::factory()->create(array_filter([
            'complex_id' => $this->complex->id, 'role' => $role, 'is_active' => true, 'name' => $name, 'phone' => $phone,
        ], fn ($v): bool => $v !== null));
    }

    private function registrant(): User
    {
        return User::factory()->create(['complex_id' => null, 'role' => UserRole::Tenant, 'is_active' => true]);
    }

    private function membership(User $user): ComplexMembership
    {
        return ComplexMembership::withoutGlobalScopes()->where('user_id', $user->id)->where('complex_id', $this->complex->id)->sole();
    }

    private function as(User $user): static
    {
        app(TenantContext::class)->set(null);
        $this->flushSession();

        return $this->actingAs(User::withoutGlobalScopes()->findOrFail($user->id));
    }
}
