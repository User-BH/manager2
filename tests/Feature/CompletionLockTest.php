<?php

namespace Tests\Feature;

use App\Enums\ComplexType;
use App\Enums\ResidentRelation;
use App\Enums\UserRole;
use App\Models\Bill;
use App\Models\Complex;
use App\Models\Unit;
use App\Models\User;
use App\Services\Completion\CompletionPolicy;
use App\Services\Units\TenureService;
use App\Support\Jalali;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * قفل‌های تکمیلِ اطلاعات (مرحلهٔ ۱۴/۱؛ تصمیمِ د-۵؛ سندِ مدیر ۴.۳–۴.۴، سندِ واحد ۱۴–۱۵.۲).
 *
 * سمتِ سرور و از خودِ داده: مسیرِ مستقیمِ API همان ۴۲۳ را می‌گیرد، پیام دقیقاً کمبود را می‌گوید، استثناها باز می‌مانند
 * تا کاربر گیر نکند، و خالی‌شدنِ دوباره‌ی فیلدِ لازم دوباره قفل می‌کند.
 */
class CompletionLockTest extends TestCase
{
    use RefreshDatabase;

    /** موضوعِ همین آزمون تکمیلِ اطلاعات است: واحد و مجتمع همان‌طور که ساخته می‌شوند (۱۴/۱) */
    protected bool $completeByDefault = false;

    private Complex $complex;

    private User $manager;

