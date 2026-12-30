<?php

namespace Tests\Feature;

use App\Enums\CaseKind;
use App\Enums\ManagerPermission;
use App\Enums\PlanTier;
use App\Models\Complex;
use App\Models\Incident;
use App\Models\IncidentMessage;
use App\Models\User;
use App\Notifications\OperationNotification;
use App\Services\Units\UnitExportContents;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsCommunity;
use Tests\Concerns\TestPlans;
use Tests\TestCase;

/**
 * خسارات و شکایات (۱۶/۱۰؛ فایلِ اجرایی، بندِ ۲۶): گفت‌وگوی عضو و مدیر، پاسخِ آماده، و آنچه مدیر برای همه، چند واحد یا چند نفر
 * می‌فرستد. رسیدگی و پیوست در `ComplexOperationsTest` است.
 */
class CommunityCasesTest extends TestCase
{
    use BuildsCommunity, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->buildCommunity(PlanTier::Professional);
    }

    /** @return array<string, array{string, string}> */
    public static function boxes(): array
    {
        return ['خسارات' => ['incidents', 'water'], 'شکایات' => ['complaints', 'noise']];
    }

    #[DataProvider('boxes')]
    public function test_a_member_and_the_managers_talk_and_nobody_else_reads_it(string $box, string $category): void
    {
        Notification::fake();
        $id = $this->fileCase($box, $category);
        $this->as($this->owner)->postJson("/api/v1/{$box}/{$id}/messages", ['body' => 'هنوز ادامه دارد', 'tags' => ['جعلی']])->assertCreated();
        Notification::assertSentTo($this->primary, OperationNotification::class);

        $this->as($this->primary)->postJson("/api/v1/{$box}/{$id}/messages", ['tags' => ['دریافت شد', 'در حال بررسی است']])->assertCreated();
        Notification::assertSentTo($this->owner, OperationNotification::class);
        $this->as($this->primary)->postJson("/api/v1/{$box}/{$id}/messages", [])->assertStatus(422);

        $seen = $this->as($this->owner)->getJson("/api/v1/{$box}/{$id}")->assertOk()->json('messages');
        $this->assertSame(['هنوز ادامه دارد', null], array_column($seen, 'body'));
        $this->assertSame([[], ['دریافت شد', 'در حال بررسی است']], array_column($seen, 'tags'), 'پاسخ آماده فقط مال مدیر است');
        $this->assertSame('مدیریت', $seen[1]['author'], 'عضو نام پاسخ‌دهنده را نمی‌گیرد');

        $manager = $this->as($this->primary)->getJson("/api/v1/{$box}")->assertOk();
        // «جزئیات ۶»، بندِ ۷: از طرفِ چه کسی — مدیر نام و واحد، خودِ ثبت‌کننده «شما»
        $this->assertSame(['ساکن یک از واحد '.$this->ownerUnit->unit_number, 'واحد 21'], [$manager->json('data.0.sender'), $manager->json('data.0.unitLabel')]);
        $this->assertSame('شما', $this->as($this->owner)->getJson("/api/v1/{$box}/{$id}")->json('incident.sender'));

        // همسایه نه می‌بیند نه می‌نویسد؛ و اگر مدیر مورد را برای همه منتشر کند، گفت‌وگو همچنان خصوصی است
        $this->as($this->neighbor)->postJson("/api/v1/{$box}/{$id}/messages", ['body' => 'نفوذ'])->assertNotFound();
        $this->as($this->primary)->patchJson("/api/v1/{$box}/{$id}", ['visibility' => 'all'])->assertOk();
        $public = $this->as($this->neighbor)->getJson("/api/v1/{$box}/{$id}")->assertOk();
        $this->assertSame([], $public->json('messages'));
        $this->assertSame('یکی از اعضای مجتمع', $public->json('incident.sender'));
        $this->assertStringNotContainsString('ساکن یک', (string) json_encode($public->json(), JSON_UNESCAPED_UNICODE));
        $this->as($this->neighbor)->postJson("/api/v1/{$box}/{$id}/messages", ['body' => 'نفوذ'])->assertForbidden()->assertJsonPath('code', 'case.not_participant');
        $this->assertSame(2, IncidentMessage::count());
    }

    #[DataProvider('boxes')]
    public function test_the_manager_sends_to_everyone_some_units_or_some_people(string $box, string $category): void
    {
        $send = fn (array $to) => $this->as($this->primary)->postJson("/api/v1/{$box}/send", [...$this->body($category), ...$to]);
        [$foreign, $foreignUnit] = $this->member('09120000899', 'بیگانه', '1', Complex::factory()->create());

        $send(['visibility' => 'managers'])->assertStatus(422);
        $send(['visibility' => 'units'])->assertStatus(422)->assertJsonValidationErrors('unit_ids');
        $send(['visibility' => 'units', 'unit_ids' => [$this->ownerUnit->id, $foreignUnit->id]])->assertStatus(422);
        $send(['visibility' => 'people', 'user_ids' => [$foreign->id]])->assertStatus(422);
        $this->assertSame(0, Incident::count(), 'گیرنده‌ی نادرست نیمه‌کاره ثبت نمی‌کند');

        Notification::fake();
        $unit = $send(['visibility' => 'units', 'unit_ids' => [$this->ownerUnit->id]])->assertCreated()->json('id');
        Notification::assertSentTo($this->owner, OperationNotification::class);
        Notification::assertNotSentTo($this->neighbor, OperationNotification::class);
        $person = $send(['visibility' => 'people', 'user_ids' => [$this->neighbor->id]])->assertCreated()->json('id');
        $all = $send(['visibility' => 'all'])->assertCreated()->json('id');

        $ids = fn (User $u, string $query = '') => array_column($this->as($u)->getJson("/api/v1/{$box}{$query}")->assertOk()->json('data'), 'id');
        $this->assertSame([$all, $unit], $ids($this->owner));
        $this->assertSame([$all, $person], $ids($this->neighbor));
        $this->assertSame([$all, $person, $unit], $ids($this->primary, '?box=sent'));
        $this->assertSame([], $ids($this->primary, '?box=received'));
        $this->assertSame('مدیریت مجتمع', $this->as($this->owner)->getJson("/api/v1/{$box}")->json('data.0.sender'));
        $this->assertSame('مدیریت مجتمع ('.$this->primary->name.')', $this->as($this->primary)->getJson("/api/v1/{$box}")->json('data.0.sender'));

        // گیرنده پاسخ می‌دهد؛ مدیر به همان کس جواب می‌دهد و گیرنده‌ی دیگر هیچ‌کدام را نمی‌بیند
        $this->as($this->owner)->postJson("/api/v1/{$box}/{$all}/messages", ['body' => 'پاسخ من'])->assertCreated();
        $this->as($this->primary)->postJson("/api/v1/{$box}/{$all}/messages", ['body' => 'به چه کسی؟'])->assertStatus(422)->assertJsonValidationErrors('member_id');
        $this->as($this->primary)->postJson("/api/v1/{$box}/{$all}/messages", ['body' => 'ممنون', 'member_id' => $this->neighbor->id])->assertStatus(422);
        $this->as($this->primary)->postJson("/api/v1/{$box}/{$all}/messages", ['body' => 'ممنون', 'member_id' => $this->owner->id])->assertCreated();
        $this->assertCount(2, $this->as($this->owner)->getJson("/api/v1/{$box}/{$all}")->json('messages'));
        $this->assertSame([], $this->as($this->neighbor)->getJson("/api/v1/{$box}/{$all}")->json('messages'));

        // گیرندگانِ فرستاده‌شده تاریخ‌اند
        $this->as($this->primary)->patchJson("/api/v1/{$box}/{$all}", ['visibility' => 'managers'])->assertStatus(422);
    }

    public function test_each_permission_opens_only_its_own_box(): void
    {
        $incident = $this->fileCase('incidents', 'water');
        $complaint = $this->fileCase('complaints', 'noise');
        $this->permit($this->neighbor, ManagerPermission::Incidents);

        $this->as($this->neighbor)->getJson("/api/v1/incidents/{$incident}")->assertOk();
        $this->as($this->neighbor)->postJson('/api/v1/incidents/send', [...$this->body('water'), 'visibility' => 'all'])->assertCreated();
        // شکایت با شناسه از هیچ‌کدام از دو مسیر باز نمی‌شود
        $this->as($this->neighbor)->getJson("/api/v1/incidents/{$complaint}")->assertNotFound();
        $this->as($this->neighbor)->patchJson("/api/v1/incidents/{$complaint}", ['status' => 'resolved'])->assertNotFound();
        $this->as($this->neighbor)->getJson("/api/v1/complaints/{$complaint}")->assertNotFound();
        $this->as($this->neighbor)->postJson('/api/v1/complaints/send', [...$this->body('noise'), 'visibility' => 'all'])->assertForbidden();
        // عضوِ بی مجوز فهرستِ افرادِ مجتمع را نمی‌گیرد
        $this->as($this->owner)->getJson('/api/v1/audience')->assertForbidden();
        $this->as($this->neighbor)->getJson('/api/v1/audience')->assertOk()->assertJsonCount(2, 'people');

        // دسته‌ی هر نوع مالِ خودش است
        $this->as($this->owner)->postJson('/api/v1/complaints', $this->body('water'))->assertStatus(422)->assertJsonValidationErrors('category');
    }

    public function test_the_basic_plan_has_neither_box(): void
    {
        DB::table('subscriptions')->where('complex_id', $this->complex->id)->update(['plan_id' => TestPlans::plan(PlanTier::Basic)->id]);

        foreach (self::boxes() as [$box, $category]) {
            $this->as($this->primary)->getJson("/api/v1/{$box}")->assertStatus(402);
            $this->as($this->owner)->postJson("/api/v1/{$box}", $this->body($category))->assertStatus(402);
        }
        $this->assertSame(0, Incident::count());
    }

    /** «جزئیات ۵»، بندِ ۱۰: چند واحدِ مرتبط، چند مسئول از میانِ همه، مبلغِ هزینه، و تا پنج فایل */
    #[DataProvider('boxes')]
    public function test_related_units_assignees_cost_and_five_files(string $box, string $category): void
    {
        [$foreign, $foreignUnit] = $this->member('09120000899', 'بیگانه', '1', Complex::factory()->create());
        $units = [$this->ownerUnit->id, $this->neighborUnit->id];

        // واحد همه‌ی واحدها را برای انتخاب می‌بیند، ولی نامِ اعضا را نه
        $options = $this->as($this->owner)->getJson("/api/v1/{$box}?box=mine")->assertOk()->json('options');
        $this->assertGreaterThanOrEqual(2, count($options['units']));
        $this->assertSame([], $options['people']);
        $this->as($this->owner)->postJson("/api/v1/{$box}", [...$this->body($category), 'related_unit_ids' => [$foreignUnit->id]])->assertStatus(422)->assertJsonValidationErrors('related_unit_ids');
        $mine = $this->as($this->owner)->postJson("/api/v1/{$box}", [...$this->body($category), 'related_unit_ids' => $units, 'assignee_ids' => [$this->owner->id]])->assertCreated()->json('id');
        $this->assertSame(0, DB::table('incident_assignees')->count(), 'واحد مسئول تعیین نمی‌کند');
        $this->assertSame('واحد 21، 22', $this->as($this->primary)->getJson("/api/v1/{$box}/{$mine}")->json('incident.unitLabel'));

        // مدیر با همان فرم مسئول هم می‌گذارد؛ مدیر و همسایه هر دو از «همه‌ی کاربران»
        Notification::fake();
        $people = array_column($this->as($this->primary)->getJson("/api/v1/{$box}")->json('options.people'), 'value');
        $this->assertContains($this->primary->id, $people);
        $send = fn (array $extra) => $this->as($this->primary)->postJson("/api/v1/{$box}/send", [...$this->body($category), 'visibility' => 'units', 'unit_ids' => [$this->ownerUnit->id], ...$extra]);
        $send(['assignee_ids' => [$foreign->id]])->assertStatus(422)->assertJsonValidationErrors('assignee_ids');
        $sent = $send(['assignee_ids' => [$this->primary->id, $this->neighbor->id]])->assertCreated()->json('id');
        Notification::assertSentTo($this->neighbor, OperationNotification::class);
        $this->as($this->neighbor)->getJson("/api/v1/{$box}/{$sent}")->assertOk();

        // در رسیدگی مسئول و مبلغ عوض می‌شوند؛ مبلغ فقط عددِ نامنفی است
        $patch = fn (array $body) => $this->as($this->primary)->patchJson("/api/v1/{$box}/{$sent}", $body);
        $patch(['cost' => 'سلام'])->assertStatus(422);
        $patch(['cost' => -5])->assertStatus(422);
        $patch(['cost' => 2500000, 'assignee_ids' => [$this->primary->id]])->assertOk();
        $detail = $this->as($this->primary)->getJson("/api/v1/{$box}/{$sent}")->json('incident');
        $this->assertEquals([2500000, [$this->primary->id]], [$detail['cost'], $detail['assigneeIds']]);
        $this->as($this->neighbor)->getJson("/api/v1/{$box}/{$sent}")->assertNotFound();
        $this->as($this->primary)->patchJson("/api/v1/{$box}/{$mine}", ['title' => 'عنوان دیگر', 'description' => 'شرح دیگر'])->assertOk();
        $this->assertSame('مورد آزمون', Incident::findOrFail($mine)->title, 'آنچه ثبت شده ویرایش نمی‌شود');

        // پنج فایل با هم؛ شش تا نه
        $files = fn (int $n) => array_map(fn (int $i) => UploadedFile::fake()->image("f{$i}.jpg", 20, 20), range(1, $n));
        $upload = fn (int $n) => $this->as($this->owner)->post("/api/v1/{$box}/{$mine}/attachments", ['attachments' => $files($n)], ['Accept' => 'application/json']);
        $upload(6)->assertStatus(422);
        $upload(5)->assertCreated();
        $this->assertCount(5, $this->as($this->owner)->getJson("/api/v1/{$box}/{$mine}")->json('incident.attachments'));
    }

    /** کارتِ «ثبت…» ِ مدیرِ فرعی فقط مالِ خودش است؛ «دریافتی» همه‌ی رسیده‌ها */
    public function test_a_sub_manager_keeps_an_own_box_beside_the_received_one(): void
    {
        $theirs = $this->fileCase('incidents', 'water');
        $this->permit($this->neighbor, ManagerPermission::Incidents);
        $own = $this->as($this->neighbor)->postJson('/api/v1/incidents', $this->body('water'))->assertCreated()->json('id');
        $ids = fn (string $box) => array_column($this->as($this->neighbor)->getJson("/api/v1/incidents?box={$box}")->assertOk()->json('data'), 'id');

        $this->assertSame([$own], $ids('mine'));
        $this->assertSame([$own, $theirs], $ids('received'));
    }

    public function test_the_units_export_carries_only_its_own_conversation(): void
    {
        $all = $this->as($this->primary)->postJson('/api/v1/complaints/send', [...$this->body('noise'), 'visibility' => 'all'])->json('id');
        $this->as($this->owner)->postJson("/api/v1/complaints/{$all}/messages", ['body' => 'حرف من'])->assertCreated();
        $this->as($this->neighbor)->postJson("/api/v1/complaints/{$all}/messages", ['body' => 'حرف همسایه'])->assertCreated();
        $this->as($this->owner);

        $rows = app(UnitExportContents::class)->collect($this->owner->fresh(), $this->complex)[CaseKind::Complaint->value.'s'];
        $this->assertStringContainsString('حرف من', $rows[0]['messages']);
        $this->assertStringNotContainsString('همسایه', $rows[0]['messages']);
    }

    /** @return array<string, mixed> */
    private function body(string $category): array
    {
        return ['title' => 'مورد آزمون', 'category' => $category, 'description' => 'شرح کامل', 'occurred_on' => now()->toDateString()];
    }

    private function fileCase(string $box, string $category): int
    {
        return (int) $this->as($this->owner)->postJson("/api/v1/{$box}", [...$this->body($category), 'related_unit_ids' => [$this->ownerUnit->id]])->assertCreated()->json('id');
    }
}
