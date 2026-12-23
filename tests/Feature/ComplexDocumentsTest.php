<?php

namespace Tests\Feature;

use App\Enums\ManagerPermission;
use App\Enums\PlanTier;
use App\Enums\ResidentRelation;
use App\Enums\UserRole;
use App\Models\Complex;
use App\Models\ComplexMembership;
use App\Models\Contract;
use App\Models\ContractParty;
use App\Models\Message;
use App\Models\MessagePoll;
use App\Models\PollOption;
use App\Models\Unit;
use App\Models\User;
use App\Notifications\OperationNotification;
use App\Services\Account\MembershipLedger;
use App\Services\Backup\BackupBuilder;
use App\Services\Operations\ServiceSchedule;
use App\Services\Units\TenureService;
use App\Support\PrivateFiles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use ReflectionMethod;
use Tests\Concerns\TestPlans;
use Tests\TestCase;

/**
 * اسنادِ مجتمع (۱۴/۷؛ سندِ مدیر ۲۱ و ۲۲، سندِ واحد ۷۸–۸۸، آزمونِ ۱۴۱): نسخه و تأیید، مرزِ دیدن در خودِ کوئری، قراردادِ خصوصی، فایلِ
 * مجوزدار، هشدارِ یکتا و دروازه‌ی پلن.
 */
class ComplexDocumentsTest extends TestCase
{
    use RefreshDatabase;

    private Complex $complex;

    private User $primary;

    private User $sub;

    private User $owner;

    private User $tenant;

    private User $neighbor;

    private Unit $unit;

    private Unit $neighborUnit;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(PrivateFiles::name());

