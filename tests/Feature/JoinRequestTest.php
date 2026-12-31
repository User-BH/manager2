<?php

namespace Tests\Feature;

use App\Enums\AccountState;
use App\Enums\UserRole;
use App\Models\Complex;
use App\Models\ComplexInvitation;
use App\Models\ComplexMembership;
use App\Models\Unit;
use App\Models\User;
use App\Notifications\JoinRequestNotification;
use App\Services\Account\MembershipLedger;
use App\Support\SessionContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * درخواستِ پیوستن از سمتِ واحد (R21b).
 *
 * تا پیش از این، تنها راهِ پیوستن این بود که **مدیر** اول اقدام کند. ساکنی
 * که مدیرش سراغش نمی‌آمد هیچ کاری از دستش برنمی‌آمد.
 */
class JoinRequestTest extends TestCase
{
    use RefreshDatabase;

    private Complex $complex;

    private User $manager;

    private User $applicant;

    private Unit $unit;

    protected function setUp(): void
    {
        parent::setUp();

        $this->complex = Complex::factory()->create(['name' => 'مجتمع آفتاب']);
        $this->manager = User::factory()->create([
            'complex_id' => $this->complex->id,
            'role' => UserRole::ComplexAdmin,
            'phone' => '09120001111',
            'is_active' => true,
        ]);

        $this->unit = Unit::factory()->create(['complex_id' => $this->complex->id]);

        $this->applicant = User::factory()->create([
            'complex_id' => null,
            'role' => UserRole::Owner,
            'name' => 'زهرا کریمی',
            'phone' => '09125556666',
            'is_active' => true,
        ]);
    }

    /* ── اعتبارسنجیِ لحظه‌ای ────────────────────────────────────────────── */

    /**
     * 🔴 «جزئیات ۳»، بندِ ۳: فرستنده از هیچ راهی نمی‌فهمد شماره‌ای مدیر است یا نه — نه از پاسخ، نه از محدودیتِ ۷۲ ساعته و نه
     * از تاریخچه‌ی خودش. درخواست به شماره‌ای که مدیر نیست به کسی هم نمی‌رسد.
     */
    public function test_a_managers_number_and_any_other_number_look_exactly_the_same_to_the_sender(): void
    {
        Notification::fake();
        $resident = User::factory()->create(['complex_id' => $this->complex->id, 'role' => UserRole::Owner, 'phone' => '09127778888', 'is_active' => true]);
        $numbers = ['09120001111', $resident->phone, '09129998888'];

        $answers = array_map(function (string $phone): array {
            $sent = $this->actingAs($this->applicant)->postJson('/api/v1/join-requests', ['phone' => $phone]);
            $again = $this->actingAs($this->applicant)->postJson('/api/v1/join-requests', ['phone' => $phone]);

            return [$sent->status(), $sent->json(), $again->status(), $again->json('code')];
        }, $numbers);
        $this->assertSame([202, 409], [$answers[0][0], $answers[0][2]]);
        $this->assertSame([$answers[0], $answers[0], $answers[0]], $answers);

        $mine = $this->actingAs($this->applicant)->getJson('/api/v1/join-requests/mine')->assertOk()->json('data');
        $this->assertSame(array_reverse($numbers), array_column($mine, 'sentTo'));
        $hidden = array_map(fn (array $row): array => array_diff_key($row, ['id' => 1, 'sentTo' => 1, 'sentAt' => 1]), $mine);
        $this->assertSame([$hidden[0], $hidden[0], $hidden[0]], $hidden);
        $this->assertNull($hidden[0]['complexName']);

        // فقط به مدیر رسیده است
        Notification::assertSentToTimes($this->manager, JoinRequestNotification::class, 1);
        Notification::assertNothingSentTo($resident);
        $this->actingAs($resident)->getJson('/api/v1/received-requests')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/join-requests/lookup?phone=09120001111')->assertNotFound();
    }

    public function test_a_deactivated_manager_receives_nothing(): void
    {
        $this->manager->update(['is_active' => false]);

        $this->actingAs($this->applicant)->postJson('/api/v1/join-requests', ['phone' => '09120001111'])->assertStatus(202);
        $this->assertSame([ComplexInvitation::UNDELIVERED, null, null], array_values(ComplexInvitation::requests()->sole()->only('status', 'complex_id', 'recipient_id')));
    }

