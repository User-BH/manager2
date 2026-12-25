<?php

namespace Tests\Feature;

use App\Enums\ManagerPermission;
use App\Enums\PlanTier;
use App\Enums\ResidentRelation;
use App\Enums\SmsTemplate;
use App\Enums\UserRole;
use App\Models\Complex;
use App\Models\ComplexGuard;
use App\Models\ComplexInvitation;
use App\Models\ComplexMembership;
use App\Models\PeriodicService;
use App\Models\PhoneBookContact;
use App\Models\SmsCampaign;
use App\Models\Unit;
use App\Models\UnitDeclaration;
use App\Models\User;
use App\Services\Account\BulkInvitations;
use App\Services\Account\Membership;
use App\Services\Account\MembershipLedger;
use App\Services\Sms\SmsManager;
use App\Services\Units\TenureService;
use App\Support\Jalali;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Mockery;
use Tests\Concerns\TestPlans;
use Tests\TestCase;

/**
 * ارتباط با اعضا (۱۴/۵؛ سندِ مدیر ۷ و ۸، سندِ واحد ۱۹–۲۸): دفترچه‌ی تلفن، مدیران برای واحد، عملِ گروهی روی درخواست‌ها،
 * دعوتِ چندشماره و تاریخچه‌ی دعوت.
 */
class CommunityContactsTest extends TestCase
{
    use RefreshDatabase;

    private Complex $complex;

    private User $primary;

    private User $sub;

    private User $owner;

    private User $tenant;

    private Unit $unitA;

    private Unit $unitB;

    private Unit $unitC;

    protected function setUp(): void
    {
        parent::setUp();

        $this->complex = Complex::factory()->create();
        TestPlans::subscribe($this->complex, PlanTier::Advanced);
        $this->primary = User::factory()->create(['complex_id' => $this->complex->id, 'role' => UserRole::ComplexAdmin, 'is_active' => true, 'phone' => '09120000201', 'name' => 'مدیر اصلی']);
        $invited = User::factory()->create(['complex_id' => null, 'role' => UserRole::Owner, 'is_active' => true, 'phone' => '09120000202', 'name' => 'مدیر فرعی']);
        app(MembershipLedger::class)->start($invited, $this->complex, UserRole::Owner, ComplexMembership::SOURCE_INVITATION);
        $this->sub = $invited->fresh();
        app(TenureService::class)->open(Unit::factory()->create(['complex_id' => $this->complex->id, 'unit_number' => '99']), $this->sub, ResidentRelation::Owner);
        ComplexMembership::query()->where('user_id', $this->sub->id)->update(['permissions' => json_encode([ManagerPermission::Guards->value])]);
        $this->unitA = Unit::factory()->create(['complex_id' => $this->complex->id, 'unit_number' => '11']);
        $this->unitB = Unit::factory()->create(['complex_id' => $this->complex->id, 'unit_number' => '12']);
        $this->unitC = Unit::factory()->create(['complex_id' => $this->complex->id, 'unit_number' => '13']);
        $this->owner = $this->resident('09120000203', 'مالک یازده', $this->unitA, ResidentRelation::Owner);
        $this->tenant = $this->resident('09120000204', 'مستاجر دوازده', $this->unitB, ResidentRelation::Tenant);
    }

    /* ── دفترچه‌ی تلفن ─────────────────────────────────────────────────── */

