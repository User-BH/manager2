<?php

namespace Tests\Feature;

use App\Enums\ManagerPermission;
use App\Enums\PlanTier;
use App\Enums\ResidentRelation;
use App\Enums\UserRole;
use App\Models\Complex;
use App\Models\ComplexFile;
use App\Models\ComplexMembership;
use App\Models\ContractTerm;
use App\Models\DocumentFolder;
use App\Models\UnitRent;
use App\Models\User;
use App\Notifications\OperationNotification;
use App\Services\Account\MembershipLedger;
use App\Services\Backup\BackupBuilder;
use App\Services\Documents\ContractShelves;
use App\Services\Operations\ServiceSchedule;
use App\Services\Units\TenureService;
use App\Support\PrivateFiles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use ReflectionMethod;
use Tests\Concerns\BuildsCommunity;
use Tests\Concerns\TestPlans;
use Tests\TestCase;

/** قراردادها (۱۶/۱۱): جدولِ افراد، مبالغی که اجاره‌بها را پر می‌کنند، و پوشه‌های چندسطحی با مرزِ سختِ سه قفسه. */
class ContractsTest extends TestCase
{
    use BuildsCommunity, RefreshDatabase;

    private const PDF = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF\n";

    private User $tenant;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(PrivateFiles::name());
        $this->buildCommunity(PlanTier::Advanced, 'commercial');
        $this->tenant = User::factory()->create(['complex_id' => $this->complex->id, 'role' => UserRole::Tenant, 'is_active' => true, 'phone' => '09123334455', 'name' => 'مستأجر یک']);
        app(TenureService::class)->open($this->ownerUnit, $this->tenant, ResidentRelation::Tenant, 100, now()->subYear());
    }

    /* ── افراد و مبالغ ─────────────────────────────────────────────────── */

    public function test_the_people_table_finds_a_person_by_name_mobile_or_unit(): void
    {
        $names = fn (string $q): array => array_column($this->as($this->primary)->getJson('/api/v1/contracts/people?q='.urlencode($q))->assertOk()->json('data'), 'name');

        // به ترتیبِ واحد؛ مدیرِ اصلی طرفِ قرارداد نیست
        $this->assertSame(['ساکن یک', 'مستأجر یک', 'همسایه'], $names(''));
        $this->assertSame(['مستأجر یک'], $names('مستأجر'));
        $this->assertSame(['مستأجر یک'], $names('۰۹۱۲۳۳۳'));
        $this->assertSame(['ساکن یک', 'مستأجر یک'], $names('۲۱'));
        $this->assertSame(['همسایه'], $names('واحد ۲۲'));
        $this->assertSame([], $names('ناشناس'));

        $row = $this->as($this->primary)->getJson('/api/v1/contracts/people?q='.urlencode('مستأجر'))->json('data.0');
        $this->assertSame(['واحد ۲۱', 'مستاجر', '09123334455', false], [$row['unit'], $row['relation'], $row['phone'], $row['ended']]);
    }

    public function test_the_contract_rent_fills_the_rent_table_only_when_it_changes(): void
    {
        $this->terms($this->tenant, ['rent_rial' => 500_000_000, 'increase_rial' => 50_000_000, 'starts_on' => '2026-03-21', 'ends_on' => '2027-03-20',
            'extras' => [['label' => 'ودیعه', 'amount' => 2_000_000_000]]])->assertOk()->assertJsonPath('message', 'مبالغِ قرارداد ثبت شد و جدولِ اجاره‌بهای واحد ۲۱ هم به‌روز شد.');

        $rent = UnitRent::query()->where('unit_id', $this->ownerUnit->id)->sole();
        $this->assertSame([500_000_000, '2026-03-21', '2027-03-20'], [$rent->amount_rial, $rent->starts_on?->toDateString(), $rent->ends_on?->toDateString()]);

        // مدیر جدول را دستی اصلاح کرده؛ ویرایشِ یک مبلغِ دیگرِ قرارداد آن را برنمی‌گرداند
        $this->as($this->primary)->putJson('/api/v1/rents/units/'.$this->ownerUnit->id, ['amount_rial' => 450_000_000])->assertOk();
        $this->terms($this->tenant, ['rent_rial' => 500_000_000, 'increase_rial' => 60_000_000, 'starts_on' => '2026-03-21', 'ends_on' => '2027-03-20'])->assertOk();
        $this->assertSame(450_000_000, $rent->fresh()->amount_rial);

        // و پنجره‌ی تعیینِ اجاره‌بها مبلغِ قرارداد را برای برداشتن دارد
        $row = collect($this->as($this->primary)->getJson('/api/v1/rents')->assertOk()->json('items'))->firstWhere('unitId', $this->ownerUnit->id);
        $this->assertSame([500_000_000, 'مستأجر یک'], [$row['contract']['amountRial'], $row['contract']['person']]);

        $units = $this->as($this->primary)->getJson('/api/v1/contracts/people/'.$this->tenant->id)->assertOk()->json('units');
        $this->assertCount(1, $units);
        $this->assertSame(60_000_000, $units[0]['terms']['increaseRial']);
        $this->assertCount(2, $units[0]['terms']['history']);
        $this->assertStringContainsString('افزایش سالانه', $units[0]['terms']['history'][0]['text']);
    }

    /** واحدی که مستأجر دارد اجاره‌اش از قراردادِ مستأجر است، نه مالک */
    public function test_an_owner_contract_does_not_set_the_rent_of_a_rented_unit(): void
    {
        $this->terms($this->owner, ['rent_rial' => 100_000_000])->assertOk()->assertJsonPath('message', 'مبالغِ قرارداد ثبت شد.');
        $this->assertSame(0, UnitRent::query()->count());

        $this->terms($this->neighbor, ['rent_rial' => 100_000_000], $this->neighborUnit->id)->assertOk();
        $this->assertSame(100_000_000, UnitRent::query()->where('unit_id', $this->neighborUnit->id)->sole()->amount_rial);
    }

    public function test_terms_are_validated_on_the_server(): void
    {
        $this->terms($this->tenant, ['rent_rial' => 5])->assertStatus(422)->assertJsonValidationErrors('rent_rial');
        $this->terms($this->tenant, ['starts_on' => '2026-05-01', 'ends_on' => '2026-04-01'])->assertStatus(422)->assertJsonValidationErrors('ends_on');
        $this->terms($this->tenant, ['extras' => [['label' => '', 'amount' => 10]]])->assertStatus(422)->assertJsonValidationErrors('extras.0.label');
        // واحدِ کسِ دیگر
        $this->terms($this->tenant, ['rent_rial' => 100_000], $this->neighborUnit->id)->assertStatus(422)->assertJsonValidationErrors('unit_id');
        $this->assertSame(0, ContractTerm::query()->count());
    }

    public function test_a_person_who_left_keeps_their_contracts_in_the_table(): void
    {
        $this->terms($this->tenant, ['rent_rial' => 100_000_000])->assertOk();
        $this->upload($this->primary, 'person-'.$this->tenant->id)->assertCreated();
        app(MembershipLedger::class)->end($this->tenant, 'پایانِ اجاره', $this->primary, $this->complex->id);
        app(MembershipLedger::class)->end($this->neighbor, 'رفت', $this->primary, $this->complex->id);

        $rows = $this->as($this->primary)->getJson('/api/v1/contracts/people')->assertOk()->json('data');
        // همسایه‌ی بی قرارداد دیگر نیست؛ مستأجرِ دارای قرارداد می‌ماند و نشان دارد
        $this->assertSame([['ساکن یک', false], ['مستأجر یک', true]], array_map(fn (array $r) => [$r['name'], $r['ended']], $rows));
        $this->assertCount(1, $this->as($this->primary)->getJson('/api/v1/contracts/shelves/person-'.$this->tenant->id)->assertOk()->json('files'));
    }

    /* ── پوشه و فایل ───────────────────────────────────────────────────── */

    public function test_folders_nest_like_a_computer_and_removing_one_takes_its_contents(): void
    {
        $year = $this->folder($this->primary, 'general', '۱۴۰۵')->assertCreated()->json('id');
        $this->folder($this->primary, 'general', '۱۴۰۵')->assertStatus(422)->assertJsonValidationErrors('name');
        $lift = $this->folder($this->primary, 'general', 'آسانسور', $year)->assertCreated()->json('id');
        // همان نام در پوشه‌ی دیگر آزاد است
        $this->folder($this->primary, 'general', '۱۴۰۵', $lift)->assertCreated();
        $this->upload($this->primary, 'general', $lift, 'قرارداد سرویس')->assertCreated();
        $root = $this->upload($this->primary, 'general')->assertCreated()->json('id');

        $top = $this->shelf($this->primary, 'general');
        $this->assertSame([['۱۴۰۵', 1]], array_map(fn (array $f) => [$f['name'], $f['items']], $top['folders']));
        $this->assertSame([$root], array_column($top['files'], 'id'));
        $inside = $this->shelf($this->primary, 'general', $lift);
        $this->assertSame(['۱۴۰۵', 'آسانسور'], array_column($inside['path'], 'name'));
        $this->assertSame(['قرارداد سرویس'], array_column($inside['files'], 'description'));

        $this->as($this->primary)->putJson("/api/v1/contracts/shelves/general/folders/{$lift}", ['name' => 'آسانسورها'])->assertOk();
        $this->as($this->primary)->putJson("/api/v1/contracts/shelves/general/files/{$root}", ['description' => 'بیمه'])->assertOk();
        $this->as($this->primary)->deleteJson("/api/v1/contracts/shelves/general/folders/{$year}")->assertOk()->assertJsonPath('message', 'پوشه و ۱ فایلِ درونش حذف شد.');

        $this->as($this->primary)->getJson("/api/v1/contracts/shelves/general?folder={$lift}")->assertNotFound();
        $this->assertSame([[], ['بیمه']], [$this->shelf($this->primary, 'general')['folders'], array_column($this->shelf($this->primary, 'general')['files'], 'description')]);
        // ردیف‌ها می‌مانند
        $this->assertSame(3, DocumentFolder::query()->whereNotNull('removed_at')->count());
        $this->assertSame(2, ComplexFile::query()->count());
    }

    public function test_depth_and_file_type_are_limited(): void
    {
        $parent = null;
        for ($i = 0; $i < ContractShelves::MAX_DEPTH; $i++) {
            $parent = $this->folder($this->owner, 'mine', "پوشه {$i}", $parent)->assertCreated()->json('id');
            Cache::flush();
        }
        $this->folder($this->owner, 'mine', 'یکی بیشتر', $parent)->assertStatus(422);

        $fake = UploadedFile::fake()->createWithContent('contract.pdf', '<?php echo 1;');
        $this->as($this->owner)->post('/api/v1/contracts/shelves/mine/files', ['file' => $fake], ['Accept' => 'application/json'])->assertStatus(422)->assertJsonValidationErrors('file');
        $this->as($this->owner)->post('/api/v1/contracts/shelves/mine/files', ['file' => UploadedFile::fake()->createWithContent('a.exe', 'MZ')], ['Accept' => 'application/json'])->assertStatus(422);
    }

    /** 🔴 سه قفسه از هم جدا: شناسه‌ی درستِ قفسه‌ی دیگر هم «نیست» */
    public function test_each_shelf_is_closed_to_everyone_else(): void
    {
        $private = $this->folder($this->owner, 'mine', 'خصوصی')->assertCreated()->json('id');
        $mine = $this->upload($this->owner, 'mine', $private)->assertCreated()->json('id');
        $general = $this->upload($this->primary, 'general')->assertCreated()->json('id');
        $person = $this->upload($this->primary, 'person-'.$this->owner->id)->assertCreated()->json('id');

        $this->as($this->owner)->get("/api/v1/contracts/shelves/mine/files/{$mine}")->assertOk();
        $this->as($this->primary)->get("/api/v1/contracts/shelves/general/files/{$general}")->assertOk();

        // مدیر به فایل و پوشه‌ی خصوصیِ واحد نمی‌رسد، از هیچ قفسه‌ای
        foreach (['mine', 'general', 'person-'.$this->owner->id] as $shelf) {
            $this->as($this->primary)->get("/api/v1/contracts/shelves/{$shelf}/files/{$mine}", ['Accept' => 'application/json'])->assertNotFound();
            $this->as($this->primary)->getJson("/api/v1/contracts/shelves/{$shelf}?folder={$private}")->assertNotFound();
        }
        // همسایه و خودِ واحد به قفسه‌ی مدیر نه، حتی قراردادِ خودش: سند فقط پوشه‌های خودش را به او می‌دهد
        foreach (['general' => $general, 'person-'.$this->owner->id => $person] as $shelf => $id) {
            foreach ([$this->owner, $this->neighbor] as $member) {
                $this->as($member)->getJson("/api/v1/contracts/shelves/{$shelf}")->assertForbidden();
                $this->as($member)->get("/api/v1/contracts/shelves/{$shelf}/files/{$id}", ['Accept' => 'application/json'])->assertForbidden();
                $this->as($member)->get("/api/v1/contracts/shelves/mine/files/{$id}", ['Accept' => 'application/json'])->assertNotFound();
            }
        }
        $this->as($this->neighbor)->get("/api/v1/contracts/shelves/mine/files/{$mine}", ['Accept' => 'application/json'])->assertNotFound();
        $this->as($this->neighbor)->deleteJson("/api/v1/contracts/shelves/mine/folders/{$private}")->assertNotFound();
        $this->as($this->neighbor)->post('/api/v1/contracts/shelves/mine/files', ['file' => $this->pdf(), 'folder_id' => $private], ['Accept' => 'application/json'])->assertNotFound();
        // مدیرِ فرعی با همه‌ی مجوزها هم نه
        $this->permit($this->neighbor, ...ManagerPermission::cases());
        $this->as($this->neighbor)->getJson('/api/v1/contracts/shelves/general')->assertForbidden();
        $this->as($this->neighbor)->getJson('/api/v1/contracts/people')->assertForbidden();
        // حسابِ بیرون از مجتمع قفسه ندارد
        $this->as($this->primary)->getJson('/api/v1/contracts/shelves/person-999999')->assertNotFound();
        auth()->logout();
        $this->flushSession();
        $this->getJson("/api/v1/contracts/shelves/mine/files/{$mine}")->assertUnauthorized();
    }

    public function test_another_complex_and_a_residential_or_smaller_plan_get_nothing(): void
    {
        $file = $this->upload($this->primary, 'person-'.$this->tenant->id)->assertCreated()->json('id');
        $other = Complex::factory()->commercial()->create();
        TestPlans::subscribe($other, PlanTier::Advanced);
        $stranger = User::factory()->create(['complex_id' => $other->id, 'role' => UserRole::ComplexAdmin, 'is_active' => true, 'phone' => '09120000899']);
        $this->as($stranger)->getJson('/api/v1/contracts/people/'.$this->tenant->id)->assertNotFound();
        $this->as($stranger)->get('/api/v1/contracts/shelves/person-'.$this->tenant->id.'/files/'.$file, ['Accept' => 'application/json'])->assertNotFound();

        DB::table('subscriptions')->where('complex_id', $this->complex->id)->delete();
        TestPlans::subscribe($this->complex, PlanTier::Professional);
        $this->as($this->primary)->getJson('/api/v1/contracts/people')->assertStatus(402);
        Complex::query()->whereKey($this->complex->id)->update(['type' => 'residential']);
        TestPlans::subscribe($this->complex->fresh(), PlanTier::Advanced);
        $this->as($this->owner)->getJson('/api/v1/contracts/shelves/mine')->assertForbidden();
    }

    /** قفسه‌ی خصوصی در پشتیبانِ مدیر و لاگِ ممیزی نیست، ولی در خروجیِ خودِ واحد هست */
    public function test_private_folders_stay_out_of_the_managers_backup(): void
    {
        $folder = $this->folder($this->owner, 'mine', 'محرمانه‌ی واحد')->assertCreated()->json('id');
        $this->upload($this->owner, 'mine', $folder, 'راز')->assertCreated();
        $this->folder($this->primary, 'general', 'بیمه')->assertCreated();
        $this->as($this->owner)->deleteJson("/api/v1/contracts/shelves/mine/folders/{$folder}")->assertOk();

        $snapshot = (new ReflectionMethod(BackupBuilder::class, 'complexSnapshot'))->invoke(app(BackupBuilder::class), $this->complex);
        $this->assertSame(['بیمه'], array_column($snapshot['document_folders'], 'name'));
        $this->assertStringNotContainsString('راز', (string) json_encode($snapshot, JSON_UNESCAPED_UNICODE));
        $this->assertSame(0, DB::table('audit_logs')->where('action', 'like', 'contract.%')->count());
    }

    public function test_the_manager_is_told_once_per_threshold_before_a_contract_ends(): void
    {
        $today = ServiceSchedule::today();
        $this->terms($this->tenant, ['starts_on' => $today->subYear()->toDateString(), 'ends_on' => $today->addDays(20)->toDateString()])->assertOk();
        Notification::fake();
        $this->artisan('operations:alerts');
        $this->artisan('operations:alerts');
        Notification::assertSentToTimes($this->primary, OperationNotification::class, 1);
        Notification::assertNotSentTo($this->tenant, OperationNotification::class);

        $this->travel(14)->days();
        $this->artisan('operations:alerts');
        Notification::assertSentToTimes($this->primary, OperationNotification::class, 2);
    }

    /** صورت‌جلسات و قراردادهای نسخه‌دارِ ۱۴/۷ رفته‌اند؛ مسیرشان نیست و جدول‌هایشان می‌ماند (ت-۱) */
    public function test_the_retired_document_routes_are_gone_and_their_tables_stay(): void
    {
        foreach (['meeting-minutes', 'contracts', 'contracts/options'] as $path) {
            $this->as($this->primary)->getJson('/api/v1/'.$path)->assertNotFound();
        }
        $this->assertTrue(DB::getSchemaBuilder()->hasTable('meeting_minutes') && DB::getSchemaBuilder()->hasTable('contracts'));
        $this->assertSame(1, ComplexMembership::query()->where('user_id', $this->tenant->id)->count());
    }

    /* ── ابزار ─────────────────────────────────────────────────────────── */

    /** @param  array<string, mixed>  $data */
    private function terms(User $person, array $data, ?int $unit = null): TestResponse
    {
        return $this->as($this->primary)->putJson("/api/v1/contracts/people/{$person->id}/terms", ['unit_id' => $unit ?? $this->ownerUnit->id, ...$data]);
    }

    private function folder(User $by, string $shelf, string $name, ?int $parent = null): TestResponse
    {
        return $this->as($by)->postJson("/api/v1/contracts/shelves/{$shelf}/folders", ['name' => $name, 'parent_id' => $parent]);
    }

    private function upload(User $by, string $shelf, ?int $folder = null, ?string $description = null): TestResponse
    {
        return $this->as($by)->post("/api/v1/contracts/shelves/{$shelf}/files", ['file' => $this->pdf(), 'folder_id' => $folder, 'description' => $description], ['Accept' => 'application/json']);
    }

    /** @return array{path: list<array<string, mixed>>, folders: list<array<string, mixed>>, files: list<array<string, mixed>>} */
    private function shelf(User $by, string $shelf, ?int $folder = null): array
    {
        return $this->as($by)->getJson("/api/v1/contracts/shelves/{$shelf}?folder={$folder}")->assertOk()->json();
    }

    private function pdf(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('contract.pdf', self::PDF);
    }
}