    public function test_sending_requires_authentication(): void
    {
        $this->postJson('/api/v1/join-requests', ['phone' => '09120001111'])->assertStatus(401);
    }

    /* ── ارسالِ درخواست ─────────────────────────────────────────────────── */

    public function test_sending_a_request_reaches_the_managers_inbox(): void
    {
        $this->actingAs($this->applicant)
            ->postJson('/api/v1/join-requests', ['phone' => '09120001111'])
            ->assertStatus(202);

        // درخواست با شماره‌ی مدیر در داشبوردِ مجتمع نیست («جزئیات ۱»، بندِ ۱۰)
        $this->actingAs($this->manager)->getJson('/api/v1/join-requests')->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($this->manager)
            ->getJson('/api/v1/received-requests')
            ->assertOk()
            // مدیر باید بداند چه کسی درخواست داده: نام و شماره
            ->assertJsonPath('data.0.name', 'زهرا کریمی')
            ->assertJsonPath('data.0.phone', '09125556666');
    }

    public function test_the_applicant_is_not_attached_before_approval(): void
    {
        $this->actingAs($this->applicant)
            ->postJson('/api/v1/join-requests', ['phone' => '09120001111'])
            ->assertStatus(202);

        $this->assertNull($this->applicant->fresh()->complex_id);
    }

    public function test_an_existing_member_cannot_send_a_request(): void
    {
        $member = User::factory()->create([
            'complex_id' => $this->complex->id,
            'role' => UserRole::Owner,
            'is_active' => true,
        ]);

        $this->actingAs($member)
            ->postJson('/api/v1/join-requests', ['phone' => '09120001111'])
            ->assertStatus(422)
            ->assertJsonPath('code', 'account.already_member');
    }

    public function test_sending_twice_does_not_flood_the_inbox(): void
    {
        $this->actingAs($this->applicant)->postJson('/api/v1/join-requests', ['phone' => '09120001111'])->assertStatus(202);
        foreach (range(1, 2) as $ignored) {
            // ۱۵/۵: ارسالِ دوباره به همان شماره تا ۷۲ ساعت رد می‌شود
            $this->actingAs($this->applicant)
                ->postJson('/api/v1/join-requests', ['phone' => '09120001111'])
                ->assertStatus(409)->assertJsonPath('code', 'join_request.cooldown');
        }

        $this->assertSame(1, ComplexInvitation::requests()->pending()->count());
    }

    /* ── ۱۵/۵: محدودیتِ ۷۲ ساعته به ازای هر شماره‌ی مقصد (سندِ داشبوردِ اولیه ۱۰ و ۲۰.۳) ── */

    public function test_the_cooldown_is_per_destination_and_survives_other_spellings_of_the_number(): void
    {
        $other = Complex::factory()->create(['name' => 'مجتمع مهتاب']);
        User::factory()->create(['complex_id' => $other->id, 'role' => UserRole::ComplexAdmin, 'phone' => '09120002222', 'is_active' => true]);

        $this->actingAs($this->applicant)->postJson('/api/v1/join-requests', ['phone' => '09120001111'])->assertStatus(202);

        foreach (['+989120001111', '00989120001111', '۰۹۱۲۰۰۰۱۱۱۱', '0912 000 1111'] as $spelling) {
            $response = $this->actingAs($this->applicant)->postJson('/api/v1/join-requests', ['phone' => $spelling])
                ->assertStatus(409)->assertJsonPath('code', 'join_request.cooldown');
            $this->assertStringContainsString('امکان ارسال دوباره از', (string) $response->json('message'), $spelling);
        }

        // شماره‌ی دیگر آزاد است؛ محدودیت کلِ حساب را نمی‌بندد
        $this->actingAs($this->applicant)->postJson('/api/v1/join-requests', ['phone' => '09120002222'])->assertStatus(202);
        $this->assertSame(2, ComplexInvitation::requests()->pending()->count());
    }

    public function test_after_seventy_two_hours_a_new_request_is_a_new_history_row_and_notifies_again(): void
    {
        Notification::fake();
        $this->actingAs($this->applicant)->postJson('/api/v1/join-requests', ['phone' => '09120001111'])->assertStatus(202);
        $first = ComplexInvitation::requests()->sole();

        $this->travel(71)->hours();
        $this->relogin();
        $this->actingAs($this->applicant)->postJson('/api/v1/join-requests', ['phone' => '09120001111'])->assertStatus(409);
        $this->travel(2)->hours();
        $this->relogin();
        $this->actingAs($this->applicant)->postJson('/api/v1/join-requests', ['phone' => '09120001111'])->assertStatus(202);

        $this->assertSame(ComplexInvitation::REVOKED, $first->fresh()->status, 'درخواست باز قدیمی جایگزین نشد.');
        $this->assertSame(1, ComplexInvitation::requests()->pending()->count(), 'دو درخواست باز برای یک مجتمع.');
        $this->assertSame(2, ComplexInvitation::requests()->count());
        Notification::assertSentToTimes($this->manager, JoinRequestNotification::class, 2);
    }