    /** ۱۶/۶: مدیر همه را به ترتیبِ واحد می‌بیند؛ واحد فقط مدیران، طرفِ دیگرِ همان واحد، سرویس، نگهبان و شماره‌های خودش */
    public function test_the_manager_sees_every_unit_in_order_and_a_unit_sees_only_its_other_side(): void
    {
        $this->contact('آتش‌نشانی', '125');
        $other = $this->resident('09120000205', 'مالک دوازده', $this->unitB, ResidentRelation::Owner);

        $all = $this->book($this->primary);
        $this->assertTrue($all->json('manages'));
        $this->assertSame(
            ['مدیر اصلی', 'مدیر فرعی', 'مالک یازده', 'مالک دوازده', 'مستاجر دوازده', 'آتش‌نشانی'],
            array_column($all->json('items'), 'name'),
        );
        $this->assertSame('مستأجر واحد ۱۲', collect($all->json('items'))->firstWhere('name', 'مستاجر دوازده')['role']);

        // مستأجرِ ۱۲: مدیران و مالکِ همان واحد؛ نه مالکِ ۱۱، نه خودش، نه شماره‌ی دستیِ مدیر
        $this->assertSame(['مدیر اصلی', 'مدیر فرعی', 'مالک دوازده'], array_column($this->book($this->tenant)->json('items'), 'name'));
        $this->assertSame(['مدیر اصلی', 'مدیر فرعی', 'مستاجر دوازده'], array_column($this->book($other)->json('items'), 'name'));
        // جست‌وجو هم راهِ میان‌بر نیست: نه با شماره، نه با نام، نه با واحد
        foreach (['09120000203', 'یازده', 'واحد 11', 'مالک واحد ۱۱', '125'] as $term) {
            $this->assertSame([], $this->book($this->tenant, ['q' => $term])->json('items'), $term);
        }
    }

    /** نوشتنِ شماره‌ی واحدِ دیگری تلفنِ صاحبش را نمی‌دهد: «طرفِ دیگر» از دوره‌ی سکونتِ واقعی است */
    public function test_claiming_a_taken_unit_number_reveals_nobody(): void
    {
        $stranger = User::factory()->create(['complex_id' => $this->complex->id, 'role' => UserRole::Tenant, 'is_active' => true, 'phone' => '09120000206', 'name' => 'مدعی']);
        UnitDeclaration::withoutGlobalScopes()->create(['complex_id' => $this->complex->id, 'user_id' => $stranger->id, 'relation' => ResidentRelation::Tenant, 'unit_number' => '12', 'details' => ['floor' => 1, 'area' => 80, 'rooms_count' => 2, 'bathrooms_count' => 1]]);

        $this->assertSame(['مدیر اصلی', 'مدیر فرعی'], array_column($this->book($stranger)->json('items'), 'name'));
        $this->assertSame('مستأجر واحد ۱۲', collect($this->book($this->primary)->json('items'))->firstWhere('name', 'مدعی')['role']);
    }

    public function test_the_book_is_searched_by_number_name_and_role(): void
    {
        $this->contact('حسن آقا', '02188883333', ['title' => 'آسانسورچی']);
        $names = fn (string $q): array => array_column($this->book($this->primary, ['q' => $q])->json('items'), 'name');

        $this->assertSame(['حسن آقا'], $names('آسانسور'));
        $this->assertSame(['حسن آقا'], $names('۰۲۱ ۸۸۸۸ ۳۳۳۳'));
        $this->assertSame(['مستاجر دوازده'], $names('مستأجر واحد ۱۲'));
        $this->assertSame(['مستاجر دوازده'], $names('مستأجر'));
        $this->assertSame(['مالک یازده'], $names('+98 912 000 0203'));
        $this->assertSame(['مدیر فرعی'], $names('فرعي'), '«ي» عربی');
        $this->assertSame([], $names('%'.'__'.'zz'));
    }

    /** ۱۶/۱: دفترچه و ساکنین فقط با مدیرِ اصلی است؛ مدیرِ فرعی — با هر هفت مجوز — همان را می‌بیند که هر عضو */
    public function test_a_sub_manager_sees_the_book_like_any_member(): void
    {
        $this->grant(ManagerPermission::values());

        $view = $this->book($this->sub)->assertJsonPath('manages', false);
        $this->assertNotContains('مالک یازده', array_column($view->json('items'), 'name'));
    }

