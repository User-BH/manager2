<?php

namespace Tests\Feature;

use App\Enums\BillStatus;
use App\Enums\ExpenseCategory;
use App\Enums\NotificationChannelKey;
use App\Enums\PlanTier;
use App\Enums\ResidentRelation;
use App\Enums\SmsTemplate;
use App\Enums\UserRole;
use App\Jobs\SendPlatformSmsCampaign;
use App\Models\Announcement;
use App\Models\Bill;
use App\Models\Complex;
use App\Models\ComplexMembership;
use App\Models\Expense;
use App\Models\NotificationSetting;
use App\Models\PlatformAnnouncement;
use App\Models\PlatformSmsCampaign;
use App\Models\PlatformSmsRecipient;
use App\Models\SmsCampaign;
use App\Models\Unit;
use App\Models\User;
use App\Notifications\OperationNotification;
use App\Services\Account\MembershipLedger;
use App\Services\Auth\PasswordConfirmation;
use App\Services\Operations\OperationsDesk;
use App\Services\Operations\ServiceSchedule;
use App\Services\Sms\SmsManager;
use App\Services\Units\TenureService;
use App\Support\Jalali;
use App\Support\PrivateFiles;
use App\Support\SessionContext;
use App\Support\SystemSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Concerns\TestPlans;
use Tests\TestCase;

/**
 * اطلاع‌رسانی (۱۴/۸؛ سندِ مدیر ۲۴–۲۶، سندِ واحد ۹۵–۱۰۳، سندِ سوپر ادمین ۲۷–۳۷، د-۲، د-۸): مخاطب و انقضای اطلاعیه، حذفِ نمایشیِ اعلان، پیامکِ
 * الگویی با سهمیه، اطلاعیه‌ی رسمی و کمپینِ پلتفرم.
 */
class ComplexCommunicationsTest extends TestCase
{
    use RefreshDatabase;

    private Complex $complex;

    private User $manager;

    private User $owner;

    private User $tenant;

    private User $neighbor;

    private User $admin;

    private Unit $unit;

    private Unit $neighborUnit;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(PrivateFiles::name());