        // قرارداد قابلیتِ پیشرفته‌ی **تجاری** است (ماتریسِ ۱۶)
        $this->complex = Complex::factory()->commercial()->create();
        TestPlans::subscribe($this->complex, PlanTier::Advanced);
        $this->primary = User::factory()->create(['complex_id' => $this->complex->id, 'role' => UserRole::ComplexAdmin, 'is_active' => true, 'phone' => '09120000801', 'name' => 'مدیر اصلی']);
        $invited = User::factory()->create(['complex_id' => null, 'role' => UserRole::Owner, 'is_active' => true, 'phone' => '09120000802', 'name' => 'مدیر فرعی']);
        app(MembershipLedger::class)->start($invited, $this->complex, UserRole::Owner, ComplexMembership::SOURCE_INVITATION);
        $this->sub = $invited->fresh();
        app(TenureService::class)->open(Unit::factory()->create(['complex_id' => $this->complex->id, 'unit_number' => '99']), $this->sub, ResidentRelation::Owner);
        $this->unit = Unit::factory()->create(['complex_id' => $this->complex->id, 'unit_number' => '31']);
        $this->neighborUnit = Unit::factory()->create(['complex_id' => $this->complex->id, 'unit_number' => '32']);
        $this->owner = $this->resident('09120000803', 'مالک یک', $this->unit, UserRole::Owner, ResidentRelation::Owner);
        $this->tenant = $this->resident('09120000804', 'مستأجر یک', $this->unit, UserRole::Tenant, ResidentRelation::Tenant);
        $this->neighbor = $this->resident('09120000805', 'همسایه', $this->neighborUnit, UserRole::Owner, ResidentRelation::Owner);
    }

    /* ── صورت‌جلسه ─────────────────────────────────────────────────────── */

    /**
     * صورت‌جلسات بازنشسته‌اند (ت-۱: «صورت‌جلسات» ← «قراردادها»، فقط تجاری): نه نوشتن، نه دیدن — با هیچ پلن و نوعی. ردیف‌های
     * پیشین پاک نمی‌شوند؛ کدش در فاز ۱۱ (قراردادها) برداشته می‌شود.
     */
    public function test_meeting_minutes_are_retired_and_keep_their_old_rows(): void
    {
        $this->as($this->primary)->postJson('/api/v1/meeting-minutes', $this->minuteBody())
            ->assertForbidden()->assertJsonPath('code', 'plan.feature_unavailable');
        $this->as($this->primary)->getJson('/api/v1/meeting-minutes/options')->assertForbidden();
        $this->as($this->primary)->getJson('/api/v1/meeting-minutes')->assertForbidden();
        $this->as($this->owner)->getJson('/api/v1/meeting-minutes')->assertForbidden();
    }

    /** ۱۶/۱: قراردادها کارِ مدیرِ اصلی است — مدیرِ فرعی با هر هفت مجوز هم نمی‌نویسد، ساکن هرگز */
    public function test_only_the_primary_writes_contracts_and_a_resident_never_writes(): void
    {
        $this->as($this->owner)->postJson('/api/v1/contracts', $this->contractBody())->assertForbidden();

        $this->grant(ManagerPermission::cases());
        $this->as($this->sub)->getJson('/api/v1/contracts/options')->assertForbidden();
        $this->as($this->primary)->getJson('/api/v1/contracts/options')->assertOk();
    }

    /* ── قرارداد ───────────────────────────────────────────────────────── */

    public function test_each_visibility_level_gives_exactly_what_it_promises(): void
    {
        $restricted = $this->contract(['visibility' => 'restricted', 'title' => 'محدود']);
        $summary = $this->contract(['visibility' => 'summary', 'title' => 'خلاصه', 'amount' => 900000, 'file' => $this->pdf()]);
        $full = $this->contract(['visibility' => 'full', 'title' => 'کامل', 'amount' => 700000, 'file' => $this->pdf()]);

        $titles = array_column($this->as($this->neighbor)->getJson('/api/v1/contracts')->assertOk()->json('data'), 'title');
        $this->assertEqualsCanonicalizing(['خلاصه', 'کامل'], $titles);
        $this->as($this->neighbor)->getJson("/api/v1/contracts/{$restricted}")->assertNotFound();
        $this->as($this->neighbor)->get("/api/v1/contracts/{$restricted}/versions/1/file")->assertNotFound();

        $brief = $this->as($this->neighbor)->getJson("/api/v1/contracts/{$summary}")->assertOk();
        $this->assertArrayNotHasKey('amount', $brief->json('contract'));
        $this->assertSame([], $brief->json('contract.versions'));
        $this->as($this->neighbor)->get("/api/v1/contracts/{$summary}/versions/1/file")->assertNotFound();

        $open = $this->as($this->neighbor)->getJson("/api/v1/contracts/{$full}")->assertOk();
        $this->assertEquals(700000, $open->json('contract.amount'));
        $this->assertArrayNotHasKey('adminNote', $open->json('contract'));
        $this->assertSame([], $open->json('contract.parties'));
        $this->as($this->neighbor)->get("/api/v1/contracts/{$full}/versions/1/file")->assertOk();
    }

    public function test_a_party_stays_on_the_contract_after_the_unit_changes_hands(): void
    {
        $id = $this->contract(['category' => 'unit', 'unit_id' => $this->unit->id, 'party_ids' => [$this->owner->id]]);
        $this->as($this->primary)->postJson('/api/v1/contracts', $this->contractBody(['category' => 'unit', 'unit_id' => $this->unit->id, 'party_ids' => [$this->neighbor->id]]))
            ->assertStatus(422)->assertJsonValidationErrors('party_ids');

        $this->as($this->owner)->getJson("/api/v1/contracts/{$id}")->assertOk()->assertJsonPath('contract.parties.0.relation', 'مالک');
        $this->as($this->tenant)->getJson("/api/v1/contracts/{$id}")->assertNotFound();

        // نام و رابطه عکسِ لحظه‌ی ثبت‌اند؛ تغییرِ نامِ حساب یا پایانِ سکونت طرفِ تاریخی را عوض نمی‌کند
        User::withoutGlobalScopes()->whereKey($this->owner->id)->update(['name' => 'نام تازه']);
        DB::table('unit_user')->where('user_id', $this->owner->id)->update(['is_current' => false, 'end_date' => now()->toDateString()]);
        $party = ContractParty::query()->where('contract_id', $id)->sole();
        $this->assertSame('مالک یک', $party->name);
        $this->assertSame($this->owner->id, $party->user_id);
    }

    public function test_a_private_owner_tenant_contract_is_closed_to_managers_everywhere(): void
    {
        $options = $this->as($this->owner)->getJson('/api/v1/contracts/private-options')->assertOk()->json('units.0.others');
        $this->assertSame([$this->tenant->id], array_column($options, 'value'));

        // فقط با طرفِ مقابلِ همان واحد
        $this->as($this->owner)->post('/api/v1/contracts/private', $this->privateBody(['other_party_id' => $this->neighbor->id]), ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonValidationErrors('other_party_id');
        $this->as($this->neighbor)->post('/api/v1/contracts/private', $this->privateBody(), ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonValidationErrors('unit_id');
        $this->as($this->primary)->post('/api/v1/contracts/private', $this->privateBody(), ['Accept' => 'application/json'])->assertForbidden();

        Notification::fake();
        $id = $this->as($this->owner)->post('/api/v1/contracts/private', $this->privateBody(), ['Accept' => 'application/json'])->assertCreated()->json('id');
        Notification::assertSentTo($this->tenant, OperationNotification::class);
        Notification::assertNotSentTo($this->primary, OperationNotification::class);

        // طرفین
        $this->as($this->tenant)->getJson("/api/v1/contracts/{$id}")->assertOk()->assertJsonPath('contract.visibilityLabel', 'فقط طرفین');
        $this->as($this->tenant)->get("/api/v1/contracts/{$id}/versions/1/file")->assertOk();
        $this->as($this->tenant)->post("/api/v1/contracts/{$id}/versions", ['file' => $this->pdf('v2.pdf'), 'change_note' => 'اصلاحِ مبلغ'], ['Accept' => 'application/json'])->assertCreated();
        $this->as($this->owner)->get("/api/v1/contracts/{$id}/versions/1/file")->assertOk();

        // نه مدیر، نه همسایه، نه از هیچ مسیری
        foreach ([$this->primary, $this->sub, $this->neighbor] as $outsider) {
            $this->assertSame([], $this->as($outsider)->getJson('/api/v1/contracts')->json('data'));
            $this->as($outsider)->getJson("/api/v1/contracts/{$id}")->assertNotFound();
            $this->as($outsider)->get("/api/v1/contracts/{$id}/versions/1/file")->assertNotFound();
            $this->as($outsider)->postJson("/api/v1/contracts/{$id}/status", ['status' => 'ended'])->assertNotFound();
        }
        $this->as($this->primary)->postJson("/api/v1/contracts/{$id}", $this->contractBody())->assertNotFound();

        // پشتیبانِ مدیر هم نه: ردیف، تاریخچه و عنوان
        $snapshot = (new ReflectionMethod(BackupBuilder::class, 'complexSnapshot'))->invoke(app(BackupBuilder::class), $this->complex);
        $this->assertSame([], $snapshot['contracts']);
        $this->assertSame([], array_values(array_filter($snapshot['operation_events'], fn (array $e) => $e['subject_type'] === 'contract')));
        $this->assertStringNotContainsString('اجاره‌نامه', (string) json_encode($snapshot, JSON_UNESCAPED_UNICODE));
    }

    public function test_a_new_contract_version_keeps_the_old_file_for_insiders_only(): void
    {
        $id = $this->contract(['visibility' => 'full', 'party_ids' => [$this->owner->id], 'file' => $this->pdf('v1.pdf')]);
        $this->as($this->owner)->post("/api/v1/contracts/{$id}/versions", ['file' => $this->pdf(), 'change_note' => 'حمله'], ['Accept' => 'application/json'])->assertNotFound();
        $this->as($this->primary)->post("/api/v1/contracts/{$id}/versions", ['file' => $this->pdf('v2.pdf')], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonValidationErrors('change_note');
        $this->as($this->primary)->post("/api/v1/contracts/{$id}/versions", ['file' => $this->pdf('v2.pdf'), 'change_note' => 'تمدید'], ['Accept' => 'application/json'])->assertCreated();

        $this->assertSame(['v1.pdf', 'v2.pdf'], array_column($this->as($this->primary)->getJson("/api/v1/contracts/{$id}")->json('contract.versions'), 'fileName'));
        $this->as($this->owner)->get("/api/v1/contracts/{$id}/versions/1/file")->assertOk();

        $this->assertSame(['v2.pdf'], array_column($this->as($this->neighbor)->getJson("/api/v1/contracts/{$id}")->json('contract.versions'), 'fileName'));
        $this->as($this->neighbor)->get("/api/v1/contracts/{$id}/versions/1/file")->assertNotFound();
        $this->as($this->neighbor)->get("/api/v1/contracts/{$id}/versions/2/file")->assertOk();
    }

    public function test_a_disguised_file_is_refused_and_a_contract_is_ended_not_deleted(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'doc');
        file_put_contents($path, "\x7fELF not a pdf");
        $fake = new UploadedFile($path, 'contract.pdf', 'application/pdf', null, true);
        $this->as($this->primary)->post('/api/v1/contracts', [...$this->contractBody(), 'file' => $fake], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonValidationErrors('file');
        @unlink($path);

        $id = $this->contract();
        $this->as($this->primary)->postJson("/api/v1/contracts/{$id}/status", ['status' => 'ended', 'note' => 'پایانِ دوره'])->assertOk();
        $history = $this->as($this->primary)->getJson("/api/v1/contracts/{$id}")->assertOk()->json('history');
        $this->assertContains('پایانِ دوره', array_column($history, 'note'));
        $this->assertNotNull(Contract::find($id));
    }

    public function test_the_ending_notice_comes_from_the_real_date_once_per_threshold(): void
    {
        $today = ServiceSchedule::today();
        $soon = $this->contract(['title' => 'نزدیک', 'alert_days' => 30, 'ends_on' => $today->addDays(20)->toDateString(), 'party_ids' => [$this->owner->id]]);
        $this->contract(['title' => 'دور', 'alert_days' => 30, 'ends_on' => $today->addDays(90)->toDateString()]);
        $this->contract(['title' => 'گذشته', 'starts_on' => $today->subYear()->toDateString(), 'ends_on' => $today->subDay()->toDateString()]);
        $ended = $this->contract(['title' => 'پایان‌یافته', 'alert_days' => 30, 'ends_on' => $today->addDays(5)->toDateString()]);
        $this->as($this->primary)->postJson("/api/v1/contracts/{$ended}/status", ['status' => 'ended'])->assertOk();

        Notification::fake();
        Artisan::call('contracts:notify-ending');
        Artisan::call('contracts:notify-ending');
        Notification::assertSentToTimes($this->primary, OperationNotification::class, 1);
        Notification::assertSentToTimes($this->owner, OperationNotification::class, 1);
        $this->assertSame(1, DB::table('contract_notices')->count());

        // آستانه‌ی بعدی یک اعلانِ تازه؛ تمدید تاریخِ تازه است و از نو می‌شمارد
        Contract::query()->whereKey($soon)->update(['ends_on' => $today->addDays(6)->toDateString()]);
        Artisan::call('contracts:notify-ending');
        $this->assertSame(2, DB::table('contract_notices')->count());
    }

    public function test_a_private_ending_notice_goes_only_to_the_parties(): void
    {
        $id = $this->as($this->owner)->post('/api/v1/contracts/private', $this->privateBody(['ends_on' => ServiceSchedule::today()->addDays(3)->toDateString()]), ['Accept' => 'application/json'])->assertCreated()->json('id');
        $this->assertNotNull($id);

        Notification::fake();
        Artisan::call('contracts:notify-ending');
        Notification::assertSentTo([$this->owner, $this->tenant], OperationNotification::class);
        Notification::assertNotSentTo($this->primary, OperationNotification::class);
    }

    /* ── پلن و مرزِ مجتمع ──────────────────────────────────────────────── */

    /** ۱۶/۱ (فایلِ اجرایی): «اگر پلنی منقضی شود، امکانات آن غیرقابلِ استفاده شوند، اما اطلاعات و تاریخچه حذف نشوند» */
    public function test_a_lapsed_plan_closes_the_feature_keeps_the_data_and_sends_no_notice(): void
    {
        $contract = $this->contract(['visibility' => 'full', 'file' => $this->pdf(), 'alert_days' => 30, 'ends_on' => ServiceSchedule::today()->addDays(5)->toDateString()]);

        DB::table('subscriptions')->where('complex_id', $this->complex->id)->update(['ends_at' => now()->subDay(), 'status' => 'expired']);

        // امکان بسته است — خواندن و نوشتن، برای مدیر و ساکن
        $this->as($this->neighbor)->get("/api/v1/contracts/{$contract}/versions/1/file", ['Accept' => 'application/json'])
            ->assertStatus(423)->assertJsonPath('code', 'subscription.expired');
        $this->as($this->primary)->postJson('/api/v1/contracts', $this->contractBody())->assertStatus(423);
        $this->as($this->owner)->post('/api/v1/contracts/private', $this->privateBody(), ['Accept' => 'application/json'])->assertStatus(423);

        // داده و تاریخچه می‌ماند (اولیه ۷.۹)
        $this->assertDatabaseHas('contracts', ['id' => $contract]);
        $this->assertSame(1, DB::table('contract_versions')->where('contract_id', $contract)->count());

        Notification::fake();
        Artisan::call('contracts:notify-ending');
        Notification::assertNothingSent();
        $this->assertSame(0, DB::table('contract_notices')->count());
    }

    public function test_another_complex_sees_nothing_and_a_foreign_unit_or_member_is_refused(): void
    {
        $contract = $this->contract(['visibility' => 'full', 'file' => $this->pdf()]);

        $otherComplex = Complex::factory()->commercial()->create();
        TestPlans::subscribe($otherComplex, PlanTier::Advanced);
        $otherManager = User::factory()->create(['complex_id' => $otherComplex->id, 'role' => UserRole::ComplexAdmin, 'is_active' => true, 'phone' => '09120000809', 'name' => 'مدیر دیگر']);
        $foreignUnit = Unit::factory()->create(['complex_id' => $otherComplex->id, 'unit_number' => '9']);

        $this->as($otherManager)->getJson("/api/v1/contracts/{$contract}")->assertNotFound();
        $this->as($otherManager)->get("/api/v1/contracts/{$contract}/versions/1/file")->assertNotFound();

        $this->as($this->primary)->postJson('/api/v1/contracts', $this->contractBody(['unit_id' => $foreignUnit->id]))->assertStatus(422)->assertJsonValidationErrors('unit_id');
        $this->as($this->primary)->postJson('/api/v1/contracts', $this->contractBody(['party_ids' => [$otherManager->id]]))->assertStatus(422)->assertJsonValidationErrors('party_ids');
    }

    /* ── ابزار ─────────────────────────────────────────────────────────── */

    private function resident(string $phone, string $name, Unit $unit, UserRole $role, ResidentRelation $relation): User
    {
        $user = User::factory()->create(['complex_id' => $this->complex->id, 'role' => $role, 'is_active' => true, 'phone' => $phone, 'name' => $name]);
        app(TenureService::class)->open($unit, $user, $relation, 100, now()->subYear());

        return $user;
    }

    /** @param  list<ManagerPermission>  $permissions */
    private function grant(array $permissions): void
    {
        ComplexMembership::query()->where('user_id', $this->sub->id)->where('complex_id', $this->complex->id)
            ->update(['permissions' => json_encode(array_map(fn (ManagerPermission $p) => $p->value, $permissions))]);
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function minuteBody(array $extra = []): array
    {
        return [...['title' => 'جلسه‌ی هیئت مدیره', 'held_on' => '2031-01-01', 'body' => 'متنِ صورت‌جلسه', 'visibility' => 'managers'], ...$extra];
    }

    /** @param  array<string, mixed>  $extra */
    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function contractBody(array $extra = []): array
    {
        return [...['title' => 'بیمه‌ی ساختمان', 'category' => 'insurance', 'starts_on' => '2025-01-01', 'visibility' => 'restricted', 'admin_note' => 'یادداشت محرمانه'], ...$extra];
    }

    /** @param  array<string, mixed>  $extra */
    private function contract(array $extra = []): int
    {
        return (int) $this->as($this->primary)->post('/api/v1/contracts', $this->contractBody($extra), ['Accept' => 'application/json'])->assertCreated()->json('id');
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function privateBody(array $extra = []): array
    {
        return [...['title' => 'اجاره‌نامه', 'unit_id' => $this->unit->id, 'other_party_id' => $this->tenant->id, 'starts_on' => '2025-01-01', 'file' => $this->pdf('lease.pdf')], ...$extra];
    }

    private function pdf(string $name = 'doc.pdf'): UploadedFile
    {
        return UploadedFile::fake()->create($name, 20, 'application/pdf');
    }

    private function confirm(User $user, int $id, int $version): TestResponse
    {
        $code = (string) $this->as($user)->postJson("/api/v1/meeting-minutes/{$id}/confirmation-code")->assertOk()->json('dev_code');

        return $this->as($user)->postJson("/api/v1/meeting-minutes/{$id}/confirm", ['version' => $version, 'code' => $code]);
    }

    private function poll(bool $closed, ?Complex $complex = null): MessagePoll
    {
        $complex ??= $this->complex;
        $message = Message::withoutGlobalScopes()->create(['complex_id' => $complex->id, 'user_id' => $this->primary->id, 'body' => 'موافقید؟', 'audience' => 'all']);
        $poll = MessagePoll::query()->create(['message_id' => $message->id, 'question' => 'موافقید؟', 'closes_at' => $closed ? now()->subMinute() : now()->addDay(), 'voter_scope' => 'residents', 'weight_mode' => 'per_person', 'allow_change' => false, 'max_selections' => 1]);
        $option = PollOption::query()->create(['message_poll_id' => $poll->id, 'label' => 'بله', 'sort_order' => 0]);
        DB::table('poll_votes')->insert(['message_poll_id' => $poll->id, 'poll_option_id' => $option->id, 'user_id' => $this->owner->id, 'unit_id' => $this->unit->id, 'weight' => 1, 'created_at' => now(), 'updated_at' => now()]);

        return $poll;
    }

    private function as(User $user): static
    {
        $this->flushSession();

        return $this->actingAs(User::withoutGlobalScopes()->findOrFail($user->id));
    }
}