    public function test_a_number_a_unit_adds_is_seen_by_nobody_else(): void
    {
        $id = (int) $this->as($this->owner)->postJson('/api/v1/phone-book/contacts', [...$this->contactBody('پزشک خانواده', '02111112222'), 'owner_user_id' => $this->tenant->id])->assertCreated()->json('id');
        $this->assertSame($this->owner->id, PhoneBookContact::findOrFail($id)->owner_user_id, 'صاحب ردیف از بدنه خوانده نمی‌شود.');

        $this->assertContains('پزشک خانواده', array_column($this->book($this->owner)->json('items'), 'name'));
        foreach ([$this->primary, $this->sub, $this->tenant] as $viewer) {
            $this->assertNotContains('پزشک خانواده', array_column($this->book($viewer)->json('items'), 'name'));
            $this->as($viewer)->putJson("/api/v1/phone-book/contacts/{$id}", $this->contactBody('تغییر', '02100000000'))->assertNotFound();
            $this->as($viewer)->postJson("/api/v1/phone-book/contacts/{$id}/deactivate")->assertNotFound();
        }
        $this->assertDatabaseMissing('audit_logs', ['action' => 'phone_book.created']);

        // برعکس هم: واحد به شماره‌ی مجتمع دست نمی‌زند
        $shared = $this->contact('برق‌کار', '02155556666');
        $this->as($this->owner)->postJson("/api/v1/phone-book/contacts/{$shared}/deactivate")->assertNotFound();

        $this->as($this->owner)->postJson("/api/v1/phone-book/contacts/{$id}/deactivate")->assertOk();
        $this->assertNotContains('پزشک خانواده', array_column($this->book($this->owner)->json('items'), 'name'));
    }

    public function test_another_complex_stays_invisible(): void
    {
        $other = Complex::factory()->create();
        $foreign = User::factory()->create(['complex_id' => $other->id, 'role' => UserRole::ComplexAdmin, 'is_active' => true, 'phone' => '09120000299', 'name' => 'مدیر بیگانه']);
        $id = $this->contact('برق‌کار', '02155556666');

        $this->assertNotContains('مدیر بیگانه', array_column($this->book($this->primary)->json('items'), 'name'));
        $this->assertNotContains('برق‌کار', array_column($this->book($foreign)->json('items'), 'name'));
        $this->as($foreign)->putJson("/api/v1/phone-book/contacts/{$id}", $this->contactBody('تغییر', '02100000000'))->assertNotFound();
        $this->as($foreign)->postJson("/api/v1/phone-book/contacts/{$id}/deactivate")->assertNotFound();
    }

    public function test_a_contact_is_validated_and_deactivated_not_deleted(): void
    {
        $this->as($this->primary)->postJson('/api/v1/phone-book/contacts', $this->contactBody('شماره بد', 'abc'))->assertStatus(422)->assertJsonValidationErrors('phone');
        $this->as($this->primary)->postJson('/api/v1/phone-book/contacts', ['name' => 'بی‌سمت', 'phone' => '125'])->assertStatus(422)->assertJsonValidationErrors('title');

        $id = $this->contact('آتش‌نشانی', '۱۲۵', ['category' => 'emergency']);
        $this->assertSame('125', PhoneBookContact::findOrFail($id)->phone, 'رقم فارسی نرمال می‌شود.');

        $this->as($this->primary)->postJson("/api/v1/phone-book/contacts/{$id}/deactivate")->assertOk();
        $this->assertNotContains('آتش‌نشانی', array_column($this->book($this->primary)->json('items'), 'name'));
        $this->assertNotNull(PhoneBookContact::findOrFail($id)->deactivated_at);
    }

