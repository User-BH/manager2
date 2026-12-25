<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Complex;
use App\Models\ComplexInvitation;
use App\Models\ComplexMembership;
use App\Models\User;
use App\Services\Account\MembershipLedger;
use App\Support\SessionContext;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * درخواستِ عضویت با شماره‌ی مدیر («جزئیات ۱»، بندهای ۱۰ و ۲۲): به داشبوردِ اولیه‌ی خودِ مدیر می‌رسد، او مجتمع را انتخاب
 * می‌کند، و تا پاسخ نگرفته عددش در هر داشبوردی روی آدمک می‌ماند.
 */
class ReceivedRequestTest extends TestCase
{
    use RefreshDatabase;

    private Complex $first;

    private Complex $second;

    private User $manager;

    private User $applicant;

    protected function setUp(): void
    {
        parent::setUp();
        $this->first = Complex::factory()->create(['name' => 'آفتاب']);
        $this->second = Complex::factory()->create(['name' => 'مهتاب']);
        $this->manager = User::factory()->create(['complex_id' => $this->first->id, 'role' => UserRole::ComplexAdmin, 'phone' => '09120001111', 'is_active' => true]);
        app(MembershipLedger::class)->start($this->manager, $this->second, UserRole::ComplexAdmin, ComplexMembership::SOURCE_DIRECT, activate: false);
        $this->applicant = User::factory()->create(['complex_id' => null, 'role' => UserRole::Owner, 'name' => 'زهرا کریمی', 'phone' => '09125556666', 'is_active' => true]);
    }

    public function test_the_manager_answers_in_the_initial_dashboard_and_picks_the_complex(): void
    {
        // متقاضی مقصد انتخاب نمی‌کند؛ مدیرِ دو مجتمع هم پذیرفته است
        $request = $this->send();
        $this->assertNull($this->as($this->applicant)->getJson('/api/v1/join-requests/mine')->json('data.0.complexName'));

        // در صندوقِ هیچ‌یک از دو مجتمع نیست؛ عدد و اعلان در هر دو داشبورد و داشبوردِ اولیه هست
        foreach ([':'.$this->first->id, ':'.$this->second->id] as $pin) {
            $this->as($this->manager, $pin)->getJson('/api/v1/join-requests')->assertOk()->assertJsonCount(0, 'data');
        }
        foreach ([':'.$this->first->id, ':'.$this->second->id, ':initial'] as $pin) {
            $this->as($this->manager, $pin)->getJson('/api/v1/me')->assertJsonPath('user.pendingInvitations', 1);
            $this->assertSame('/invitations', $this->as($this->manager, $pin)->getJson('/api/v1/notifications')->json('items.0.link'), $pin);
        }

        $list = $this->as($this->manager, ':initial')->getJson('/api/v1/received-requests')->assertOk();
        $this->assertSame(['زهرا کریمی', '09125556666'], [$list->json('data.0.name'), $list->json('data.0.phone')]);
        $this->assertSame(['آفتاب', 'مهتاب'], array_column($list->json('complexes'), 'name'));

        $url = "/api/v1/received-requests/{$request->id}/approve";
        $this->as($this->manager, ':initial')->postJson($url)->assertUnprocessable()->assertJsonPath('code', 'join_request.choose_complex');
        $this->as($this->manager, ':initial')->postJson($url, ['complex_id' => $this->second->id])->assertOk();

        $this->assertSame($this->second->id, $this->applicant->fresh()->complex_id);
        $this->assertSame([$this->second->id, ComplexInvitation::ACCEPTED], [$request->fresh()->complex_id, $request->fresh()->status]);
        $this->as($this->manager, ':initial')->getJson('/api/v1/me')->assertJsonPath('user.pendingInvitations', 0);
        $this->assertSame('مهتاب', $this->as($this->applicant->fresh())->getJson('/api/v1/join-requests/mine')->json('data.0.complexName'));
    }

    public function test_only_the_recipient_answers_and_only_for_complexes_they_manage(): void
    {
        $request = $this->send();
        $foreign = Complex::factory()->create();
        // مدیرِ اصلیِ دیگرِ همان مجتمع هم این درخواست را نمی‌بیند: به شماره‌ی او نیامده
        $colleague = User::factory()->create(['complex_id' => $this->first->id, 'role' => UserRole::ComplexAdmin, 'is_active' => true]);

        $this->as($colleague)->getJson('/api/v1/received-requests')->assertOk()->assertJsonCount(0, 'data');
        foreach (['received-requests', 'join-requests'] as $path) {
            $this->as($colleague)->postJson("/api/v1/{$path}/{$request->id}/approve", ['complex_id' => $this->first->id])->assertNotFound();
            $this->as($colleague)->postJson("/api/v1/{$path}/{$request->id}/reject")->assertNotFound();
        }
        $this->as($this->manager)->postJson("/api/v1/received-requests/{$request->id}/approve", ['complex_id' => $foreign->id])
            ->assertUnprocessable()->assertJsonPath('code', 'join_request.not_your_complex');
        $this->assertNull($this->applicant->fresh()->complex_id);
    }

    public function test_a_full_or_incomplete_complex_is_explained_and_refused(): void
    {
        $request = $this->send();
        $this->first->forceFill(['city' => null])->save();
        $this->second->forceFill(['units_purchased' => 1])->save();
        User::factory()->count(2)->create(['complex_id' => $this->second->id, 'role' => UserRole::Owner, 'is_active' => true]);

        $blockers = array_column($this->as($this->manager)->getJson('/api/v1/received-requests')->json('complexes'), 'blocker');
        $this->assertStringContainsString('کامل نیست', $blockers[0]);
        $this->assertStringContainsString('پر است', $blockers[1]);
        foreach ([$this->first, $this->second] as $complex) {
            $this->as($this->manager)->postJson("/api/v1/received-requests/{$request->id}/approve", ['complex_id' => $complex->id])->assertConflict();
        }
        $this->assertSame(ComplexInvitation::PENDING, $request->fresh()->status);

        $this->as($this->manager)->postJson("/api/v1/received-requests/{$request->id}/reject")->assertOk();
        $this->as($this->manager)->getJson('/api/v1/me')->assertJsonPath('user.pendingInvitations', 0);
    }

    private function send(): ComplexInvitation
    {
        $this->as($this->applicant)->postJson('/api/v1/join-requests', ['phone' => '09120001111'])->assertStatus(202);

        return ComplexInvitation::query()->withoutGlobalScopes()->sole();
    }

    private function as(User $user, string $pin = ''): static
    {
        app(TenantContext::class)->set(null);
        $this->flushSession();
        $this->defaultCookies = [];
        $this->withCredentials();
        if ($pin !== '') {
            $this->withCookie(SessionContext::COOKIE, $user->id.$pin);
        }

        return $this->actingAs(User::withoutGlobalScopes()->findOrFail($user->id));
    }
}