    public function test_a_refused_request_starts_no_cooldown(): void
    {
        // شماره‌ی بدشکل: نه ردیف، نه محدودیت
        $this->actingAs($this->applicant)->postJson('/api/v1/join-requests', ['phone' => 'abc'])->assertStatus(422)->assertJsonPath('code', 'join_request.invalid_phone');
        $this->assertSame(0, ComplexInvitation::count());

        $this->actingAs($this->applicant)->postJson('/api/v1/join-requests', ['phone' => '09120001111'])->assertStatus(202);
    }

    public function test_a_rejected_request_keeps_its_history_and_the_cooldown_still_applies(): void
    {
        $this->actingAs($this->applicant)->postJson('/api/v1/join-requests', ['phone' => '09120001111'])->assertStatus(202);
        $request = ComplexInvitation::requests()->sole();
        $this->actingAs($this->manager)->postJson("/api/v1/received-requests/{$request->id}/reject")->assertOk();

        $this->actingAs($this->applicant)->postJson('/api/v1/join-requests', ['phone' => '09120001111'])->assertStatus(409);
        $this->travel(73)->hours();
        $this->relogin();
        $this->actingAs($this->applicant)->postJson('/api/v1/join-requests', ['phone' => '09120001111'])->assertStatus(202);

        $this->assertSame([ComplexInvitation::DECLINED, ComplexInvitation::PENDING], ComplexInvitation::requests()->orderBy('id')->pluck('status')->all());
    }

    public function test_the_applicant_sees_only_their_own_request_history(): void
    {
        $stranger = User::factory()->create(['complex_id' => null, 'role' => UserRole::Owner, 'phone' => '09125557777', 'is_active' => true]);
        $this->actingAs($stranger)->postJson('/api/v1/join-requests', ['phone' => '09120001111'])->assertStatus(202);
        $this->actingAs($this->applicant)->postJson('/api/v1/join-requests', ['phone' => '09120001111'])->assertStatus(202);
        $mine = ComplexInvitation::requests()->where('user_id', $this->applicant->id)->sole();
        $this->actingAs($this->manager)->postJson("/api/v1/received-requests/{$mine->id}/reject")->assertOk();

        $rows = $this->actingAs($this->applicant)->getJson('/api/v1/join-requests/mine')->assertOk()->json('data');

        $this->assertCount(1, $rows);
        // شماره همانی است که خودش نوشته؛ نامِ مجتمع فقط پس از تأیید
        $this->assertSame(['09120001111', null, 'رد شد'], [$rows[0]['sentTo'], $rows[0]['complexName'], $rows[0]['statusLabel']]);
        $this->assertNotNull($rows[0]['respondedAt']);
    }

    /**
     * مدیر از راهِ اعلانِ داشبورد باخبر می‌شود (تصمیمِ کارفرما؛ مرحلهٔ ۹ ·
     * اصلاحاتِ پس از فاز ۶) — فقط مدیرانِ همین مجتمع، یک بار، بی شماره‌ی متقاضی.
     */
    public function test_the_complexes_managers_get_a_dashboard_notification_once(): void
    {
        $resident = User::factory()->create(['complex_id' => $this->complex->id, 'role' => UserRole::Owner, 'is_active' => true]);
        $foreignManager = User::factory()->create([
            'complex_id' => Complex::factory()->create()->id, 'role' => UserRole::ComplexAdmin, 'is_active' => true,
        ]);

        $this->actingAs($this->applicant)->postJson('/api/v1/join-requests', ['phone' => '09120001111'])->assertStatus(202);
        // ارسالِ دوباره در ۷۲ ساعت رد می‌شود (۱۵/۵) و اعلانِ دوم نمی‌سازد
        $this->actingAs($this->applicant)->postJson('/api/v1/join-requests', ['phone' => '09120001111'])->assertStatus(409);

        $notifications = $this->manager->fresh()->notifications;
        $this->assertCount(1, $notifications);
        $this->assertSame('join_request.received', $notifications->first()->data['type']);
        $this->assertStringContainsString('زهرا کریمی', $notifications->first()->data['body']);
        $this->assertStringNotContainsString('09125556666', json_encode($notifications->first()->data, JSON_UNESCAPED_UNICODE));

        $this->assertCount(0, $resident->fresh()->notifications);
        $this->assertCount(0, $foreignManager->fresh()->notifications);

        // در اعلان‌های داشبوردِ اولیه، با پیوند به دعوت‌ها؛ در داشبوردِ مجتمع نیست («جزئیات ۷»، بندِ ۸)
        $this->actingAs($this->manager)->getJson('/api/v1/notifications')->assertOk()->assertJsonPath('items', []);
        $this->actingAs($this->manager)->withCredentials()->withCookie(SessionContext::COOKIE, $this->manager->id.':initial')->getJson('/api/v1/notifications')->assertOk()
            ->assertJsonFragment(['title' => 'درخواست جدید عضویت', 'link' => '/invitations']);
    }

