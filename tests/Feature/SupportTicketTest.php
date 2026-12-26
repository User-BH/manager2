<?php

namespace Tests\Feature;

use App\Enums\ResidentRelation;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Complex;
use App\Models\ComplexMembership;
use App\Models\SupportTicket;
use App\Models\SupportTicketMessage;
use App\Models\Unit;
use App\Models\User;
use App\Notifications\SupportTicketAdminNotification;
use App\Notifications\SupportTicketNotification;
use App\Services\Account\MembershipLedger;
use App\Services\Units\TenureService;
use App\Support\PrivateFiles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\TestCase;

/**
 * تیکتِ پشتیبانی (۱۴/۴؛ سندِ اولیه ۱۱.۹، سندِ سوپر ادمین ۶۴–۶۹، تصمیمِ د-۴).
 */
class SupportTicketTest extends TestCase
{
    use RefreshDatabase;

    private User $initial;

    private User $resident;

    private User $manager;

    private User $admin;

    private Complex $complex;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(PrivateFiles::name());

        $this->complex = Complex::factory()->create();
        $this->initial = User::factory()->create(['complex_id' => null, 'role' => UserRole::Owner, 'is_active' => true, 'phone' => '09120000101']);
        $this->manager = User::factory()->create(['complex_id' => $this->complex->id, 'role' => UserRole::ComplexAdmin, 'is_active' => true, 'phone' => '09120000102']);
        $this->resident = User::factory()->create(['complex_id' => $this->complex->id, 'role' => UserRole::Owner, 'is_active' => true, 'phone' => '09120000103']);
        $unit = Unit::factory()->create(['complex_id' => $this->complex->id, 'unit_number' => '7']);
        app(TenureService::class)->open($unit, $this->resident, ResidentRelation::Owner, 100, now()->subYear());
        $this->admin = User::factory()->create(['complex_id' => null, 'role' => UserRole::SuperAdmin, 'is_active' => true, 'phone' => '09120000104']);
    }

    /* ── ثبت ─────────────────────────────────────────────────────────── */

    public function test_every_dashboard_files_a_ticket_and_the_team_is_notified(): void
    {
        Notification::fake();

        foreach ([$this->initial, $this->resident, $this->manager] as $user) {
            $this->open($user)->assertCreated()->assertJsonPath('ticket.status', 'new');
        }

        $this->assertSame(3, SupportTicket::count());
        $this->assertSame($this->complex->id, SupportTicket::where('user_id', $this->manager->id)->value('complex_id'));
        $this->assertNull(SupportTicket::where('user_id', $this->initial->id)->value('complex_id'));
        Notification::assertSentToTimes($this->admin, SupportTicketAdminNotification::class, 3);
        // متن در حسابرسی نیست
        $this->assertStringNotContainsString('متن کامل درخواست', (string) json_encode(AuditLog::all()->toArray(), JSON_UNESCAPED_UNICODE));
    }

    /** «جزئیات ۲»، بندِ ۱۰: «پشتیبانی سامانه» مالِ حساب است؛ تیکت در همه‌ی داشبوردهای همان شخص یکی است */
    public function test_a_ticket_follows_the_account_into_every_dashboard(): void
    {
        $other = Complex::factory()->create();
        app(MembershipLedger::class)->start($this->resident, $other, UserRole::ComplexAdmin, ComplexMembership::SOURCE_DIRECT);
        $id = $this->open($this->resident)->assertCreated()->json('ticket.id');
        $seen = fn (): array => array_column($this->as($this->resident)->getJson('/api/v1/support/tickets')->assertOk()->json('data'), 'id');

        foreach ([$this->complex->id, $other->id, $this->complex->id] as $complexId) {
            $this->as($this->resident)->postJson('/api/v1/account/context', ['complex_id' => $complexId])->assertOk();
            $this->assertSame([$id], $seen());
            $this->as($this->resident)->getJson("/api/v1/support/tickets/{$id}")->assertOk();
        }
    }

    public function test_a_resident_with_an_incomplete_unit_can_still_ask_for_help(): void
    {
        $this->completeByDefault = false;
        $complex = Complex::factory()->create();
        $unit = Unit::factory()->create(['complex_id' => $complex->id, 'unit_number' => '9', 'rooms_count' => null]);
        $user = User::factory()->create(['complex_id' => $complex->id, 'role' => UserRole::Tenant, 'is_active' => true, 'phone' => '09120000105']);
        app(TenureService::class)->open($unit, $user, ResidentRelation::Tenant, 100, now()->subMonth());

        $this->open($user, ['topic' => 'information'])->assertCreated();
    }

    public function test_the_form_is_validated_on_the_server(): void
    {
        $this->open($this->resident, ['body' => ''])->assertStatus(422)->assertJsonValidationErrors('body');
        $this->open($this->resident, ['body' => str_repeat('ب', SupportTicket::BODY_MAX + 1)])->assertStatus(422)->assertJsonValidationErrors('body');
        $this->travel(61)->seconds();
        $this->open($this->resident, ['title' => ''])->assertStatus(422)->assertJsonValidationErrors('title');
        $this->open($this->resident, ['topic' => 'hack'])->assertStatus(422)->assertJsonValidationErrors('topic');
        // سقفِ نرخ ثبتِ ردشده را هم می‌شمارد؛ این‌جا فقط اعتبارسنجی سنجیده می‌شود
        $this->travel(61)->seconds();

        $this->open($this->resident, ['attachment' => UploadedFile::fake()->image('big.jpg')->size(SupportTicket::ATTACHMENT_KB + 1)])
            ->assertStatus(422)->assertJsonValidationErrors('attachment');
        // پسوندِ تصویر، محتوای متن — `mimes` محتوا را می‌خواند. فایلِ واقعی، چون فایلِ ساختگیِ لاراول نوع را از نام می‌گیرد
        $path = sys_get_temp_dir().'/'.uniqid().'-ticket';
        file_put_contents($path, 'not really an image');
        $this->open($this->resident, ['attachment' => new UploadedFile($path, 'photo.png', 'image/png', null, true)])
            ->assertStatus(422)->assertJsonValidationErrors('attachment');
        $this->travel(61)->seconds();
        $this->open($this->resident, ['attachment' => UploadedFile::fake()->create('doc.pdf', 10, 'application/pdf')])
            ->assertStatus(422)->assertJsonValidationErrors('attachment');

        $this->assertSame(0, SupportTicket::count());
        $this->assertSame([], Storage::disk(PrivateFiles::name())->allFiles());
    }

    public function test_a_double_submit_returns_the_same_ticket_and_keeps_one_file(): void
    {
        $image = fn () => UploadedFile::fake()->image('shot.png', 30, 30);

        $first = $this->open($this->resident, ['attachment' => $image()])->assertCreated();
        $again = $this->open($this->resident, ['attachment' => $image()])->assertOk();

        $this->assertSame($first->json('ticket.id'), $again->json('ticket.id'));
        $this->assertSame(1, SupportTicket::count());
        $this->assertCount(1, Storage::disk(PrivateFiles::name())->allFiles(), 'فایل تلاش تکراری ماند.');

        $id = $first->json('ticket.id');
        $this->as($this->resident)->postJson("/api/v1/support/tickets/{$id}/messages", ['body' => 'یک پرسش دیگر'])->assertCreated();
        $this->as($this->resident)->postJson("/api/v1/support/tickets/{$id}/messages", ['body' => 'یک پرسش دیگر'])->assertCreated();
        $this->assertSame(2, SupportTicketMessage::where('kind', 'reply')->count());
    }

    /* ── مالکیت ───────────────────────────────────────────────────────── */

    public function test_nobody_else_sees_or_touches_a_ticket_not_even_the_complex_manager(): void
    {
        $id = $this->open($this->resident, ['attachment' => UploadedFile::fake()->image('shot.png', 30, 30)])->json('ticket.id');
        $messageId = SupportTicketMessage::firstOrFail()->id;

        foreach ([$this->manager, $this->initial] as $other) {
            $this->as($other)->getJson("/api/v1/support/tickets/{$id}")->assertNotFound();
            $this->as($other)->postJson("/api/v1/support/tickets/{$id}/messages", ['body' => 'نفوذ'])->assertNotFound();
            $this->as($other)->postJson("/api/v1/support/tickets/{$id}/close")->assertNotFound();
            $this->as($other)->get("/api/v1/support/tickets/{$id}/messages/{$messageId}/attachment")->assertNotFound();
            $this->assertSame([], $this->as($other)->getJson('/api/v1/support/tickets')->json('data'));
            $this->as($other)->getJson('/api/v1/system/tickets')->assertForbidden();
        }

        $this->as($this->resident)->get("/api/v1/support/tickets/{$id}/messages/{$messageId}/attachment")->assertOk();
        // مالک هم وضعیتِ مدیریتی نمی‌گذارد
        $this->as($this->resident)->patchJson("/api/v1/system/tickets/{$id}", ['status' => 'answered'])->assertForbidden();
        $this->assertSame('new', SupportTicket::findOrFail($id)->status->value);
    }

    /* ── تیمِ پشتیبانی ─────────────────────────────────────────────────── */

    public function test_a_staff_reply_notifies_the_owner_and_internal_notes_never_reach_them(): void
    {
        $id = $this->open($this->resident)->json('ticket.id');
        Notification::fake();

        $this->as($this->admin)->postJson("/api/v1/system/tickets/{$id}/notes", ['body' => 'یادداشت محرمانه‌ی تیم'])->assertCreated();
        $this->as($this->admin)->patchJson("/api/v1/system/tickets/{$id}", ['priority' => 'urgent', 'assignee_id' => $this->admin->id])->assertOk();
        $this->as($this->admin)->postJson("/api/v1/system/tickets/{$id}/replies", ['body' => 'پاسخ تیم پشتیبانی'])->assertCreated();

        $ticket = SupportTicket::findOrFail($id);
        $this->assertSame('answered', $ticket->status->value);
        Notification::assertSentTo($this->resident, SupportTicketNotification::class, function (SupportTicketNotification $n) use ($id) {
            $data = $n->toArray($this->resident);

            return $data['ticketId'] === $id && ! str_contains((string) json_encode($data, JSON_UNESCAPED_UNICODE), 'پاسخ تیم');
        });

        $view = $this->as($this->resident)->getJson("/api/v1/support/tickets/{$id}")->assertOk();
        // متنِ رمزگشایی‌شده، نه `getContent()`: JSON حرفِ فارسی را به کدِ یونیکد می‌نویسد و سنجشِ «نیست» پوچ می‌شد
        $content = (string) json_encode($view->json(), JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString('محرمانه', $content);
        $this->assertStringNotContainsString('urgent', $content);
        $this->assertStringNotContainsString($this->admin->name, $content);
        $this->assertStringContainsString('پاسخ تیم پشتیبانی', $content);
        $this->assertTrue($view->json('ticket.canReply'));

        // سوپر ادمین همه را می‌بیند، یادداشت جدا
        $staff = $this->as($this->admin)->getJson("/api/v1/system/tickets/{$id}")->assertOk();
        $this->assertTrue(collect($staff->json('messages'))->contains(fn ($m) => $m['internal'] && $m['body'] === 'یادداشت محرمانه‌ی تیم'));
        $this->assertSame('urgent', $staff->json('ticket.priority'));
    }

    public function test_the_notification_opens_that_very_ticket(): void
    {
        $id = $this->open($this->resident)->json('ticket.id');
        $this->as($this->admin)->postJson("/api/v1/system/tickets/{$id}/replies", ['body' => 'پاسخ'])->assertCreated();

        $items = $this->as($this->resident)->getJson('/api/v1/notifications/history')->assertOk()->json('items');
        $this->assertTrue(collect($items)->contains(fn ($i) => ($i['link'] ?? null) === "/tickets/{$id}"));
        $staffItems = $this->as($this->admin)->getJson('/api/v1/notifications/history')->assertOk()->json('items');
        $this->assertTrue(collect($staffItems)->contains(fn ($i) => ($i['link'] ?? null) === "/system/tickets/{$id}"));
    }

    public function test_status_moves_only_along_valid_transitions_and_history_survives_closing(): void
    {
        $id = $this->open($this->resident)->json('ticket.id');

        $this->as($this->admin)->patchJson("/api/v1/system/tickets/{$id}", ['status' => 'in_progress'])->assertOk();
        // تاریخچه به «ثبت‌شده» برنمی‌گردد
        $this->as($this->admin)->patchJson("/api/v1/system/tickets/{$id}", ['status' => 'new'])->assertStatus(422);
        $this->as($this->admin)->patchJson("/api/v1/system/tickets/{$id}", ['status' => 'closed'])->assertOk();
        $this->as($this->admin)->patchJson("/api/v1/system/tickets/{$id}", ['status' => 'answered'])->assertStatus(422);
        $this->as($this->admin)->postJson("/api/v1/system/tickets/{$id}/replies", ['body' => 'پاسخ'])->assertStatus(409);
        $this->as($this->resident)->postJson("/api/v1/support/tickets/{$id}/messages", ['body' => 'هنوز هست'])->assertStatus(409);

        $view = $this->as($this->resident)->getJson("/api/v1/support/tickets/{$id}")->assertOk();
        $this->assertFalse($view->json('ticket.canReply'));
        $this->assertCount(3, $view->json('messages'), 'متن اولیه و دو رویداد وضعیت باید بمانند.');

        $this->as($this->admin)->patchJson("/api/v1/system/tickets/{$id}", ['status' => 'in_progress'])->assertOk();
        $this->as($this->resident)->postJson("/api/v1/support/tickets/{$id}/messages", ['body' => 'دوباره'])->assertCreated();
        $this->as($this->resident)->postJson("/api/v1/support/tickets/{$id}/close")->assertOk();
        $this->as($this->resident)->postJson("/api/v1/support/tickets/{$id}/close")->assertStatus(409);
        $this->assertSame(1, SupportTicket::count());
    }

    public function test_an_owner_reply_returns_an_answered_ticket_to_the_queue(): void
    {
        $id = $this->open($this->resident)->json('ticket.id');
        $this->as($this->admin)->postJson("/api/v1/system/tickets/{$id}/replies", ['body' => 'کدام مرورگر؟', 'await_user' => true])->assertCreated();
        $this->assertSame('waiting_user', SupportTicket::findOrFail($id)->status->value);
        $this->assertTrue($this->as($this->resident)->getJson('/api/v1/support/tickets')->json('data.0.hasUnreadReply'));
        $this->as($this->resident)->getJson("/api/v1/support/tickets/{$id}")->assertOk();
        $this->assertFalse($this->as($this->resident)->getJson('/api/v1/support/tickets')->json('data.0.hasUnreadReply'));

        $this->as($this->resident)->postJson("/api/v1/support/tickets/{$id}/messages", ['body' => 'Safari'])->assertCreated();
        $this->assertSame('in_progress', SupportTicket::findOrFail($id)->status->value);
    }

    /** ۱۵/۶ (سندِ داشبوردِ اولیه ۱۳.۳): فهرست خلاصه‌ی آخرین پیامِ عمومی را دارد؛ یادداشتِ داخلی هرگز */
    public function test_the_owners_list_shows_the_last_public_message_and_never_an_internal_note(): void
    {
        $id = $this->open($this->resident)->json('ticket.id');
        $this->as($this->admin)->postJson("/api/v1/system/tickets/{$id}/replies", ['body' => 'لطفاً مرورگر را بگویید'])->assertCreated();
        $this->as($this->admin)->postJson("/api/v1/system/tickets/{$id}/notes", ['body' => 'یادداشت محرمانه‌ی تیم'])->assertSuccessful();

        $row = $this->as($this->resident)->getJson('/api/v1/support/tickets')->assertOk()->json('data.0');

        $this->assertSame(['fromStaff' => true, 'preview' => 'لطفاً مرورگر را بگویید'], $row['lastMessage']);
        $this->assertStringNotContainsString('محرمانه', (string) json_encode($row, JSON_UNESCAPED_UNICODE));
    }

    public function test_only_an_active_super_admin_can_be_the_assignee_and_the_queue_filters(): void
    {
        $id = $this->open($this->resident)->json('ticket.id');
        $this->open($this->manager, ['title' => 'مشکل پرداخت اشتراک', 'topic' => 'payment']);

        $this->as($this->admin)->patchJson("/api/v1/system/tickets/{$id}", ['assignee_id' => $this->manager->id])->assertStatus(422);

        $this->assertSame(2, $this->as($this->admin)->getJson('/api/v1/system/tickets?status=open')->json('meta.total'));
        $this->assertSame(1, $this->as($this->admin)->getJson('/api/v1/system/tickets?topic=payment')->json('meta.total'));
        $this->assertSame(1, $this->as($this->admin)->getJson('/api/v1/system/tickets?q=T-'.str_pad((string) $id, 5, '0', STR_PAD_LEFT))->json('meta.total'));
        $this->assertSame(2, $this->as($this->admin)->getJson('/api/v1/system/tickets')->json('counts.unanswered'));
    }

    /* ── شکست‌ها ──────────────────────────────────────────────────────── */

    public function test_a_failed_notification_neither_loses_nor_duplicates_the_reply(): void
    {
        $id = $this->open($this->resident)->json('ticket.id');
        Notification::shouldReceive('send')->andThrow(new RuntimeException('notification channel down'));

        $this->as($this->admin)->postJson("/api/v1/system/tickets/{$id}/replies", ['body' => 'پاسخ با کانال خراب'])->assertCreated();

        $this->assertSame(1, SupportTicketMessage::where('from_staff', true)->where('kind', 'reply')->count());
        $this->assertSame('answered', SupportTicket::findOrFail($id)->status->value);
    }

    public function test_a_refused_reply_leaves_no_file_behind(): void
    {
        $id = $this->open($this->resident)->json('ticket.id');
        $this->as($this->resident)->postJson("/api/v1/support/tickets/{$id}/close")->assertOk();

        $this->as($this->resident)->post("/api/v1/support/tickets/{$id}/messages", [
            'body' => 'با پیوست', 'attachment' => UploadedFile::fake()->image('late.png', 30, 30),
        ], ['Accept' => 'application/json'])->assertStatus(409);

        $this->assertSame([], Storage::disk(PrivateFiles::name())->allFiles());
    }

    /* ── کمکی ───────────────────────────────────────────────────────────── */

    /** @param  array<string, mixed>  $overrides */
    private function open(User $user, array $overrides = []): TestResponse
    {
        return $this->as($user)->post('/api/v1/support/tickets', [
            'title' => 'ورود با پیامک کار نمی‌کند', 'topic' => 'account', 'body' => 'متن کامل درخواست با جزئیات کافی', ...$overrides,
        ], ['Accept' => 'application/json']);
    }

    private function as(User $user): static
    {
        $this->flushSession();

        return $this->actingAs(User::withoutGlobalScopes()->findOrFail($user->id));
    }
}