        $this->complex = Complex::factory()->create(['province' => 'تهران', 'city' => 'تهران']);
        TestPlans::subscribe($this->complex, PlanTier::Professional);
        $this->manager = User::factory()->create(['complex_id' => $this->complex->id, 'role' => UserRole::ComplexAdmin, 'is_active' => true, 'phone' => '09120000901', 'name' => 'مدیر']);
        $this->admin = User::factory()->create(['complex_id' => null, 'role' => UserRole::SuperAdmin, 'is_active' => true, 'phone' => '09120000900', 'name' => 'مدیر کل']);
        $this->unit = Unit::factory()->create(['complex_id' => $this->complex->id, 'unit_number' => '41']);
        $this->neighborUnit = Unit::factory()->create(['complex_id' => $this->complex->id, 'unit_number' => '42']);
        $this->owner = $this->resident('09120000902', 'مالک', $this->unit, UserRole::Owner, ResidentRelation::Owner);
        $this->tenant = $this->resident('09120000903', 'مستأجر', $this->unit, UserRole::Tenant, ResidentRelation::Tenant);
        $this->neighbor = $this->resident('09120000904', 'همسایه', $this->neighborUnit, UserRole::Owner, ResidentRelation::Owner);
    }

    /* ── اطلاعیه‌ی مجتمع ───────────────────────────────────────────────── */

    public function test_an_announcement_to_chosen_units_reaches_only_them_and_the_server_checks_the_units(): void
    {
        $foreign = Unit::factory()->create(['complex_id' => Complex::factory()->create()->id]);
        $this->as($this->manager)->postJson('/api/v1/announcements', ['title' => 'حمله', 'body' => 'متن', 'audience' => 'units', 'unit_ids' => [$foreign->id]])
            ->assertStatus(422)->assertJsonValidationErrors('unit_ids');
        $this->as($this->manager)->postJson('/api/v1/announcements', ['title' => 'بی‌واحد', 'body' => 'متن', 'audience' => 'units'])->assertStatus(422);

        $id = $this->as($this->manager)->postJson('/api/v1/announcements', ['title' => 'برای واحد ۴۱', 'body' => 'متن', 'audience' => 'units', 'unit_ids' => [$this->unit->id]])->assertCreated()->json('announcement.id');

        $this->assertSame(1, $this->as($this->tenant)->getJson('/api/v1/announcements')->json('meta.total'));
        $this->assertSame(1, $this->as($this->owner)->getJson('/api/v1/announcements')->json('meta.total'));
        $this->assertSame(0, $this->as($this->neighbor)->getJson('/api/v1/announcements')->json('meta.total'));
        $this->as($this->neighbor)->postJson("/api/v1/notifications/{$id}/read")->assertForbidden();

        // زنگوله هم نمی‌شمارد
        $this->assertSame(0, $this->as($this->neighbor)->getJson('/api/v1/notifications')->json('unreadCount'));
        $this->assertSame(1, $this->as($this->tenant)->getJson('/api/v1/notifications')->json('unreadCount'));
    }

    public function test_an_expired_announcement_leaves_residents_and_stays_visible_to_the_manager(): void
    {
        $yesterday = ServiceSchedule::today()->subDay()->toDateString();
        $today = ServiceSchedule::today()->toDateString();
        $expired = $this->as($this->manager)->postJson('/api/v1/announcements', ['title' => 'گذشته', 'body' => 'متن', 'audience' => 'all', 'expires_on' => $yesterday])->assertCreated()->json('announcement.id');
        $this->as($this->manager)->postJson('/api/v1/announcements', ['title' => 'تا امروز', 'body' => 'متن', 'audience' => 'all', 'expires_on' => $today])->assertCreated();

        $seen = array_column($this->as($this->owner)->getJson('/api/v1/announcements')->json('data'), 'title');
        $this->assertSame(['تا امروز'], $seen);
        $this->as($this->owner)->postJson("/api/v1/notifications/{$expired}/read")->assertForbidden();

        $rows = collect($this->as($this->manager)->getJson('/api/v1/announcements')->json('data'))->keyBy('title');
        $this->assertTrue($rows['گذشته']['isExpired']);
        $this->assertFalse($rows['تا امروز']['isExpired']);
    }

    public function test_attachments_follow_the_announcements_own_audience_and_stop_at_three(): void
    {
        $id = $this->as($this->manager)->postJson('/api/v1/announcements', ['title' => 'پیوست', 'body' => 'متن', 'audience' => 'units', 'unit_ids' => [$this->unit->id]])->json('announcement.id');
        $pdf = fn (string $name) => UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n%sakena\n");
        $send = fn (User $who, array $files) => $this->as($who)->post("/api/v1/announcements/{$id}/files", ['files' => $files], ['Accept' => 'application/json']);

        $send($this->owner, [$pdf('a.pdf')])->assertForbidden();
        $send($this->manager, [UploadedFile::fake()->createWithContent('a.exe', 'MZ')])->assertStatus(422);
        $send($this->manager, [$pdf('a.pdf'), $pdf('b.pdf')])->assertCreated();
        $send($this->manager, [$pdf('c.pdf'), $pdf('d.pdf')])->assertStatus(422)->assertJsonValidationErrors('files');
        $send($this->manager, [$pdf('c.pdf')])->assertCreated();

        $files = $this->as($this->owner)->getJson('/api/v1/announcements')->json('data.0.files');
        $this->assertSame(['a.pdf', 'b.pdf', 'c.pdf'], array_column($files, 'name'));
        $url = $files[0]['url'];
        $this->as($this->owner)->get($url)->assertOk();
        $this->as($this->neighbor)->get($url)->assertForbidden();
        $this->as($this->owner)->deleteJson($url)->assertForbidden();

        $this->as($this->manager)->deleteJson($url)->assertOk();
        $this->as($this->manager)->get($url)->assertNotFound();
        $this->assertCount(2, $this->as($this->manager)->getJson("/api/v1/announcements/{$id}")->assertOk()->json('announcement.files'));

        $this->as($this->manager)->deleteJson("/api/v1/announcements/{$id}")->assertOk();
        $this->as($this->manager)->get($files[1]['url'])->assertNotFound();
        $this->flushSession();
        auth()->forgetGuards();
        $this->getJson($files[1]['url'])->assertUnauthorized();
    }

    /** «فقط یک اطلاعیه دارد ولی نوشته ۱۰ خوانده‌نشده» («جزئیات ۴»، بندِ ۱۲) */
    public function test_the_announcements_page_counts_and_reads_only_announcements(): void
    {
        $this->as($this->manager)->postJson('/api/v1/announcements', ['title' => 'همگانی', 'body' => 'متن', 'audience' => 'all'])->assertCreated();
        foreach (range(1, 9) as $i) {
            $this->owner->notify(new OperationNotification($this->complex->id, 'incident', "حادثه {$i}", '/incidents/1'));
        }

        $this->assertSame(1, $this->as($this->owner)->getJson('/api/v1/announcements')->json('unreadCount'));
        $this->assertSame(10, $this->as($this->owner)->getJson('/api/v1/notifications')->json('unreadCount'));

        $this->as($this->owner)->postJson('/api/v1/notifications/read-all', ['scope' => 'announcements'])->assertOk()->assertJsonPath('marked', 1)->assertJsonPath('unreadCount', 9);
        $this->assertSame(0, $this->as($this->owner)->getJson('/api/v1/announcements')->json('unreadCount'));

        $this->as($this->owner)->postJson('/api/v1/notifications/read-all')->assertOk()->assertJsonPath('unreadCount', 0);
    }

    /** هر گیرنده اعلانِ اطلاعیه را می‌گیرد و کسی که مخاطب نیست نه */
    public function test_every_recipient_gets_a_notification_that_opens_the_announcement(): void
    {
        $id = $this->as($this->manager)->postJson('/api/v1/announcements', ['title' => 'برای واحد ۴۱', 'body' => 'متن', 'audience' => 'units', 'unit_ids' => [$this->unit->id]])->json('announcement.id');

        foreach ([$this->owner, $this->tenant] as $recipient) {
            $item = $this->as($recipient)->getJson('/api/v1/notifications/history')->json('items.0');
            $this->assertSame(['برای واحد ۴۱', false, "/announcements/list?focus={$id}"], [$item['title'], $item['isRead'], $item['link']]);
            $this->assertSame(1, $this->as($recipient)->getJson('/api/v1/notifications')->json('unreadCount'));
        }
        $this->assertSame([], $this->as($this->neighbor)->getJson('/api/v1/notifications/history')->json('items'));
    }

    /** ورود از اعلان: اطلاعیه‌ی کهنه‌ای که در صفحه‌ی اول نیست باز هم دیده می‌شود */
    public function test_a_focused_announcement_comes_first(): void
    {
        $old = $this->as($this->manager)->postJson('/api/v1/announcements', ['title' => 'قدیمی', 'body' => 'متن', 'audience' => 'all'])->json('announcement.id');
        foreach (range(1, 16) as $i) {
            Announcement::withoutGlobalScopes()->create(['complex_id' => $this->complex->id, 'title' => "تازه {$i}", 'body' => 'متن', 'audience' => 'all', 'is_active' => true, 'is_pinned' => true, 'published_at' => now()->addMinute()]);
        }

        $this->assertNotContains($old, array_column($this->as($this->owner)->getJson('/api/v1/announcements')->json('data'), 'id'));
        $this->assertSame($old, $this->as($this->owner)->getJson("/api/v1/announcements?focus={$old}")->json('data.0.id'));
    }

    /** جستجو با متن و با روز، ماه و سالِ شمسی («جزئیات ۴»، بندِ ۱۴) */
    public function test_notifications_are_searched_by_text_and_jalali_date(): void
    {
        $this->travelTo('2026-10-04 09:00:00');
        $this->owner->notify(new OperationNotification($this->complex->id, 'incident', 'خرابی آسانسور', '/incidents/1'));
        $this->travelTo('2026-11-05 09:00:00');
        $this->owner->notify(new OperationNotification($this->complex->id, 'incident', 'قطعی آب', '/incidents/2'));
        $this->as($this->manager)->postJson('/api/v1/announcements', ['title' => 'جلسه', 'body' => str_repeat('متن ', 60).'پارکینگ', 'audience' => 'all'])->assertCreated();

        $titles = function (string $query): array {
            $found = array_column($this->as($this->owner)->getJson('/api/v1/notifications/history?'.$query)->assertOk()->json('items'), 'title');
            sort($found);

            return $found;
        };
        $this->assertSame(['خرابی آسانسور'], $titles('date=1405-07'));
        $this->assertSame(['خرابی آسانسور'], $titles('date=1405-07-12'));
        $this->assertSame([], $titles('date=1405-07-13'));
        $this->assertCount(3, $titles('date=1405'));
        $this->assertSame([], $titles('date=1404'));
        $this->assertSame(['قطعی آب'], $titles('q='.urlencode('قطعي')));
        $this->assertSame(['جلسه'], $titles('q='.urlencode('پارکینگ')));
        $this->as($this->owner)->getJson('/api/v1/notifications/history?date=1405-13')->assertStatus(422);
    }

    /** «با کلیک روی هر کارت اعلان باید به صفحه‌ی مربوطه برویم» («جزئیات ۴»، بندِ ۱۴) */
    public function test_every_notification_that_has_a_page_links_to_it(): void
    {
        $expected = [
            'security.new_device' => null, 'account.phone_changed' => null, 'account.credentials_changed' => null, 'account.email_login_changed' => null,
            'system_health' => '/system/observability', 'complex.capacity_full' => '/residents', 'evil' => null,
        ];
        foreach (array_keys($expected) as $type) {
            $url = match ($type) {
                'complex.capacity_full' => '/residents', 'evil' => '//evil.example', default => null
            };
            $this->owner->notifications()->create(['id' => (string) Str::uuid(), 'type' => 'x', 'data' => array_filter(['type' => $type, 'title' => $type, 'body' => 'متن', 'url' => $url])]);
        }

        $seen = array_column($this->as($this->owner)->getJson('/api/v1/notifications/history')->assertOk()->json('items'), 'link', 'title');
        ksort($seen);
        ksort($expected);
        $this->assertSame($expected, $seen);
    }

    /** تنظیماتِ خاموش‌کردن برداشته شد؛ خاموشیِ قدیمی دیگر جلوی اعلان را نمی‌گیرد */
    public function test_an_old_mute_no_longer_stops_a_notification(): void
    {
        NotificationSetting::query()->create(['user_id' => $this->owner->id, 'channel_key' => NotificationChannelKey::Operations->value, 'enabled' => false]);
        app(OperationsDesk::class)->notify([$this->owner], new OperationNotification($this->complex->id, 'incident', 'حادثه', '/incidents/1'));

        $this->assertSame(1, $this->owner->notifications()->count());
        $this->as($this->owner)->getJson('/api/v1/notifications/settings')->assertNotFound();
    }

    public function test_correcting_the_text_is_marked_and_pinning_is_not(): void
    {
        $id = $this->as($this->manager)->postJson('/api/v1/announcements', ['title' => 'عنوان', 'body' => 'متن', 'audience' => 'all'])->json('announcement.id');
        $this->as($this->manager)->putJson("/api/v1/announcements/{$id}", ['title' => 'عنوان', 'body' => 'متن', 'audience' => 'all', 'is_pinned' => true])->assertOk()->assertJsonPath('announcement.editedAt', null);
        $this->assertNotNull($this->as($this->manager)->putJson("/api/v1/announcements/{$id}", ['title' => 'عنوان', 'body' => 'متن اصلاح‌شده', 'audience' => 'all'])->assertOk()->json('announcement.editedAt'));
    }

    /* ── حذفِ نمایشیِ اعلان ────────────────────────────────────────────── */

    public function test_hiding_a_notification_touches_only_this_accounts_list_never_the_source(): void
    {
        $announcement = $this->as($this->manager)->postJson('/api/v1/announcements', ['title' => 'همگانی', 'body' => 'متن', 'audience' => 'all'])->json('announcement.id');
        $this->owner->notify(new OperationNotification($this->complex->id, 'incident', 'حادثه', '/incidents/1'));
        $personal = $this->owner->notifications()->sole()->id;

        $this->assertSame(2, $this->as($this->owner)->getJson('/api/v1/notifications')->json('unreadCount'));

        $this->as($this->owner)->postJson("/api/v1/notifications/personal/{$personal}/hide")->assertOk()->assertJsonPath('unreadCount', 1);
        $this->as($this->owner)->postJson("/api/v1/notifications/{$announcement}/hide")->assertOk()->assertJsonPath('unreadCount', 0);

        $this->assertSame([], $this->as($this->owner)->getJson('/api/v1/notifications/history')->json('items'));
        $this->assertSame([], $this->as($this->owner)->getJson('/api/v1/notifications')->json('items'));

        // منبع و حسابِ دیگر دست‌نخورده
        $this->assertNotNull(Announcement::find($announcement));
        $this->assertSame(1, $this->owner->notifications()->count());
        $this->assertSame(1, $this->as($this->owner)->getJson('/api/v1/announcements')->json('meta.total'));
        $this->assertSame(1, $this->as($this->tenant)->getJson('/api/v1/notifications')->json('unreadCount'));

        // اعلانِ حسابِ دیگر
        $this->as($this->tenant)->postJson("/api/v1/notifications/personal/{$personal}/hide")->assertNotFound();
    }

    public function test_clearing_the_history_keeps_every_source_and_new_items_still_arrive(): void
    {
        Announcement::withoutGlobalScopes()->create(['complex_id' => $this->complex->id, 'title' => 'الف', 'body' => 'متن', 'audience' => 'all', 'is_active' => true, 'published_at' => now()]);
        $this->owner->notify(new OperationNotification($this->complex->id, 'incident', 'حادثه', '/incidents/1'));
        $notice = $this->publishedNotice();

        $this->as($this->owner)->postJson('/api/v1/notifications/clear')->assertOk()->assertJsonPath('unreadCount', 0)->assertJsonPath('cleared', 3);
        // ۱۵/۶ (سندِ داشبوردِ اولیه ۱۲.۶): درخواستِ تکراری بی‌اثر است و چیزی را دو بار نمی‌شمارد
        $this->as($this->owner)->postJson('/api/v1/notifications/clear')->assertOk()->assertJsonPath('cleared', 0);
        $this->assertSame([], $this->as($this->owner)->getJson('/api/v1/notifications/history')->json('items'));
        $this->assertNotNull(PlatformAnnouncement::find($notice->id));
        // اطلاعیه‌ی مجتمع و اطلاعیه‌ی تیم ساکنا
        $this->assertSame(2, $this->as($this->tenant)->getJson('/api/v1/announcements')->json('meta.total'));

        Announcement::withoutGlobalScopes()->create(['complex_id' => $this->complex->id, 'title' => 'ب', 'body' => 'متن', 'audience' => 'all', 'is_active' => true, 'published_at' => now()]);
        $this->assertSame(1, $this->as($this->owner)->getJson('/api/v1/notifications')->json('unreadCount'));
    }

    /* ── پیامکِ مدیر ───────────────────────────────────────────────────── */

    public function test_a_template_goes_to_the_chosen_group_and_uses_one_unit_of_quota(): void
    {
        $spy = $this->spySms();
        $body = ['template' => 'outage', 'audience' => 'tenants', 'values' => ['service' => 'آب', 'date' => 'فردا', 'from' => '۹', 'to' => '۱۲']];

        $preview = $this->as($this->manager)->postJson('/api/v1/sms-campaign/preview', $body)->assertOk();
        $this->assertSame(1, $preview->json('recipientCount'));
        $this->assertSame(1, $preview->json('quotaCost'));
        $this->assertStringContainsString('آب', (string) $preview->json('preview'));
        $this->assertSame(0, SmsCampaign::count(), 'پیش‌نمایش سهمیه نمی‌سوزاند.');

        $this->as($this->manager)->postJson('/api/v1/sms-campaign', $body)->assertOk()->assertJsonPath('delivered', 1);
        $this->assertSame(['09120000903'], array_keys($spy->sent));

        $row = SmsCampaign::sole();
        $this->assertSame('outage', $row->template_key);
        $this->assertSame(1, $row->recipients);
        $this->assertSame(1, $row->delivered);
        $this->assertSame('همه‌ی مستأجران', $row->audience_label);
    }

    public function test_units_and_people_are_chosen_on_the_server_and_a_foreign_id_reaches_nobody(): void
    {
        $spy = $this->spySms();
        $outsider = User::factory()->create(['complex_id' => Complex::factory()->create()->id, 'role' => UserRole::Owner, 'is_active' => true, 'phone' => '09120000999']);
        $values = ['service' => 'برق', 'date' => 'فردا', 'from' => '۱', 'to' => '۲'];

        $this->as($this->manager)->postJson('/api/v1/sms-campaign/preview', ['template' => 'outage', 'audience' => 'users', 'user_ids' => [$outsider->id], 'values' => $values])
            ->assertOk()->assertJsonPath('recipientCount', 0)->assertJsonPath('canSend', false);
        $this->as($this->manager)->postJson('/api/v1/sms-campaign', ['template' => 'outage', 'audience' => 'users', 'user_ids' => [$outsider->id], 'values' => $values])->assertStatus(422);
        $this->assertSame([], $spy->sent);
        $this->assertSame(0, SmsCampaign::count());

        $this->as($this->manager)->postJson('/api/v1/sms-campaign/preview', ['template' => 'outage', 'audience' => 'units', 'unit_ids' => [$this->unit->id], 'values' => $values])->assertJsonPath('recipientCount', 2);
        $this->as($this->manager)->postJson('/api/v1/sms-campaign', ['template' => 'outage', 'audience' => 'users', 'user_ids' => [$this->neighbor->id], 'values' => $values])->assertOk();
        $this->assertSame(['09120000904'], array_keys($spy->sent));
    }

    public function test_there_is_no_free_text_and_system_templates_are_refused(): void
    {
        $this->as($this->manager)->postJson('/api/v1/sms-campaign', ['template' => 'new_device', 'audience' => 'all'])->assertStatus(422)->assertJsonValidationErrors('template');
        $this->as($this->manager)->postJson('/api/v1/sms-campaign', ['template' => 'outage', 'audience' => 'all', 'values' => ['service' => 'آب']])->assertStatus(422)->assertJsonValidationErrors('values.date');
        $this->as($this->manager)->postJson('/api/v1/sms-campaign', ['template' => 'outage', 'values' => ['service' => str_repeat('آ', 31), 'date' => 'فردا', 'from' => '۱', 'to' => '۲']])->assertStatus(422);
        $this->as($this->manager)->postJson('/api/v1/sms-campaign', ['template' => 'outage', 'values' => ['service' => 'http://evil.ir', 'date' => 'فردا', 'from' => '۱', 'to' => '۲']])->assertStatus(422)->assertJsonValidationErrors('values.service');
        $this->assertSame(0, SmsCampaign::count());
    }

    public function test_a_repeated_request_never_burns_quota_or_sends_twice_and_the_quota_is_enforced(): void
    {
        $spy = $this->spySms();
        $body = ['template' => 'outage', 'audience' => 'owners', 'client_key' => 'same-click', 'values' => ['service' => 'آب', 'date' => 'فردا', 'from' => '۹', 'to' => '۱۲']];

        $this->as($this->manager)->postJson('/api/v1/sms-campaign', $body)->assertOk();
        $count = $spy->count;
        $this->as($this->manager)->postJson('/api/v1/sms-campaign', $body)->assertOk();
        $this->assertSame($count, $spy->count);
        $this->assertSame(1, SmsCampaign::count());

        // همان روز، ارسالِ دوم با کلیدِ تازه هم رد می‌شود
        $this->as($this->manager)->postJson('/api/v1/sms-campaign', [...$body, 'client_key' => 'b'])->assertStatus(422);
        $this->assertSame(1, SmsCampaign::count());

        // حرفه‌ای: دو بار در ماه
        SmsCampaign::query()->update(['created_at' => now()->subDay()]);
        $this->as($this->manager)->postJson('/api/v1/sms-campaign', [...$body, 'client_key' => 'b'])->assertOk();
        SmsCampaign::query()->update(['created_at' => now()->subDay()]);
        $this->as($this->manager)->postJson('/api/v1/sms-campaign', [...$body, 'client_key' => 'c'])->assertStatus(422);
        $this->as($this->manager)->postJson('/api/v1/sms-campaign/preview', $body)->assertJsonPath('canSend', false)->assertJsonPath('quotaRemaining', 0);
        $this->assertSame(2, SmsCampaign::count());
    }

    public function test_a_billing_template_uses_real_debts_and_an_opted_out_resident_is_skipped(): void
    {
        $spy = $this->spySms();
        $period = Jalali::currentPeriod();
        $this->as($this->manager)->postJson('/api/v1/sms-campaign', ['template' => 'charge_reminder', 'audience' => 'all'])->assertStatus(422);

        Expense::create(['complex_id' => $this->complex->id, 'title' => 'آب', 'amount' => 1000, 'category' => ExpenseCategory::cases()[0]->value, 'period' => $period, 'spend_date' => now()]);
        Bill::create(['complex_id' => $this->complex->id, 'unit_id' => $this->unit->id, 'period' => $period, 'base_amount' => 500000, 'total_amount' => 500000, 'paid_amount' => 0, 'status' => BillStatus::Unpaid, 'due_date' => now()->addDays(5)]);
        Bill::create(['complex_id' => $this->complex->id, 'unit_id' => $this->neighborUnit->id, 'period' => $period, 'base_amount' => 500000, 'total_amount' => 500000, 'paid_amount' => 500000, 'status' => BillStatus::Paid, 'due_date' => now()->addDays(5)]);
        NotificationSetting::query()->create(['user_id' => $this->tenant->id, 'channel_key' => NotificationChannelKey::SmsReminder->value, 'enabled' => false]);

        $this->as($this->manager)->postJson('/api/v1/sms-campaign', ['template' => 'bill_issued', 'audience' => 'all'])->assertOk()->assertJsonPath('recipients', 1);
        $this->assertSame(['09120000902'], array_keys($spy->sent));
        $this->assertStringContainsString('41', strtr((string) $spy->sent['09120000902'], ['۴' => '4', '۱' => '1']));
    }

    public function test_a_failed_provider_answer_is_recorded_as_failed(): void
    {
        $spy = $this->spySms();
        $spy->ok = false;
        $this->as($this->manager)->postJson('/api/v1/sms-campaign', ['template' => 'outage', 'audience' => 'owners', 'values' => ['service' => 'آب', 'date' => 'فردا', 'from' => '۹', 'to' => '۱۲']])->assertOk();
        $row = SmsCampaign::sole();
        $this->assertSame(0, $row->delivered);
        $this->assertSame(2, $row->failed);
    }

    public function test_a_resident_and_another_complex_cannot_reach_the_sms_panel(): void
    {
        $this->as($this->owner)->getJson('/api/v1/sms-campaign')->assertForbidden();
        $this->as($this->owner)->postJson('/api/v1/sms-campaign/preview', ['template' => 'outage'])->assertForbidden();
    }

    /* ── اطلاعیه‌ی رسمیِ پلتفرم ────────────────────────────────────────── */

    /** «جزئیات ۷»، بندِ ۵: ثبت یعنی فرستادن؛ در «اطلاعیه‌ها» و اعلانِ داشبورد می‌آید و نامش می‌گوید از تیم ساکناست. */
    public function test_a_platform_notice_is_only_for_super_admins_and_is_sent_at_once(): void
    {
        $this->as($this->manager)->postJson('/api/v1/system/platform-announcements', $this->noticeBody())->assertForbidden();

        $id = $this->as($this->admin)->postJson('/api/v1/system/platform-announcements', $this->noticeBody())->assertCreated()->json('id');

        $items = $this->as($this->owner)->getJson('/api/v1/notifications')->assertOk();
        $this->assertSame(1, $items->json('unreadCount'));
        $this->assertSame(['platform', "/announcements/list?focus=p{$id}"], [$items->json('items.0.kind'), $items->json('items.0.link')]);
        $this->assertStringContainsString('از طرف تیم ساکنا', $items->json('items.0.title'));

        $list = $this->as($this->owner)->getJson("/api/v1/announcements?focus=p{$id}")->assertOk();
        $this->assertSame([$id, true, false, 1], [$list->json('data.0.id'), $list->json('data.0.fromTeam'), $list->json('data.0.isRead'), $list->json('unreadCount')]);
        $this->assertStringContainsString('از طرف تیم ساکنا', $list->json('data.0.title'));
        // صفحه‌ی «ارسال اطلاعیه» ِ مدیر فقط اطلاعیه‌های خودِ مجتمع را دارد
        $this->assertSame(0, $this->as($this->manager)->getJson('/api/v1/announcements?scope=own')->json('meta.total'));

        $this->as($this->owner)->postJson("/api/v1/notifications/platform/{$id}/read")->assertOk()->assertJsonPath('unreadCount', 0);
        $this->assertSame(1, $this->as($this->admin)->getJson('/api/v1/system/platform-announcements')->json('data.0.seenCount'));
    }

    public function test_the_notice_type_can_be_written_by_hand(): void
    {
        $this->as($this->admin)->postJson('/api/v1/system/platform-announcements', $this->noticeBody(['kind' => 'other']))->assertStatus(422)->assertJsonValidationErrors('kind_label');
        $this->as($this->admin)->postJson('/api/v1/system/platform-announcements', $this->noticeBody(['kind' => 'other', 'kind_label' => 'مسابقه']))->assertCreated();
        $this->assertSame('مسابقه', $this->as($this->admin)->getJson('/api/v1/system/platform-announcements')->json('data.0.kindLabel'));
        $this->assertSame('مسابقه', $this->as($this->owner)->getJson('/api/v1/announcements')->json('data.0.audienceLabel'));
    }

    /** مدیرِ دو مجتمع در هر دو داشبوردِ مدیر، ولی نه در مجتمعی که آن‌جا فقط واحد است. */
    public function test_a_managers_notice_follows_the_role_in_each_dashboard(): void
    {
        $second = Complex::factory()->create();
        $home = Complex::factory()->create();
        app(MembershipLedger::class)->start($this->manager, $second, UserRole::ComplexAdmin, ComplexMembership::SOURCE_DIRECT, activate: false);
        app(MembershipLedger::class)->start($this->manager, $home, UserRole::Owner, ComplexMembership::SOURCE_DIRECT, activate: false);
        app(TenureService::class)->open(Unit::factory()->create(['complex_id' => $home->id, 'unit_number' => '7']), $this->manager, ResidentRelation::Owner, 100, now()->subYear());
        TestPlans::subscribe($second);
        TestPlans::subscribe($home);
        $this->publishedNotice(['audience' => 'managers', 'title' => 'مدیران']);
        $this->publishedNotice(['audience' => 'manager', 'complex_id' => $second->id, 'title' => 'فقط مدیر دوم']);

        $count = function (string $pin): int {
            $this->as($this->manager);
            $this->defaultCookies = [];

            return $this->withCredentials()->withCookie(SessionContext::COOKIE, $this->manager->id.':'.$pin)->getJson('/api/v1/announcements')->assertOk()->json('meta.total');
        };
        $this->assertSame([1, 2, 0], [$count((string) $this->complex->id), $count((string) $second->id), $count((string) $home->id)]);

        // خواندن در یک داشبورد، داشبوردِ دیگر را خوانده نمی‌کند
        $notice = PlatformAnnouncement::query()->where('title', 'مدیران')->sole();
        $this->withCookie(SessionContext::COOKIE, $this->manager->id.':'.$second->id)->postJson("/api/v1/notifications/platform/{$notice->id}/read")->assertOk()->assertJsonPath('unreadCount', 1);
        $this->withCookie(SessionContext::COOKIE, $this->manager->id.':'.$this->complex->id)->getJson('/api/v1/notifications')->assertJsonPath('unreadCount', 1);
    }

    public function test_notices_are_deleted_one_by_one_or_all_and_leave_every_dashboard(): void
    {
        $first = $this->publishedNotice(['title' => 'یکم']);
        $this->publishedNotice(['title' => 'دوم']);
        $old = $this->publishedNotice(['title' => 'پارسال', 'publish_at' => now()->subYear()]);

        $this->as($this->manager)->deleteJson("/api/v1/system/platform-announcements/{$first->id}")->assertForbidden();
        $this->as($this->manager)->deleteJson('/api/v1/system/platform-announcements')->assertForbidden();
        $year = explode('-', Jalali::currentPeriod())[0];
        $this->assertSame(2, $this->as($this->admin)->getJson("/api/v1/system/platform-announcements?date={$year}")->assertOk()->json('meta.total'));

        $this->as($this->admin)->deleteJson("/api/v1/system/platform-announcements/{$first->id}")->assertOk();
        $this->assertSame(2, $this->as($this->owner)->getJson('/api/v1/announcements')->json('meta.total'));
        $this->as($this->admin)->deleteJson('/api/v1/system/platform-announcements')->assertOk()->assertJsonPath('deleted', 2);
        $this->assertSame(0, $this->as($this->owner)->getJson('/api/v1/notifications')->json('unreadCount'));
        $this->assertNull(PlatformAnnouncement::find($old->id));
    }

    public function test_platform_notices_never_push_a_personal_notification_out_of_the_bell(): void
    {
        $this->owner->notify(new OperationNotification($this->complex->id, 'incident', 'اعلان شخصی', '/incidents/1'));
        foreach (['الف', 'ب', 'پ'] as $title) {
            $this->publishedNotice(['title' => $title]);
        }

        $items = $this->as($this->owner)->getJson('/api/v1/notifications?limit=3')->assertOk();
        $this->assertSame('اعلان شخصی', $items->json('items.0.title'));
        $this->assertSame(4, $items->json('unreadCount'), 'شمارنده همه را می‌شمارد.');
    }

    public function test_the_platform_audience_is_enforced_by_the_query_for_every_group(): void
    {
        $other = Complex::factory()->create();
        $stranger = User::factory()->create(['complex_id' => $other->id, 'role' => UserRole::Owner, 'is_active' => true, 'phone' => '09120000998']);
        $managers = $this->publishedNotice(['audience' => 'managers', 'title' => 'مدیران']);
        $residents = $this->publishedNotice(['audience' => 'residents', 'title' => 'ساکنان']);
        $complex = $this->publishedNotice(['audience' => 'complex', 'complex_id' => $other->id, 'title' => 'مجتمع دیگر']);

        $titles = fn (User $u) => str_replace(' · از طرف تیم ساکنا', '', array_column($this->as($u)->getJson('/api/v1/notifications/history')->json('items'), 'title'));
        $this->assertSame(['مدیران'], $titles($this->manager));
        $this->assertSame(['ساکنان'], $titles($this->owner));
        $this->assertEqualsCanonicalizing(['ساکنان', 'مجتمع دیگر'], $titles($stranger));
        // سوپر ادمین فرستنده است و زنگوله‌اش رویدادهای خودِ سامانه را دارد
        $this->assertNotContains('platform', array_column($this->as($this->admin)->getJson('/api/v1/notifications?limit=10')->json('items'), 'kind'));

        $this->as($this->owner)->postJson("/api/v1/notifications/platform/{$managers->id}/read")->assertNotFound();
        $this->as($this->owner)->postJson("/api/v1/notifications/platform/{$complex->id}/hide")->assertNotFound();
        $this->assertNotNull($residents->id);
    }

    public function test_an_expired_or_future_notice_is_not_shown(): void
    {
        $this->publishedNotice(['title' => 'آینده', 'publish_at' => now()->addDay()]);
        $this->publishedNotice(['title' => 'منقضی', 'expires_at' => now()->subMinute()]);
        $live = $this->publishedNotice(['title' => 'زنده']);

        $this->assertSame([$live->publicTitle()], array_column($this->as($this->owner)->getJson('/api/v1/notifications/history')->json('items'), 'title'));
    }

    /* ── پیامکِ عمومی ──────────────────────────────────────────────────── */

    public function test_a_campaign_needs_reauth_the_exact_count_and_a_separate_line(): void
    {
        Queue::fake();
        $this->as($this->manager)->postJson('/api/v1/system/platform-sms', $this->smsBody(4))->assertForbidden();
        $this->as($this->admin)->postJson('/api/v1/system/platform-sms', $this->smsBody(4))->assertStatus(403)->assertJsonPath('code', 'auth.reauth_required');

        $count = $this->as($this->admin)->postJson('/api/v1/system/platform-sms/preview', ['audience' => 'all'])->assertOk()->json('count');
        $this->assertSame(4, $count);

        $this->confirmed()->postJson('/api/v1/system/platform-sms', $this->smsBody(3))->assertStatus(422)->assertJsonValidationErrors('confirm_count');
        $this->confirmed()->postJson('/api/v1/system/platform-sms', [...$this->smsBody(4), 'not_promotional' => false])->assertStatus(422)->assertJsonValidationErrors('not_promotional');

        SystemSettings::set('sms_driver', 'ippanel');
        SystemSettings::set('sms_config', ['apikey' => 'x', 'sender' => '+983000']);
        app()->forgetInstance(SmsManager::class);
        $this->confirmed()->postJson('/api/v1/system/platform-sms', $this->smsBody(4))->assertStatus(422);
        $this->assertSame(0, PlatformSmsCampaign::count());
        Queue::assertNothingPushed();

        SystemSettings::set('sms_config', ['apikey' => 'x', 'sender' => '+983000', 'campaign_sender' => '+985000']);
        app()->forgetInstance(SmsManager::class);
        $this->confirmed()->postJson('/api/v1/system/platform-sms', $this->smsBody(4))->assertCreated();
        Queue::assertPushed(SendPlatformSmsCampaign::class, 1);
    }

    public function test_the_job_sends_once_per_person_and_a_rerun_or_crash_never_repeats(): void
    {
        $spy = $this->spySms();
        $campaign = PlatformSmsCampaign::query()->create(['message' => 'تعمیرات سامانه امشب', 'audience' => 'residents', 'scheduled_at' => now(), 'created_by' => $this->admin->id]);

        (new SendPlatformSmsCampaign($campaign->id))->handle($spy);
        $campaign->refresh();
        $this->assertSame(PlatformSmsCampaign::FINISHED, $campaign->status);
        $this->assertSame(3, $campaign->recipients);
        $this->assertSame(3, $campaign->delivered);
        $this->assertSame(3, $spy->count);

        // تلاشِ دوباره‌ی صف
        (new SendPlatformSmsCampaign($campaign->id))->handle($spy);
        $this->assertSame(3, $spy->count);

        // کارگری که وسطِ ارسال افتاده: نتیجه نامعلوم و پیامک دوباره نمی‌رود
        $crashed = PlatformSmsCampaign::query()->create(['message' => 'پیام دوم آزمایش', 'audience' => 'residents', 'scheduled_at' => now()]);
        $crashed->forceFill(['status' => PlatformSmsCampaign::SENDING, 'recipients' => 1])->save();
        DB::table('platform_sms_recipients')->insert(['platform_sms_campaign_id' => $crashed->id, 'user_id' => $this->owner->id, 'status' => PlatformSmsRecipient::SENDING]);
        (new SendPlatformSmsCampaign($crashed->id))->handle($spy);
        $this->assertSame(3, $spy->count);
        $this->assertSame(PlatformSmsRecipient::UNKNOWN, PlatformSmsRecipient::query()->where('platform_sms_campaign_id', $crashed->id)->sole()->status);
    }

    public function test_repeated_failures_stop_the_campaign_with_real_counts(): void
    {
        $spy = $this->spySms();
        $spy->ok = false;
        foreach (range(1, 25) as $i) {
            User::factory()->create(['complex_id' => null, 'role' => UserRole::Owner, 'is_active' => true, 'phone' => '0912100'.str_pad((string) $i, 4, '0', STR_PAD_LEFT)]);
        }
        $campaign = PlatformSmsCampaign::query()->create(['message' => 'پیام آزمایشی کمپین', 'audience' => 'all', 'scheduled_at' => now()]);

        (new SendPlatformSmsCampaign($campaign->id))->handle($spy);
        $campaign->refresh();
        $this->assertSame(PlatformSmsCampaign::STOPPED, $campaign->status);
        $this->assertSame(20, $campaign->failed);
        $this->assertSame(0, $campaign->delivered);
        $this->assertNotNull($campaign->error_summary);
    }

    public function test_a_scheduled_campaign_waits_can_be_cancelled_and_an_opt_out_is_respected(): void
    {
        Queue::fake();
        NotificationSetting::query()->create(['user_id' => $this->tenant->id, 'channel_key' => NotificationChannelKey::SmsReminder->value, 'enabled' => false]);
        $this->assertSame(3, $this->as($this->admin)->postJson('/api/v1/system/platform-sms/preview', ['audience' => 'all'])->json('count'));

        $id = $this->confirmed()->postJson('/api/v1/system/platform-sms', [...$this->smsBody(3), 'scheduled_at' => now()->addHour()->toDateTimeString()])->assertCreated()->json('id');
        Queue::assertNothingPushed();
        Artisan::call('platform-sms:dispatch');
        Queue::assertNothingPushed();

        $this->travel(2)->hours();
        Artisan::call('platform-sms:dispatch');
        Queue::assertPushed(SendPlatformSmsCampaign::class, 1);

        $this->as($this->admin)->postJson("/api/v1/system/platform-sms/{$id}/cancel", ['reason' => 'زمان عوض شد'])->assertOk();
        $spy = $this->spySms();
        (new SendPlatformSmsCampaign($id))->handle($spy);
        $this->assertSame(0, $spy->count);
        $this->as($this->admin)->postJson("/api/v1/system/platform-sms/{$id}/cancel", ['reason' => 'دوباره'])->assertStatus(409);
    }

    public function test_history_never_returns_phone_numbers(): void
    {
        $spy = $this->spySms();
        $campaign = PlatformSmsCampaign::query()->create(['message' => 'پیام بی‌شماره در سابقه', 'audience' => 'residents', 'scheduled_at' => now()]);
        (new SendPlatformSmsCampaign($campaign->id))->handle($spy);

        $this->assertStringNotContainsString('0912', (string) json_encode($this->as($this->admin)->getJson('/api/v1/system/platform-sms')->assertOk()->json()));
    }

    /* ── ابزار ─────────────────────────────────────────────────────────── */

    private function resident(string $phone, string $name, Unit $unit, UserRole $role, ResidentRelation $relation): User
    {
        $user = User::factory()->create(['complex_id' => $this->complex->id, 'role' => $role, 'is_active' => true, 'phone' => $phone, 'name' => $name]);
        app(TenureService::class)->open($unit, $user, $relation, 100, now()->subYear());

        return $user;
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function noticeBody(array $extra = []): array
    {
        return [...['title' => 'به‌روزرسانی ساکنا', 'body' => 'متن اطلاعیه‌ی رسمی', 'kind' => 'update', 'audience' => 'all'], ...$extra];
    }

    /** @param  array<string, mixed>  $extra */
    private function publishedNotice(array $extra = []): PlatformAnnouncement
    {
        $notice = new PlatformAnnouncement([...$this->noticeBody(), ...$extra]);
        $notice->forceFill(['status' => PlatformAnnouncement::PUBLISHED, 'publish_at' => $extra['publish_at'] ?? now()->subMinute()])->save();

        return $notice;
    }

    /** @return array<string, mixed> */
    private function smsBody(int $count): array
    {
        return ['message' => 'اطلاع‌رسانی خدمت ساکنا', 'audience' => 'all', 'confirm_count' => $count, 'not_promotional' => true];
    }

    private function confirmed(): static
    {
        return $this->as($this->admin)->withSession([PasswordConfirmation::KEY => now()->timestamp]);
    }

    private function spySms(): SmsManager
    {
        $spy = new class extends SmsManager
        {
            /** @var array<string, string> */
            public array $sent = [];

            public int $count = 0;

            public bool $ok = true;

            public function sendTemplate(string $phone, SmsTemplate $template, array $values): bool
            {
                $this->sent[$phone] = $template->render($values);
                $this->count++;

                return $this->ok;
            }

            public function sendCampaignText(string $phone, string $message): bool
            {
                $this->sent[$phone] = $message;
                $this->count++;

                return $this->ok;
            }

            public function isLogDriver(): bool
            {
                return true;
            }
        };
        $this->app->instance(SmsManager::class, $spy);

        return $spy;
    }

    private function as(User $user): static
    {
        $this->flushSession();

        return $this->actingAs(User::withoutGlobalScopes()->findOrFail($user->id));
    }
}