    /* ── تاییدِ مدیر ────────────────────────────────────────────────────── */

    public function test_approving_adds_the_applicant_to_the_complex(): void
    {
        $request = $this->makeRequest();

        $this->actingAs($this->manager)
            ->postJson("/api/v1/join-requests/{$request->id}/approve", $this->placement())
            ->assertOk();

        $joined = $this->applicant->fresh();
        $this->assertSame($this->complex->id, $joined->complex_id);
        $this->assertSame(AccountState::Member, AccountState::of($joined));

        // F6 (مرحلهٔ ۹ · فاز ۶): با دوره‌ی جاری روی همان واحد، نه عضوِ بی‌واحد
        $this->assertSame([$this->unit->id], $joined->currentUnits()->pluck('units.id')->all());
    }

    /**
     * 🔴 F6: تأیید بی واحد پذیرفته نیست.
     *
     * پیش از این همین درخواست عضوِ مجتمع **بی هیچ واحدی** می‌ساخت (Audit ِ ۹/۲:
     * `unit_user` صفر ردیف).
     */
    public function test_approving_without_a_unit_leaves_the_unit_form_to_the_member(): void
    {
        $request = $this->makeRequest();

        $this->actingAs($this->manager)
            ->postJson("/api/v1/join-requests/{$request->id}/approve")
            ->assertOk();

        $this->assertSame($this->complex->id, $this->applicant->fresh()->complex_id);
        $this->assertSame(ComplexInvitation::ACCEPTED, $request->fresh()->status);
    }

    /** واحدِ مجتمعِ دیگر یا واحدِ حذف‌شده هم نه. */
    public function test_a_foreign_or_deleted_unit_is_refused(): void
    {
        $request = $this->makeRequest();
        $foreign = Unit::factory()->create(['complex_id' => Complex::factory()->create()->id]);
        $deleted = Unit::factory()->create(['complex_id' => $this->complex->id]);
        $deleted->delete();

        foreach ([$foreign, $deleted] as $unit) {
            $this->actingAs($this->manager)
                ->postJson("/api/v1/join-requests/{$request->id}/approve", ['role' => 'owner', 'unit_id' => $unit->id])
                ->assertStatus(422)
                ->assertJsonValidationErrors('unit_id');
        }

        $this->assertNull($this->applicant->fresh()->complex_id);
    }

    public function test_the_manager_chooses_the_role(): void
    {
        $request = $this->makeRequest();

        $this->actingAs($this->manager)
            ->postJson("/api/v1/join-requests/{$request->id}/approve", $this->placement('tenant'))
            ->assertOk();

        $this->assertSame(UserRole::Tenant, $this->applicant->fresh()->role);
    }

    public function test_rejecting_leaves_the_applicant_alone(): void
    {
        $request = $this->makeRequest();

        $this->actingAs($this->manager)
            ->postJson("/api/v1/join-requests/{$request->id}/reject")
            ->assertOk();

        $this->assertNull($this->applicant->fresh()->complex_id);
    }

