<?php

namespace Tests\Feature;

use App\Enums\ManagerPermission;
use App\Enums\PlanTier;
use App\Enums\ResidentRelation;
use App\Enums\UserRole;
use App\Exceptions\DomainException;
use App\Models\Announcement;
use App\Models\AuditLog;
use App\Models\Complex;
use App\Models\ComplexMembership;
use App\Models\Conversation;
use App\Models\Expense;
use App\Models\Message;
use App\Models\Unit;
use App\Models\User;
use App\Notifications\ComplexClosedNotification;
use App\Notifications\ManagerRoleNotification;
use App\Services\Account\ManagerAuthority;
use App\Services\Account\Membership;
use App\Services\Account\MembershipLedger;
use App\Services\Units\TenureService;
use App\Support\SessionContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\TestPlans;
use Tests\TestCase;

/**
 * مدیرانِ اصلیِ هم‌رده و مدیرِ فرعی روی داشبوردِ واحد (مرحلهٔ ۱۴/۱؛ ۱۶/۷ طبقِ سندِ مدیر، «مدیران مجتمع») و صفِ هزینه (د-۳).
 */
class PrimaryManagerTest extends TestCase
{
    use RefreshDatabase;

    private Complex $complex;

    private User $primary;

    private User $owner;

    private User $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->complex = Complex::factory()->create(['name' => 'مجتمع اصلی']);
        TestPlans::subscribe($this->complex, PlanTier::Advanced);
        $this->primary = User::factory()->create([
            'complex_id' => $this->complex->id, 'role' => UserRole::ComplexAdmin, 'is_active' => true, 'phone' => '09120000001', 'name' => 'پریسا',
        ]);
        $this->owner = $this->resident('09120000002', 'آرش', '10', ResidentRelation::Owner);
        $this->tenant = $this->resident('09120000003', 'بهار', '2', ResidentRelation::Tenant);
    }

    /* ── مدیرِ اصلی ─────────────────────────────────────────────────────── */

    public function test_a_promoted_member_is_an_equal_primary_at_once_and_can_be_sent_back(): void
    {
        Notification::fake();
        $this->as($this->owner)->getJson('/api/v1/me')->assertJsonPath('user.dashboard', 'unit');
        $this->as($this->owner)->getJson('/api/v1/units')->assertForbidden();

        $this->promote($this->primary, $this->owner)->assertOk();

        // همان لحظه داشبوردِ مدیر، با همه‌ی اختیارات — حتی تعیینِ مدیر
        $me = $this->as($this->owner)->getJson('/api/v1/me')->assertHeader('X-Sakena-Context', $this->complex->id.':complex_admin');
        $me->assertJsonPath('user.dashboard', 'manager')->assertJsonPath('user.role', 'complex_admin')->assertJsonPath('user.isPrimaryManager', true);
        $this->as($this->owner)->getJson('/api/v1/units')->assertOk();
        $this->promote($this->owner, $this->tenant)->assertOk();
        $this->assertSame(3, $this->primaries());

        // و برگشت به داشبوردِ واحد، با همان نسبتی که با واحدش دارد
        $this->demote($this->owner, $this->tenant)->assertOk();
        $this->assertSame(UserRole::Tenant, $this->role($this->tenant));
        $this->as($this->tenant)->getJson('/api/v1/me')->assertJsonPath('user.dashboard', 'unit');
        $this->as($this->tenant)->getJson('/api/v1/units')->assertForbidden();
        $this->assertSame([], app(ManagerAuthority::class)->permissionsOf($this->tenant, $this->complex->id));

        Notification::assertSentToTimes($this->tenant, ManagerRoleNotification::class, 2);
        $this->assertSame(2, AuditLog::where('action', 'manager.promoted')->count());
        $this->assertSame([], app(MembershipLedger::class)->violations());
    }

    /** «جزئیات ۳»، بندِ ۱۱: هیچ مدیرِ دیگری خودش را خارج نمی‌کند و نخستین مدیر را هیچ‌کسِ دیگر */
    public function test_other_managers_cannot_leave_and_nobody_removes_the_first_manager(): void
    {
        $this->assertSame($this->primary->id, $this->complex->fresh()->founder_id);
        $this->promote($this->primary, $this->owner)->assertOk();
        $this->promote($this->owner, $this->tenant)->assertOk();

        $this->demote($this->owner, $this->owner)->assertStatus(422)->assertJsonPath('code', 'manager.self');
        $this->demote($this->owner, $this->primary)->assertStatus(422)->assertJsonPath('code', 'manager.founder');

        $members = collect($this->as($this->owner)->getJson('/api/v1/managers/members')->assertOk()->json('data'))->keyBy('id');
        $this->assertTrue($members[$this->primary->id]['isFounder']);
        $this->assertFalse($members[$this->owner->id]['isFounder']);

        // مدیرِ اصلیِ دیگر را هم مدیرِ دوم خارج می‌کند هم نخستین مدیر
        $this->demote($this->owner, $this->tenant)->assertOk();
        $this->demote($this->primary, $this->owner)->assertOk();
        $this->assertSame(1, $this->primaries());

        // و کسی که کنار رفت دیگر نمی‌تواند دیگری را خارج کند
        // (۴۲۳: داشبوردِ واحدش تا نوشتنِ مشخصاتِ واحد قفل است)
        $this->assertContains($this->demote($this->owner, $this->primary)->status(), [403, 423]);
        $this->assertSame(1, $this->primaries());
    }

    /** «جزئیات ۵»، بندِ ۳: فقط نخستین مدیر خودش کنار می‌رود؛ دومین مدیر (به ترتیبِ مدیر شدن، نه عضویت) نخستین می‌شود */
    public function test_the_first_manager_steps_down_and_the_second_takes_the_place(): void
    {
        $this->demote($this->primary, $this->primary)->assertStatus(422)->assertJsonPath('code', 'manager.last_primary');
        $this->promote($this->primary, $this->tenant)->assertOk();
        $this->travel(1)->minutes();
        $this->promote($this->primary, $this->owner)->assertOk();
        $this->as($this->primary)->getJson('/api/v1/me')->assertJsonPath('user.isFounder', true);
        $this->as($this->tenant)->getJson('/api/v1/me')->assertJsonPath('user.isFounder', false);

        $this->demote($this->primary, $this->primary)->assertOk();

        $this->assertSame($this->tenant->id, $this->complex->fresh()->founder_id);
        $this->as($this->primary)->getJson('/api/v1/me')->assertJsonPath('user.dashboard', 'unit')->assertJsonPath('user.isFounder', false);
        $this->as($this->tenant)->getJson('/api/v1/me')->assertJsonPath('user.isFounder', true);
        $this->demote($this->owner, $this->owner)->assertJsonPath('code', 'manager.self');
        $this->demote($this->owner, $this->tenant)->assertJsonPath('code', 'manager.founder');
        $this->demote($this->tenant, $this->tenant)->assertOk();
        $this->assertSame($this->owner->id, $this->complex->fresh()->founder_id);
        $this->assertSame([], app(MembershipLedger::class)->violations());
    }

    /** «جزئیات ۶»، بندِ ۴: حذفِ مجتمع فقط با سوپر ادمین؛ همه همان لحظه بیرون‌اند و سوابق می‌ماند */
    public function test_only_the_super_admin_deletes_the_complex_and_everyone_leaves_at_once(): void
    {
        $this->promote($this->primary, $this->owner)->assertOk();
        // این مستأجر مجتمعِ دیگری هم دارد
        $other = Complex::factory()->create();
        TestPlans::subscribe($other, PlanTier::Advanced);
        app(MembershipLedger::class)->start($this->tenant, $other, UserRole::Owner, ComplexMembership::SOURCE_DIRECT, null, false);
        $expense = Expense::factory()->create(['complex_id' => $this->complex->id]);

        // مدیرِ مجتمع، حتی نخستین مدیر، هیچ راهی به حذف ندارد
        $url = "/api/v1/system/complexes/{$this->complex->id}";
        $this->as($this->primary)->deleteJson('/api/v1/complex')->assertNotFound();
        $this->as($this->primary)->deleteJson($url)->assertForbidden();
        $this->assertNull($this->complex->fresh()->closed_at);

        $admin = User::factory()->create(['complex_id' => null, 'role' => UserRole::SuperAdmin, 'is_active' => true]);
        $this->as($admin)->deleteJson($url)->assertForbidden()->assertJsonPath('code', 'auth.reauth_required');
        $this->as($admin)->withConfirmedPassword()->deleteJson($url, ['reason' => 'درخواست هیئت مدیره'])->assertOk();
        $this->assertSame('درخواست هیئت مدیره', $this->complex->fresh()->suspension_reason);
        $this->flushSession();

        $this->assertNotNull($this->complex->fresh()->closed_at);
        $this->assertFalse($this->complex->fresh()->is_active);
        $this->assertSame(0, ComplexMembership::withoutGlobalScopes()->live()->where('complex_id', $this->complex->id)->count());
        $this->assertNotNull(Expense::withoutGlobalScopes()->find($expense->id));
        foreach ([$this->primary, $this->owner] as $member) {
            $me = $this->as($member)->getJson('/api/v1/me')->assertJsonPath('user.dashboard', 'initial');
            $this->assertSame([], $me->json('user.memberships') ?? []);
        }
        // پیش‌فرضِ حساب به مجتمعِ دیگرش می‌رود، ولی مرورگری که در همین مجتمع بود داشبوردِ اولیه را می‌بیند
        $this->assertSame($other->id, $this->tenant->fresh()->complex_id);
        $this->withCredentials()->withCookie(SessionContext::COOKIE, $this->tenant->id.':'.$this->complex->id)->as($this->tenant)
            ->getJson('/api/v1/me')->assertJsonPath('user.dashboard', 'initial');
        $this->assertSame([], app(MembershipLedger::class)->violations());
        $this->assertDatabaseHas('notifications', ['notifiable_id' => $this->owner->id, 'type' => ComplexClosedNotification::class]);
        $this->assertDatabaseMissing('subscriptions', ['complex_id' => $this->complex->id, 'status' => 'active']);

        // دوباره باز نمی‌شود
        $this->as($admin)->postJson("{$url}/activate")->assertStatus(409)->assertJsonPath('code', 'complex.closed');
        $this->as($admin)->withConfirmedPassword()->deleteJson($url)->assertStatus(409);
        // از فهرست می‌رود و فقط با فیلترِ خودش دیده می‌شود
        $ids = fn (string $q): array => array_column($this->as($admin)->getJson("/api/v1/system/complexes{$q}")->assertOk()->json('data'), 'id');
        $this->assertNotContains($this->complex->id, $ids(''));
        $this->assertSame([$this->complex->id], $ids('?status=closed'));
    }

    public function test_the_last_primary_cannot_end_the_membership(): void
    {
        $this->expectExceptionObject(new DomainException('مجتمع باید حداقل یک مدیر اصلی داشته باشد؛ اول یک نفر دیگر را مدیر اصلی کنید.', 'manager.last_primary', 422));
        app(Membership::class)->end($this->primary, $this->primary, $this->complex->id);
    }

    /** زیرِ قفل دوباره سنجیده می‌شود: دو مدیر که هم‌زمان یکدیگر را خارج می‌کنند مجتمع را بی مدیر نمی‌گذارند */
    public function test_a_stale_primary_is_refused_inside_the_lock(): void
    {
        $this->promote($this->primary, $this->owner)->assertOk();
        $this->promote($this->primary, $this->tenant)->assertOk();
        $stale = User::withoutGlobalScopes()->findOrFail($this->owner->id);
        $this->demote($this->primary, $this->owner)->assertOk();

        $this->expectExceptionObject(new DomainException('فقط مدیر اصلی مجتمع مدیران را تعیین می‌کند.', 'manager.primary_only', 403));
        app(ManagerAuthority::class)->demote($stale, $this->tenant, $this->complex);
    }

    /** بندهای ۱۱ و ۱۲: نام، نقش، واحد و موبایل، با هر نوشتاری */
    public function test_the_search_finds_people_the_way_they_are_written_on_the_page(): void
    {
        $find = fn (string $path, string $text): array => array_column(
            $this->as($this->primary)->getJson("/api/v1/managers/{$path}?search=".urlencode($text))->assertOk()->json('data'), 'name');

        foreach (['مستاجر', 'مستأجر', 'بهار مستأجر', 'مستاجر واحد ۲', 'واحد ۲', '۲', '0912 000 0003', '+98 912 000 0003', '۰۰۰۳', 'بهار‌'] as $text) {
            $this->assertSame(['بهار'], $find('unit-members', $text), $text);
        }
        $this->assertSame(['آرش'], $find('members', 'ارش'));
        $this->assertSame(['پریسا'], $find('members', 'مدیر اصلی'));
        $this->assertSame([], $find('members', 'بهار مالک'));
        // تکه‌ی کوتاهِ موبایل همه را نمی‌آورد
        $this->assertSame([], $find('members', '912'));
    }

    public function test_repeated_suspended_and_outside_people_are_refused(): void
    {
        $this->promote($this->primary, $this->primary)->assertStatus(409)->assertJsonPath('code', 'manager.already_primary');
        $this->demote($this->primary, $this->owner)->assertStatus(409)->assertJsonPath('code', 'manager.not_primary');

        $stranger = User::factory()->create(['complex_id' => Complex::factory()->create()->id, 'role' => UserRole::Owner, 'is_active' => true]);
        $this->assertContains($this->promote($this->primary, $stranger)->status(), [403, 404]);
        $this->assertContains($this->put_($this->primary, $stranger, ['guards'])->status(), [403, 404]);

        ComplexMembership::query()->where('user_id', $this->owner->id)->update(['status' => ComplexMembership::SUSPENDED, 'suspended_at' => now()]);
        $this->promote($this->primary, $this->owner)->assertStatus(422)->assertJsonPath('code', 'manager.member_inactive');
        $this->assertSame(1, $this->primaries());
    }

    public function test_the_candidates_are_listed_as_the_document_says(): void
    {
        // مدیرِ اصلی: خودِ مدیران بالای جدول، بعد بقیه به ترتیبِ واحد («جزئیات ۶»، بندِ ۶)
        $members = $this->as($this->primary)->getJson('/api/v1/managers/members')->assertOk()->assertJsonPath('meta.total', 3);
        $this->assertSame(['پریسا', 'بهار', 'آرش'], array_column($members->json('data'), 'name'));
        $this->assertTrue(collect($members->json('data'))->firstWhere('name', 'پریسا')['isSelf']);

        // مدیرِ فرعی: فقط مالک و مستأجر، به ترتیبِ واحد (۲ پیش از ۱۰)
        $units = $this->as($this->primary)->getJson('/api/v1/managers/unit-members')->assertOk();
        $this->assertSame([['بهار', '2', 'مستاجر'], ['آرش', '10', 'مالک']], array_map(fn (array $m) => [$m['name'], $m['unit'], $m['roleLabel']], $units->json('data')));
        $this->assertSame(ManagerPermission::values(), array_column($units->json('permissionOptions'), 'value'));

        $this->as($this->primary)->getJson('/api/v1/managers/unit-members?search='.urlencode('آرش'))->assertOk()->assertJsonPath('meta.total', 1);
        $this->as($this->primary)->getJson('/api/v1/managers/members?search=0000003')->assertOk()->assertJsonPath('data.0.name', 'بهار');
    }

    /** مدیرِ دوم پیش از سوم، حتی اگر عضوِ تازه‌تر یا واحدش بعدتر باشد */
    public function test_primary_managers_lead_the_table_in_the_order_they_became_managers(): void
    {
        $this->promote($this->primary, $this->owner)->assertOk();
        $this->travel(1)->minutes();
        $this->promote($this->primary, $this->tenant)->assertOk();

        $names = fn (): array => array_map(fn (array $m): string => explode(' ', $m['name'])[0], $this->as($this->primary)->getJson('/api/v1/managers/members')->assertOk()->json('data'));
        $this->assertSame(['پریسا', 'آرش', 'بهار'], $names());
        $this->demote($this->primary, $this->owner)->assertOk();
        $this->assertSame(['پریسا', 'بهار', 'آرش'], $names());
    }

    /* ── مدیرِ فرعی ─────────────────────────────────────────────────────── */

    public function test_a_sub_manager_reaches_only_what_was_granted_and_revocation_is_immediate(): void
    {
        $context = $this->complex->id.':owner';
        $this->as($this->owner)->getJson('/api/v1/audience')->assertForbidden()->assertJsonPath('permission', 'announcements');

        $this->grant([ManagerPermission::Announcements->value]);
        $this->as($this->owner)->getJson('/api/v1/audience')->assertOk()->assertHeader('X-Sakena-Context', $context.':announcements');
        $this->as($this->owner)->getJson('/api/v1/me')->assertJsonPath('user.dashboard', 'unit')->assertJsonPath('user.managerPermissions', ['announcements']);
        // مجوزِ یک کار، کارِ دیگر را باز نمی‌کند
        $this->as($this->owner)->postJson('/api/v1/guards', [])->assertForbidden()->assertJsonPath('permission', 'guards');

        $this->grant([]);
        $this->as($this->owner)->getJson('/api/v1/audience')->assertForbidden()->assertHeader('X-Sakena-Context', $context);
        $this->assertSame([], $this->as($this->owner)->getJson('/api/v1/me')->json('user.managerPermissions'));

        $this->assertSame(2, AuditLog::where('action', 'manager.permissions_changed')->count());
    }

    public function test_a_sub_manager_writes_announcements_and_polls_like_the_primary(): void
    {
        $notice = ['title' => 'قطعی آب', 'body' => 'فردا', 'audience' => 'all'];
        $this->as($this->owner)->postJson('/api/v1/announcements', $notice)->assertForbidden();
        $this->assertFalse($this->as($this->owner)->getJson('/api/v1/announcements')->json('canManage'));

        $this->as($this->owner)->getJson('/api/v1/messenger/conversations')->assertOk();
        $group = (int) Conversation::withoutGlobalScopes()->where('complex_id', $this->complex->id)->where('type', Conversation::CHANNEL)->firstOrFail()->id;
        $this->assertNull($this->poll($this->owner, $group)->poll, 'بدون مجوز نظرسنجی ساخت.');

        $this->grant([ManagerPermission::Announcements->value, ManagerPermission::Polls->value]);
        $this->as($this->owner)->postJson('/api/v1/announcements', $notice)->assertSuccessful();
        $this->assertSame($this->owner->id, Announcement::withoutGlobalScopes()->sole()->created_by);
        $this->assertTrue($this->as($this->owner)->getJson('/api/v1/announcements')->json('canManage'));

        $this->assertNotNull($this->poll($this->owner, $group)->poll);
        $messages = $this->as($this->owner)->getJson("/api/v1/messenger/conversations/{$group}/messages")->assertOk()
            ->assertJsonPath('canPoll', true)->assertJsonPath('isAdmin', false);
        $this->assertTrue(collect($messages->json('messages'))->pluck('poll')->filter()->last()['canClose']);
        $this->as($this->tenant)->getJson("/api/v1/messenger/conversations/{$group}/messages")->assertJsonPath('canPoll', false);
    }

    /**
     * ۱۶/۱: مدیرِ فرعی فقط هفت کار دارد. ساکنین، دعوت، قبض، پرداخت، هزینه، تنظیمات، پلن و خودِ مدیران — حتی با همه‌ی هفت
     * مجوز — فقط با مدیرِ اصلی است.
     */
    public function test_a_sub_manager_never_reaches_money_settings_or_managers_even_with_every_permission(): void
    {
        $this->assertSame(
            ['periodic_services', 'guards', 'announcements', 'polls', 'incidents', 'complaints', 'amenities'],
            ManagerPermission::values(),
        );
        $this->grant(ManagerPermission::values());

        foreach (['bill-batches', 'payments/history', 'reports/bills', 'units', 'payments', 'ledger/expenses', 'ledger/incomes', 'ledger/expenses/report', 'rents', 'rents/schedule', 'sent-invitations', 'settlement-account', 'backups', 'managers/members', 'managers/unit-members'] as $path) {
            $this->as($this->owner)->getJson('/api/v1/'.$path)->assertForbidden();
        }
        $this->as($this->owner)->postJson('/api/v1/ledger/expenses', ['title' => 'تعمیر پمپ', 'amount' => 300000, 'type' => 'other', 'date' => now()->toDateString()])->assertForbidden();
        $this->as($this->owner)->putJson('/api/v1/settings', [])->assertForbidden();
        $this->as($this->owner)->post('/subscription/checkout', ['plan' => 'test-advanced', 'months' => 12])->assertForbidden();
        $this->promote($this->owner, $this->owner)->assertForbidden();
        $this->demote($this->owner, $this->primary)->assertForbidden();
        $this->put_($this->owner, $this->tenant, ['guards'])->assertForbidden();

        $this->assertSame(0, Expense::withoutGlobalScope(Expense::APPROVAL_SCOPE)->count());
        $this->assertSame(1, $this->primaries());

        // کلیدِ سیزده‌گانه‌ی قدیم دیگر پذیرفته نمی‌شود (ت-۳)
        $this->put_($this->primary, $this->owner, ['bills'])->assertStatus(422);
        $this->put_($this->primary, $this->owner, ['everything'])->assertStatus(422);
    }

    public function test_permissions_belong_to_this_membership_only(): void
    {
        $other = Complex::factory()->create();
        app(MembershipLedger::class)->start($this->owner, $other, UserRole::Owner, ComplexMembership::SOURCE_DIRECT);
        $this->grant(ManagerPermission::values());

        $authority = app(ManagerAuthority::class);
        $this->assertSame([], $authority->permissionsOf($this->owner, $other->id));

        // عوض شدنِ نسبت با واحد مجوز را نمی‌برد؛ پایانِ عضویت می‌برد
        app(MembershipLedger::class)->changeRole($this->owner->fresh(), UserRole::Tenant, $this->primary, $this->complex->id);
        $this->assertSame(ManagerPermission::values(), $authority->permissionsOf($this->owner, $this->complex->id));
        app(Membership::class)->end($this->owner, $this->primary, $this->complex->id);
        $this->assertSame([], $authority->permissionsOf($this->owner, $this->complex->id));
    }

    public function test_promotion_replaces_the_sub_role_and_demotion_does_not_bring_it_back(): void
    {
        $this->grant([ManagerPermission::Guards->value]);
        $this->promote($this->primary, $this->owner)->assertOk();
        $this->put_($this->primary, $this->owner, [])->assertStatus(422)->assertJsonPath('code', 'manager.primary_permissions');
        $this->demote($this->primary, $this->owner)->assertOk();

        $this->assertSame([], app(ManagerAuthority::class)->permissionsOf($this->owner, $this->complex->id));
    }

    /* ── شرحِ وظایف ─────────────────────────────────────────────────────── */

    public function test_only_the_primary_writes_duties_and_every_member_reads_the_same_list(): void
    {
        $this->duties($this->primary, $this->owner, 'x')->assertStatus(422)->assertJsonPath('code', 'manager.not_manager');
        $this->grant([ManagerPermission::Guards->value]);
        $this->duties($this->owner, $this->owner, 'خودم نوشتم')->assertForbidden();
        $this->duties($this->primary, $this->owner, 'برنامه‌ی نگهبان‌ها')->assertOk();
        $this->duties($this->primary, $this->owner, str_repeat('ا', 1001))->assertStatus(422);

        $manager = $this->as($this->primary)->getJson('/api/v1/managers')->assertOk()->assertJsonPath('canManage', true)->json('data');
        $unit = $this->as($this->tenant)->getJson('/api/v1/managers')->assertOk()->assertJsonPath('canManage', false)->json('data');
        $this->assertSame($manager, $unit);
        $this->assertSame([['پریسا', 'مدیر اصلی'], ['آرش', 'مدیر فرعی']], array_map(fn (array $m) => [$m['name'], $m['roleLabel']], $unit));
        $this->assertSame('برنامه‌ی نگهبان‌ها', $unit[1]['duties']);

        // با رفتنِ آخرین مجوز، از فهرست و همراهش شرحِ وظایف می‌رود
        $this->grant([]);
        $this->assertCount(1, $this->as($this->tenant)->getJson('/api/v1/managers')->json('data'));
        $this->assertNull(ComplexMembership::query()->where('user_id', $this->owner->id)->value('manager_duties'));
    }

    /* ── دادهٔ پیشین ────────────────────────────────────────────────────── */

    public function test_the_migration_turns_old_sub_managers_into_unit_members_with_the_same_permissions(): void
    {
        $migration = require base_path('database/migrations/2026_12_26_000001_equal_primary_managers_and_unit_sub_managers.php');
        $second = User::factory()->create(['complex_id' => $this->complex->id, 'role' => UserRole::ComplexAdmin, 'is_active' => true]);
        $migration->down();
        DB::table('complex_memberships')->where('user_id', $second->id)->update(['permissions' => json_encode(['guards'])]);
        $migration->up();

        $this->assertSame(UserRole::ComplexAdmin, $this->role($this->primary));
        $this->assertSame(UserRole::Owner, $this->role($second));
        $this->assertSame(UserRole::Owner, User::withoutGlobalScopes()->findOrFail($second->id)->role);
        $this->assertSame(['guards'], app(ManagerAuthority::class)->permissionsOf($second, $this->complex->id));
    }

    public function test_the_old_keys_are_dropped_from_stored_memberships(): void
    {
        DB::table('complex_memberships')->where('user_id', $this->owner->id)->update(['permissions' => json_encode(['bills', 'announcements', 'operations', 'residents_view'])]);

        $migration = require base_path('database/migrations/2026_12_22_000003_narrow_sub_manager_permissions.php');
        $migration->up();

        $this->assertSame(['announcements'], app(ManagerAuthority::class)->permissionsOf($this->owner->fresh(), $this->complex->id));
    }

    /* ── کمکی ───────────────────────────────────────────────────────────── */

    private function resident(string $phone, string $name, string $unit, ResidentRelation $relation): User
    {
        $role = $relation === ResidentRelation::Tenant ? UserRole::Tenant : UserRole::Owner;
        $user = User::factory()->create(['complex_id' => $this->complex->id, 'role' => $role, 'is_active' => true, 'phone' => $phone, 'name' => $name]);
        $home = Unit::factory()->create(['complex_id' => $this->complex->id, 'unit_number' => $unit]);
        app(TenureService::class)->open($home, $user, $relation, 100, now()->subYear());

        return $user;
    }

    private function promote(User $by, User $member): TestResponse
    {
        return $this->as($by)->withConfirmedPassword()->postJson("/api/v1/managers/{$member->id}/primary");
    }

    private function demote(User $by, User $member): TestResponse
    {
        return $this->as($by)->withConfirmedPassword()->deleteJson("/api/v1/managers/{$member->id}/primary");
    }

    private function duties(User $by, User $member, string $duties): TestResponse
    {
        return $this->as($by)->putJson("/api/v1/managers/{$member->id}/duties", ['duties' => $duties]);
    }

    /** @param  list<string>  $permissions */
    private function put_(User $by, User $member, array $permissions): TestResponse
    {
        return $this->as($by)->withConfirmedPassword()->putJson("/api/v1/managers/{$member->id}/permissions", ['permissions' => $permissions]);
    }

    /** @param  list<string>  $permissions */
    private function grant(array $permissions): void
    {
        $this->put_($this->primary, $this->owner, $permissions)->assertOk();
    }

    private function poll(User $by, int $conversation): Message
    {
        $id = $this->as($by)->postJson("/api/v1/messenger/conversations/{$conversation}/messages", [
            'body' => 'رأی بدهید', 'poll_question' => 'رنگ لابی؟', 'poll_options' => ['سفید', 'کرم'],
        ])->assertCreated()->json('message.id');

        return Message::withoutGlobalScopes()->findOrFail($id);
    }

    private function role(User $user): UserRole
    {
        return ComplexMembership::withoutGlobalScopes()->live()->where('user_id', $user->id)->where('complex_id', $this->complex->id)->firstOrFail()->role;
    }

    private function primaries(): int
    {
        return ComplexMembership::withoutGlobalScopes()->active()->where('complex_id', $this->complex->id)->where('role', UserRole::ComplexAdmin->value)->count();
    }

    private function as(User $user): static
    {
        $this->flushSession();

        return $this->actingAs(User::withoutGlobalScopes()->findOrFail($user->id));
    }

    /** @return array<string, mixed> */
}