    /**
     * «جزئیات ۱»، بندِ ۱۳: سرویس و نگهبان با نام، شماره و سمت برای مدیر و واحد؛ سمتِ سرویس از «نوع» و نام از «عنوان»، نه هر دو
     * از عنوان. فهرست کپی ندارد: با هر تغییر همان لحظه عوض می‌شود.
     */
    public function test_services_guards_and_managers_fill_the_book_by_themselves_and_stay_live(): void
    {
        $service = fn (array $data): PeriodicService => tap((new PeriodicService)->forceFill([
            'complex_id' => $this->complex->id, 'status' => PeriodicService::ACTIVE, 'repeat' => PeriodicService::MONTHLY, 'start_date' => '2026-01-01', 'start_time' => '09:00', ...$data,
        ]))->save();
        $cleaner = $service(['title' => 'علی احمدی', 'category' => 'cleaning', 'contact_phone' => '09121110001']);
        $service(['title' => 'سرویس ماهانه', 'category' => 'other', 'category_other' => 'کلیدساز', 'contact_name' => 'رضا کریمی', 'contact_phone' => '09121110002']);
        $guard = tap((new ComplexGuard)->forceFill(['complex_id' => $this->complex->id, 'name' => 'مراد نوری', 'phone' => '09121110003', 'show_phone' => true, 'is_active' => true]))->save();

        $rows = fn (User $by, array $query = []): array => collect($this->book($by, $query)->json('items'))
            ->map(fn (array $r): string => $r['name'].'|'.$r['phone'].'|'.$r['role'])->all();
        foreach ([$this->primary, $this->owner] as $viewer) {
            foreach (['علی احمدی|09121110001|نظافت', 'رضا کریمی|09121110002|کلیدساز', 'مراد نوری|09121110003|نگهبان', 'مدیر اصلی|09120000201|مدیر اصلی'] as $row) {
                $this->assertContains($row, $rows($viewer));
            }
        }
        $this->assertSame(['علی احمدی|09121110001|نظافت'], $rows($this->owner, ['q' => 'نظافت']));
        $this->assertSame(['مراد نوری|09121110003|نگهبان'], $rows($this->owner, ['q' => 'مراد نگهبان']));
        $this->assertSame(['رضا کریمی|09121110002|کلیدساز'], $rows($this->primary, ['q' => '۰۰۰۲']));

        $cleaner->forceFill(['status' => PeriodicService::REMOVED])->save();
        $guard->forceFill(['removed_at' => now()])->save();
        ComplexMembership::query()->where('user_id', $this->sub->id)->update(['permissions' => null]);
        $after = array_column($this->book($this->owner)->json('items'), 'name');
        $this->assertSame(['مدیر اصلی', 'رضا کریمی'], $after);
    }

    /* ── مدیران برای واحد ─────────────────────────────────────────────── */

    public function test_a_resident_reads_managers_with_real_permissions_and_cannot_change_anything(): void
    {
        $this->grant([ManagerPermission::Guards->value]);
        $this->as($this->primary)->putJson("/api/v1/managers/{$this->sub->id}/duties", ['duties' => 'شیفت شب'])->assertOk();

        $response = $this->as($this->owner)->getJson('/api/v1/managers')->assertOk()->assertJsonPath('canManage', false);
        $rows = collect($response->json('data'));
        $primary = $rows->firstWhere('name', 'مدیر اصلی');
        $sub = $rows->firstWhere('name', 'مدیر فرعی');
        $this->assertCount(2, $rows, 'عضو بدون مجوز در فهرست مدیران نیست.');
        $this->assertSame('مدیر اصلی', $primary['roleLabel']);
        $this->assertCount(count(ManagerPermission::cases()), $primary['permissions']);
        $this->assertSame('مدیر فرعی', $sub['roleLabel']);
        $this->assertSame([ManagerPermission::Guards->label()], array_column($sub['permissions'], 'label'), 'مدیر فرعی معادل مدیر اصلی نیست.');
        $this->assertSame('شیفت شب', $sub['duties']);
        $this->assertSame('09120000201', $primary['phone']);

        $this->as($this->owner)->withConfirmedPassword()->putJson("/api/v1/managers/{$this->sub->id}/permissions", ['permissions' => ManagerPermission::values()])->assertForbidden();
        $this->as($this->owner)->putJson("/api/v1/managers/{$this->sub->id}/duties", ['duties' => 'x'])->assertForbidden();
        $this->as($this->owner)->getJson('/api/v1/managers/members')->assertForbidden();
        $this->as($this->owner)->getJson('/api/v1/managers/unit-members')->assertForbidden();
    }