    private Unit $unit;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->complex = Complex::factory()->create(['name' => 'مجتمع تکمیل']);
        $this->manager = User::factory()->create(['complex_id' => $this->complex->id, 'role' => UserRole::ComplexAdmin, 'is_active' => true]);
        $this->unit = Unit::factory()->create(['complex_id' => $this->complex->id, 'unit_number' => '۱۲']);
        $this->owner = User::factory()->create(['complex_id' => $this->complex->id, 'role' => UserRole::Owner, 'is_active' => true]);
        app(TenureService::class)->open($this->unit, $this->owner, ResidentRelation::Owner, 100, now()->subYear());
    }

    /* ── مجتمع ───────────────────────────────────────────────────────────── */

    public function test_an_incomplete_complex_cannot_issue_bills_invite_or_send_sms_and_says_exactly_what_is_missing(): void
    {
        $this->complex->forceFill(['province' => null, 'address' => '  '])->save();

        $refused = $this->as($this->manager)->postJson('/api/v1/bill-batches', [])
            ->assertStatus(423)->assertJsonPath('code', 'complex.incomplete');
        $this->assertSame(['استان', 'آدرس کامل'], $refused->json('missing'));

        $this->as($this->manager)->postJson('/api/v1/residents', ['phone' => '09125556677', 'unit_id' => $this->unit->id, 'role' => 'owner'])->assertStatus(423);
        $this->as($this->manager)->postJson('/api/v1/join-link')->assertStatus(423);
        $this->as($this->manager)->postJson('/api/v1/sms-campaign')->assertStatus(423);

        // باز: فقط «نمای کلی» (۱۶/۱) — اطلاعات و تنظیماتِ مجتمع و پلن؛ «مدیران» در بخشِ مدیریت است و بسته
        $this->as($this->manager)->getJson('/api/v1/complex/information')->assertOk()->assertJsonPath('completion.missing', ['استان', 'آدرس کامل']);
        $this->as($this->manager)->getJson('/api/v1/settings')->assertOk();
        $this->as($this->manager)->getJson('/api/v1/subscription')->assertOk();
        $this->as($this->manager)->getJson('/api/v1/managers')->assertStatus(423);
        $this->assertSame(['استان', 'آدرس کامل'], $this->as($this->manager)->getJson('/api/v1/me')->json('user.completion.complexMissing'));
    }

    public function test_completing_the_complex_opens_it_and_emptying_a_field_locks_it_again(): void
    {
        $this->complex->forceFill(['city' => null])->save();
        $this->as($this->manager)->postJson('/api/v1/join-link')->assertStatus(423);

        $this->as($this->manager)->putJson('/api/v1/complex/information', [
            'name' => 'مجتمع تکمیل', 'address' => 'خیابان یک', 'province' => 'تهران', 'city' => 'تهران',
            'building_type' => 'tower', 'floors_count' => 12, 'blocks_count' => 1,
        ])->assertOk()->assertJsonPath('completion.missing', []);
        $this->as($this->manager)->postJson('/api/v1/join-link')->assertSuccessful();

        // خالی‌شدنِ دوباره (۴.۳): همان لحظه دوباره قفل — «نخستین تکمیل» چیزی را باز نگه نمی‌دارد
        $this->complex->forceFill(['city' => ''])->save();
        $this->as($this->manager)->postJson('/api/v1/join-link/rotate')->assertStatus(423);
    }

    /* ── واحد ────────────────────────────────────────────────────────────── */

    public function test_an_incomplete_unit_leaves_only_the_overview_and_the_15_1_exceptions_open(): void
    {
        $this->unit->forceFill(['rooms_count' => null, 'block' => null])->save();

        foreach (['/api/v1/my-bills', '/api/v1/messenger', '/api/v1/rules', '/api/v1/announcements', '/api/v1/search?q=x'] as $path) {
            $this->as($this->owner)->getJson($path)->assertStatus(423)
                ->assertJsonPath('code', 'unit.incomplete')->assertJsonPath('unitId', $this->unit->id);
        }
        $bill = Bill::withoutGlobalScopes()->create([
            'complex_id' => $this->complex->id, 'unit_id' => $this->unit->id, 'period' => Jalali::currentPeriod(),
            'base_amount' => 1000, 'total_amount' => 1000, 'paid_amount' => 0, 'due_date' => now()->addDays(5),
        ]);
        $this->as($this->owner)->post("/pay/{$bill->id}/online")->assertStatus(423);

        // ۱۵.۱: نمای کلی، خودِ فرم، حساب و امنیت، اعلان، پشتیبانی
        $this->as($this->owner)->getJson('/api/v1/dashboard')->assertOk();
        $this->as($this->owner)->getJson("/api/v1/units/{$this->unit->id}/information")->assertOk()
            ->assertJsonPath('completion.missing', ['تعداد اتاق', 'بلوک']);
        $this->as($this->owner)->getJson('/api/v1/profile')->assertOk();
        $this->as($this->owner)->getJson('/api/v1/notifications')->assertOk();
        $this->as($this->owner)->getJson('/api/v1/account/memberships')->assertOk();
        $this->assertSame($this->unit->id, $this->as($this->owner)->getJson('/api/v1/me')->json('user.completion.unitId'));
    }

    public function test_the_resident_completes_the_unit_and_everything_opens(): void
    {
        $this->unit->forceFill(['rooms_count' => null])->save();

        // «۰» پاسخِ معتبر است، نه خالی؛ مساحت لازم است
        $this->as($this->owner)->putJson('/api/v1/my-unit/information', [
            'unit_digits' => '12', 'relation' => 'owner', 'floor' => 0, 'rooms_count' => 0, 'block' => '1', 'residents_count' => 2,
        ])->assertStatus(422)->assertJsonValidationErrors('area');

        $this->as($this->owner)->putJson('/api/v1/my-unit/information', [
            'unit_digits' => '12', 'relation' => 'owner', 'floor' => 0, 'area' => 70, 'rooms_count' => 0, 'block' => '1', 'residents_count' => 2,
        ])->assertOk()->assertJsonPath('completion.missing', []);

        $this->as($this->owner)->getJson('/api/v1/my-bills')->assertOk();
        $this->assertNull($this->as($this->owner)->getJson('/api/v1/me')->json('user.completion.unitId'));
    }

    /** «جزئیات ۱»: بلوک و تعدادِ بلوک الزامی شدند، ولی فرمی که پیش‌تر کامل شده بود کسی را بی‌خبر قفل نمی‌کند */
    public function test_a_form_completed_before_a_field_became_required_does_not_lock(): void
    {
        $this->complex->forceFill(['details' => ['building_type' => 'apartment', 'floors_count' => 5], 'information_completed_at' => null])->save();
        $this->assertSame(['تعداد بلوک'], app(CompletionPolicy::class)->complexMissing($this->complex));
        $this->complex->forceFill(['information_completed_at' => now()->subYear()])->save();
        $this->assertSame([], app(CompletionPolicy::class)->complexMissing($this->complex));

        $this->unit->forceFill(['block' => null, 'information_completed_at' => now()->subYear()])->save();
        $this->as($this->owner)->getJson('/api/v1/my-bills')->assertOk();
    }

    /** فهرستِ لازم به نوعِ مجتمع بند است (۱۶/۵): نامِ کسب و کار و نبش فقط در تجاری لازم‌اند */
    public function test_the_required_fields_follow_the_complex_type(): void
    {
        $this->unit->forceFill(['details' => null])->save();
        $this->as($this->owner)->getJson('/api/v1/my-bills')->assertOk();

        $this->complex->forceFill(['type' => ComplexType::Commercial])->save();
        $this->as($this->owner)->getJson('/api/v1/my-bills')->assertStatus(423)
            ->assertJsonPath('missing', ['چند نبش', 'موقعیت واحد', 'نام کسب و کار', 'نوع کسب و کار']);
    }

    public function test_the_manager_is_never_held_by_a_unit_lock(): void
    {
        $this->unit->forceFill(['rooms_count' => null])->save();

        $this->as($this->manager)->getJson('/api/v1/units')->assertOk();
        $this->as($this->manager)->getJson('/api/v1/dashboard')->assertOk()
            ->assertJsonPath('complexInformationCompleted', true);
    }

    private function as(User $user): static
    {
        $this->flushSession();

        return $this->actingAs(User::withoutGlobalScopes()->findOrFail($user->id));
    }
}