    /**
     * مدیرِ مجتمعِ دیگر نباید بتواند این درخواست را تایید کند.
     *
     * وگرنه هر مدیری با حدسِ شناسه می‌توانست متقاضیِ مجتمعِ دیگری را به
     * مجتمعِ خودش بکشد.
     */
    public function test_another_complexes_manager_cannot_approve(): void
    {
        $request = $this->makeRequest();

        $otherComplex = Complex::factory()->create();
        $otherManager = User::factory()->create([
            'complex_id' => $otherComplex->id,
            'role' => UserRole::ComplexAdmin,
            'is_active' => true,
        ]);
        // ورودیِ معتبر برای مجتمعِ خودش، تا فقط مالکیتِ درخواست سنجیده شود
        $ownUnit = Unit::factory()->create(['complex_id' => $otherComplex->id]);

        $this->actingAs($otherManager)
            ->postJson("/api/v1/join-requests/{$request->id}/approve", ['role' => 'owner', 'unit_id' => $ownUnit->id])
            ->assertNotFound();

        $this->assertNull($this->applicant->fresh()->complex_id);
    }

    public function test_approving_twice_is_refused(): void
    {
        $request = $this->makeRequest();

        $this->actingAs($this->manager)->postJson("/api/v1/join-requests/{$request->id}/approve", $this->placement())->assertOk();

        $this->actingAs($this->manager)
            ->postJson("/api/v1/join-requests/{$request->id}/approve", $this->placement())
            ->assertStatus(422);
    }

    /**
     * متقاضی بینِ ارسال و تأیید جای دیگری عضو شده: تأیید عضویتِ **دوم** می‌سازد و عضویتِ
     * دیگرش را دست نمی‌زند — بیرون‌کشیدنِ بی‌سروصدا ناممکن است (مرحلهٔ ۱۰ · فاز ۴). پیش از
     * ۱۰/۴ این تأیید ۴۲۲ می‌گرفت، چون حساب فقط یک مجتمع داشت.
     */
    public function test_approving_someone_who_joined_elsewhere_adds_a_membership_and_keeps_the_other(): void
    {
        $request = $this->makeRequest();

        $elsewhere = Complex::factory()->create();
        app(MembershipLedger::class)->start($this->applicant, $elsewhere, UserRole::Owner, ComplexMembership::SOURCE_DIRECT);

        $this->actingAs($this->manager)
            ->postJson("/api/v1/join-requests/{$request->id}/approve", $this->placement())
            ->assertOk();

        $active = ComplexMembership::withoutGlobalScopes()->active()->where('user_id', $this->applicant->id)->pluck('complex_id')->sort()->values()->all();
        $this->assertSame(collect([$elsewhere->id, $this->complex->id])->sort()->values()->all(), $active, 'عضویت دیگر متقاضی از دست رفت.');
    }

    /** ولی عضوِ **همین** مجتمع دوباره عضو نمی‌شود. */
    public function test_approving_someone_already_in_this_complex_is_refused(): void
    {
        $request = $this->makeRequest();
        app(MembershipLedger::class)->start($this->applicant, $this->complex, UserRole::Tenant, ComplexMembership::SOURCE_DIRECT);

        $this->actingAs($this->manager)
            ->postJson("/api/v1/join-requests/{$request->id}/approve", $this->placement())
            ->assertStatus(422);
    }

    /* ── قفلِ حالتِ اولیه نباید مانع شود ────────────────────────────────── */

    public function test_the_read_only_lock_still_allows_sending_a_request(): void
    {
        /*
         * قفلِ R21 پیش‌فرضش بستن است؛ اگر این مسیر مستثنا نمی‌شد، تنها راهِ
         * بیرون آمدن از حالتِ اولیه خودش قفل می‌ماند.
         */
        $this->actingAs($this->applicant)
            ->postJson('/api/v1/join-requests', ['phone' => '09120001111'])
            ->assertStatus(202);
    }

    /* ── کمکی ──────────────────────────────────────────────────────────── */

    /** @return array{role: string, unit_id: int} */
    private function placement(string $role = 'owner'): array
    {
        return ['role' => $role, 'unit_id' => $this->unit->id];
    }

    private function makeRequest(): ComplexInvitation
    {
        return ComplexInvitation::create([
            'complex_id' => $this->complex->id,
            'user_id' => $this->applicant->id,
            'role' => UserRole::Owner,
            'direction' => ComplexInvitation::REQUEST,
            'invited_by' => $this->applicant->id,
            'status' => ComplexInvitation::PENDING,
        ]);
    }

    /** پس از جابه‌جاییِ زمان نشستِ قبلی منقضی است؛ هر درخواستِ بعدی با ورودِ تازه */
    private function relogin(): void
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();
    }
}