    /* ── عملِ گروهی روی درخواست‌ها ─────────────────────────────────────── */

    public function test_bulk_approval_reports_each_request_and_one_failure_does_not_undo_the_rest(): void
    {
        $good = $this->joinRequest('09120000301', 'متقاضی خوب');
        $badUnit = $this->joinRequest('09120000302', 'واحد بیگانه');
        $taken = $this->joinRequest('09120000303', 'مالک دوم');
        $foreignUnit = Unit::factory()->create(['complex_id' => Complex::factory()->create()->id]);
        $foreignRequest = ComplexInvitation::create(['complex_id' => $foreignUnit->complex_id, 'direction' => ComplexInvitation::REQUEST, 'status' => ComplexInvitation::PENDING, 'role' => UserRole::Owner, 'phone' => '09120000304']);

        $response = $this->as($this->primary)->postJson('/api/v1/join-requests/bulk-approve', ['items' => [
            ['id' => $good->id, 'role' => 'tenant', 'unit_id' => $this->unitC->id],
            ['id' => $badUnit->id, 'role' => 'tenant', 'unit_id' => $foreignUnit->id],
            // واحدِ ۱۱ مالکِ ۱۰۰٪ دارد
            ['id' => $taken->id, 'role' => 'owner', 'unit_id' => $this->unitA->id],
            ['id' => $foreignRequest->id, 'role' => 'tenant', 'unit_id' => $this->unitC->id],
        ]])->assertOk();

        $this->assertSame(1, $response->json('succeeded'));
        $this->assertSame(3, $response->json('failed'));
        $results = collect($response->json('results'))->keyBy('id');
        $this->assertTrue($results[$good->id]['ok']);
        $this->assertFalse($results[$badUnit->id]['ok']);
        $this->assertFalse($results[$taken->id]['ok']);
        $this->assertFalse($results[$foreignRequest->id]['ok']);
        $this->assertSame('این درخواست پیدا نشد.', $results[$foreignRequest->id]['message']);

        $this->assertSame(ComplexInvitation::ACCEPTED, $good->fresh()->status);
        $this->assertSame(ComplexInvitation::PENDING, $taken->fresh()->status);
        $this->assertSame(ComplexInvitation::PENDING, $foreignRequest->fresh()->status);
        $this->assertSame(1, ComplexMembership::where('complex_id', $this->complex->id)->where('user_id', $good->user_id)->where('status', ComplexMembership::ACTIVE)->count());

        // تأییدِ دوباره عضویتِ تکراری نمی‌سازد
        $again = $this->as($this->primary)->postJson('/api/v1/join-requests/bulk-approve', ['items' => [['id' => $good->id, 'role' => 'tenant', 'unit_id' => $this->unitC->id]]])->assertOk();
        $this->assertSame(0, $again->json('succeeded'));
        $this->assertSame(1, ComplexMembership::where('complex_id', $this->complex->id)->where('user_id', $good->user_id)->count());
    }

    public function test_bulk_rejection_needs_the_permission_and_never_touches_a_decided_request(): void
    {
        $open = $this->joinRequest('09120000311', 'رد شو');
        $decided = $this->joinRequest('09120000312', 'تأییدشده');
        $this->as($this->primary)->postJson("/api/v1/join-requests/{$decided->id}/approve", ['role' => 'tenant', 'unit_id' => $this->unitC->id])->assertOk();

        $this->as($this->sub)->postJson('/api/v1/join-requests/bulk-reject', ['ids' => [$open->id]])->assertForbidden();
        $this->as($this->owner)->postJson('/api/v1/join-requests/bulk-reject', ['ids' => [$open->id]])->assertForbidden();
        $this->as($this->primary)->postJson('/api/v1/join-requests/bulk-reject', ['ids' => [$open->id, $open->id]])->assertStatus(422);

        $response = $this->as($this->primary)->postJson('/api/v1/join-requests/bulk-reject', ['ids' => [$open->id, $decided->id]])->assertOk();
        $this->assertSame(1, $response->json('succeeded'));
        $this->assertSame(ComplexInvitation::DECLINED, $open->fresh()->status);
        $this->assertSame(ComplexInvitation::ACCEPTED, $decided->fresh()->status);
    }

    /* ── دعوتِ چندشماره ───────────────────────────────────────────────── */

    public function test_bulk_invite_reports_every_number_and_creates_no_membership(): void
    {
        $response = $this->invite([
            $this->row('۰۹۱۲۰۰۰۰۴۰۱', $this->unitC),
            $this->row('09120000401', $this->unitC),
            $this->row('12345', $this->unitC),
            $this->row('09120000203', $this->unitC),
            $this->row('09120000402', Unit::factory()->create(['complex_id' => Complex::factory()->create()->id])),
        ])->assertOk();

        $this->assertSame(['invited', 'duplicate', 'invalid', 'failed', 'failed'], array_column($response->json('results'), 'status'));
        $this->assertSame(1, $response->json('invited'));
        $this->assertSame(4, $response->json('failed'));
        $this->assertStringContainsString('/invite#', $response->json('results.0.link'));
        $this->assertNull($response->json('results.1.link'));
        $this->assertSame('not_requested', $response->json('results.0.sms'));

        $this->assertSame(1, ComplexInvitation::where('phone', '09120000401')->count());
        $this->assertSame(0, User::where('phone', '09120000401')->count(), 'دعوت حساب نمی‌سازد.');
        $this->assertSame(0, SmsCampaign::count(), 'بدون درخواست پیامک، سهمیه مصرف نمی‌شود.');
    }

    public function test_the_row_limit_and_permission_are_enforced_on_the_server(): void
    {
        $rows = array_map(fn ($i) => $this->row('0912000'.str_pad((string) $i, 4, '0', STR_PAD_LEFT), $this->unitC), range(1, BulkInvitations::MAX_IMPORT + 1));
        $this->invite($rows)->assertStatus(422)->assertJsonValidationErrors('rows');

        $this->as($this->sub)->postJson('/api/v1/sent-invitations/bulk', ['rows' => [$this->row('09120000401', $this->unitC)]])->assertForbidden();
        $this->as($this->owner)->postJson('/api/v1/sent-invitations/bulk', ['rows' => [$this->row('09120000401', $this->unitC)]])->assertForbidden();
    }

    public function test_invitation_sms_uses_one_quota_unit_and_never_carries_the_token(): void
    {
        $sent = [];
        $sms = Mockery::mock(SmsManager::class);
        $sms->shouldReceive('sendTemplate')->andReturnUsing(function (string $phone, SmsTemplate $template, array $values) use (&$sent) {
            $sent[] = [$phone, $template, $values];

            return $phone !== '09120000402';
        });
        $this->app->instance(SmsManager::class, $sms);

        $response = $this->invite([$this->row('09120000401', $this->unitC), $this->row('09120000402', $this->unitB), $this->row('bad', $this->unitC)], true)->assertOk();

        $this->assertSame(['sent', 'failed', 'not_requested'], array_column($response->json('results'), 'sms'));
        $this->assertSame(2, $response->json('invited'), 'شکست پیامک دعوت را باطل نمی‌کند.');
        $this->assertSame(1, SmsCampaign::count(), 'یک ارسال به این گروه یک واحد سهمیه است.');
        $this->assertSame(1, SmsCampaign::sole()->delivered);
        $this->assertSame(1, SmsCampaign::sole()->failed);
        $this->assertCount(2, $sent);
        $this->assertSame(SmsTemplate::Invitation, $sent[0][1]);
        $this->assertStringNotContainsString('#', (string) $sent[0][2]['link']);
        $this->assertStringNotContainsString('invite', (string) $sent[0][2]['link']);
    }

    public function test_an_exhausted_quota_or_missing_permission_skips_sms_but_keeps_the_invitations(): void
    {
        $sms = Mockery::mock(SmsManager::class);
        $sms->shouldNotReceive('sendTemplate');
        $this->app->instance(SmsManager::class, $sms);

        // پلنِ پایه: ۱ بار در ماه
        $basic = Complex::factory()->create();
        $manager = User::factory()->create(['complex_id' => $basic->id, 'role' => UserRole::ComplexAdmin, 'is_active' => true, 'phone' => '09120000500']);
        $unit = Unit::factory()->create(['complex_id' => $basic->id, 'unit_number' => '1']);
        SmsCampaign::create(['complex_id' => $basic->id, 'period' => Jalali::currentPeriod(), 'sequence' => 1, 'sent_by' => $manager->id, 'recipients' => 1, 'template' => 'x']);

        $options = $this->as($manager)->getJson('/api/v1/sent-invitations/bulk')->assertOk();
        $this->assertFalse($options->json('canSendSms'));

        $response = $this->as($manager)->postJson('/api/v1/sent-invitations/bulk', ['rows' => [$this->row('09120000501', $unit)], 'send_sms' => true])->assertOk();
        $this->assertSame('skipped', $response->json('results.0.sms'));
        $this->assertSame('invited', $response->json('results.0.status'));
        $this->assertNotNull($response->json('smsNote'));
        $this->assertSame(1, SmsCampaign::where('complex_id', $basic->id)->count());

        // دعوت و پیامک فقط با مدیرِ اصلی است (۱۶/۱): مدیرِ فرعی نه دعوت می‌فرستد نه سهمیه را مصرف می‌کند
        $this->grant(ManagerPermission::values());
        $this->as($this->sub)->getJson('/api/v1/sent-invitations/bulk')->assertForbidden();
        $this->as($this->sub)->postJson('/api/v1/sent-invitations/bulk', ['rows' => [$this->row('09120000502', $this->unitC)], 'send_sms' => true])->assertForbidden();
        $this->assertSame(0, SmsCampaign::where('complex_id', $this->complex->id)->count());
    }

    /* ── تاریخچه و QR ──────────────────────────────────────────────────── */

    public function test_history_shows_every_invitation_state_without_tokens_and_only_for_this_complex(): void
    {
        $ledger = app(Membership::class);
        [$pending] = $ledger->invite($this->complex, '09120000601', UserRole::Tenant, $this->unitC, $this->primary);
        [$revoked] = $ledger->invite($this->complex, '09120000602', UserRole::Tenant, $this->unitC, $this->primary);
        $ledger->revoke($revoked);
        [$expired] = $ledger->invite($this->complex, '09120000603', UserRole::Tenant, $this->unitC, $this->primary);
        $expired->forceFill(['expires_at' => now()->subDay()])->save();

        $other = Complex::factory()->create();
        ComplexInvitation::create(['complex_id' => $other->id, 'direction' => ComplexInvitation::INVITE, 'status' => ComplexInvitation::PENDING, 'role' => UserRole::Owner, 'phone' => '09120000699']);

        $all = $this->as($this->primary)->getJson('/api/v1/sent-invitations/history')->assertOk();
        $labels = collect($all->json('data'))->pluck('statusLabel', 'phone');
        $this->assertSame('در انتظار', $labels['09120000601']);
        $this->assertSame('لغوشده', $labels['09120000602']);
        $this->assertSame('منقضی‌شده', $labels['09120000603']);
        $this->assertArrayNotHasKey('09120000699', $labels->all());
        $this->assertArrayNotHasKey('token_hash', $all->json('data.0'));
        $this->assertSame('مدیر اصلی', $all->json('data.0.invitedBy'));

        $this->assertSame(1, $this->as($this->primary)->getJson('/api/v1/sent-invitations/history?status=expired')->json('meta.total'));
        $this->assertSame(1, $this->as($this->primary)->getJson('/api/v1/sent-invitations/history?status=pending')->json('meta.total'));
        $this->assertSame($pending->phone, $this->as($this->primary)->getJson('/api/v1/sent-invitations/history?status=pending')->json('data.0.phone'));

        $request = $this->joinRequest('09120000611', 'متقاضی');
        $this->as($this->primary)->postJson("/api/v1/join-requests/{$request->id}/reject")->assertOk();
        $this->assertSame('ردشده', $this->as($this->primary)->getJson('/api/v1/sent-invitations/history?kind=requests')->json('data.0.statusLabel'));

        $this->as($this->owner)->getJson('/api/v1/sent-invitations/history')->assertForbidden();
    }

    public function test_revoking_an_invitation_never_ends_a_membership_already_created(): void
    {
        [$invitation] = app(Membership::class)->invite($this->complex, '09120000621', UserRole::Tenant, $this->unitC, $this->primary);
        $user = User::factory()->create(['complex_id' => null, 'role' => UserRole::Owner, 'is_active' => true, 'phone' => '09120000621']);
        app(Membership::class)->accept($invitation, $user);

        $this->as($this->primary)->deleteJson("/api/v1/sent-invitations/{$invitation->id}")->assertStatus(422);
        $this->assertSame(1, ComplexMembership::where('user_id', $user->id)->where('complex_id', $this->complex->id)->where('status', ComplexMembership::ACTIVE)->count());
    }

    public function test_the_print_design_gets_the_complex_name_from_the_join_link(): void
    {
        $response = $this->as($this->primary)->postJson('/api/v1/join-link')->assertCreated();
        $this->assertSame($this->complex->name, $response->json('complexName'));
        $this->assertStringContainsString('/join', (string) $response->json('link'));
    }

    /* ── کمکی ───────────────────────────────────────────────────────────── */

    private function resident(string $phone, string $name, Unit $unit, ResidentRelation $relation): User
    {
        $role = $relation === ResidentRelation::Owner ? UserRole::Owner : UserRole::Tenant;
        $user = User::factory()->create(['complex_id' => $this->complex->id, 'role' => $role, 'is_active' => true, 'phone' => $phone, 'name' => $name]);
        app(TenureService::class)->open($unit, $user, $relation, 100, now()->subYear());

        return $user;
    }

    /** @param  array<string, mixed>  $query */
    private function book(User $viewer, array $query = []): TestResponse
    {
        return $this->as($viewer)->getJson('/api/v1/phone-book?'.http_build_query($query))->assertOk();
    }

    /** @param  array<string, string>  $extra */
    private function contact(string $name, string $phone, array $extra = []): int
    {
        return (int) $this->as($this->primary)->postJson('/api/v1/phone-book/contacts', $this->contactBody($name, $phone, $extra))->assertCreated()->json('id');
    }

    /**
     * @param  array<string, string>  $extra
     * @return array<string, string>
     */
    private function contactBody(string $name, string $phone, array $extra = []): array
    {
        return ['category' => 'service_provider', 'title' => 'سرویس‌کار', 'name' => $name, 'phone' => $phone, ...$extra];
    }

    private function joinRequest(string $phone, string $name): ComplexInvitation
    {
        $user = User::factory()->create(['complex_id' => null, 'role' => UserRole::Owner, 'is_active' => true, 'phone' => $phone, 'name' => $name]);

        return ComplexInvitation::create(['complex_id' => $this->complex->id, 'user_id' => $user->id, 'phone' => $phone, 'direction' => ComplexInvitation::REQUEST, 'status' => ComplexInvitation::PENDING, 'role' => UserRole::Owner]);
    }

    /** @return array{phone: string, role: string, unit_id: int} */
    private function row(string $phone, Unit $unit): array
    {
        return ['phone' => $phone, 'role' => 'tenant', 'unit_id' => $unit->id];
    }

    /** @param  list<array<string, mixed>>  $rows */
    private function invite(array $rows, bool $sms = false): TestResponse
    {
        return $this->as($this->primary)->postJson('/api/v1/sent-invitations/bulk', ['rows' => $rows, 'send_sms' => $sms]);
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
}
