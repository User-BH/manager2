<?php

namespace Tests\Feature;

use App\Enums\PlanTier;
use App\Enums\ResidentRelation;
use App\Enums\UserRole;
use App\Jobs\BuildPlatformExport;
use App\Models\AuditLog;
use App\Models\BlogPost;
use App\Models\BlogPostView;
use App\Models\Complex;
use App\Models\ComplexMembership;
use App\Models\Feedback;
use App\Models\Plan;
use App\Models\PlatformEvent;
use App\Models\PlatformExport;
use App\Models\Subscription;
use App\Models\SupportTicket;
use App\Models\Unit;
use App\Models\User;
use App\Services\Account\MembershipLedger;
use App\Services\Auth\PasswordConfirmation;
use App\Services\Blog\BlogViews;
use App\Services\System\PlatformEvents;
use App\Services\System\PlatformOverview;
use App\Services\System\PlatformRange;
use App\Services\System\SiteVisits;
use App\Services\Units\TenureService;
use App\Support\Jalali;
use App\Support\PrivateFiles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\TestPlans;
use Tests\TestCase;
use ZipArchive;

/**
 * پنلِ سوپر ادمین (۱۴/۹؛ سند ۴–۱۹، ۳۱–۳۳، ۳۸–۴۶، ۶۰–۶۲): نمای کلی با بازه، جزئیاتِ مجتمع و حساب، انتشارِ کارتِ پلن جدا از Entitlement، مرکزِ رویدادها، گزارش و خروجیِ کامل.
 */
class PlatformPanelTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $manager;

    private User $owner;

    private Complex $complex;

    private Unit $unit;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(PrivateFiles::name());

        $this->admin = User::factory()->create(['complex_id' => null, 'role' => UserRole::SuperAdmin, 'is_active' => true, 'phone' => '09120000950', 'name' => 'مدیر کل']);
        $this->complex = Complex::factory()->create(['name' => 'مجتمع نمونه', 'city' => 'تهران']);
        $this->manager = User::factory()->create(['complex_id' => $this->complex->id, 'role' => UserRole::ComplexAdmin, 'is_active' => true, 'phone' => '09120000951', 'name' => 'مدیر نمونه']);
        $this->unit = Unit::factory()->create(['complex_id' => $this->complex->id, 'unit_number' => '51']);
        $this->owner = User::factory()->create(['complex_id' => $this->complex->id, 'role' => UserRole::Owner, 'is_active' => true, 'phone' => '09120000952', 'name' => 'مالک نمونه']);
        app(TenureService::class)->open($this->unit, $this->owner, ResidentRelation::Owner, 100, now()->subYear());
    }

    /* ── دسترسی ───────────────────────────────────────────────────────── */

    public function test_every_panel_route_is_only_for_the_super_admin(): void
    {
        $plan = $this->plan(PlanTier::Advanced);
        foreach ([
            '/api/v1/system/overview', '/api/v1/system/stats/report', '/api/v1/system/stats/export', '/api/v1/system/events',
            "/api/v1/system/complexes/{$this->complex->id}/details", "/api/v1/system/complexes/{$this->complex->id}/information",
            "/api/v1/system/complexes/{$this->complex->id}/people", "/api/v1/system/complexes/{$this->complex->id}/people/{$this->owner->id}/unit",
            "/api/v1/system/members/{$this->owner->id}/details", '/api/v1/system/pricing', '/api/v1/system/purchases', '/api/v1/system/purchases/overview', '/api/v1/system/platform-exports',
        ] as $path) {
            $this->as($this->manager)->getJson($path)->assertForbidden();
            $this->as($this->owner)->getJson($path)->assertForbidden();
            $this->as($this->admin)->get($path, ['Accept' => 'application/json'])->assertOk();
        }
    }

    /* ── نمای کلی ─────────────────────────────────────────────────────── */

    public function test_the_overview_has_all_its_defined_cards_and_follows_the_range(): void
    {
        // پیش‌فرض چند کارت بیشتر نشان نمی‌دهد؛ این‌جا همه روشن‌اند
        $widgets = $this->as($this->admin)->getJson('/api/v1/dashboard/preferences')->assertOk()->json('widgets');
        $this->as($this->admin)->putJson('/api/v1/dashboard/preferences', ['widgets' => array_map(fn (array $w): array => ['key' => $w['key'], 'visible' => true], $widgets)])->assertOk();
        $cards = fn (string $query) => collect($this->as($this->admin)->getJson('/api/v1/system/overview?'.$query)->assertOk()->json('cards'))->keyBy('key');

        $this->as($this->admin)->getJson('/api/v1/system/overview?range=bad')->assertStatus(422);
        $this->as($this->admin)->getJson('/api/v1/system/overview?range=custom')->assertStatus(422);

        $all = $cards('range=30d');
        $this->assertCount(20, $all);
        foreach ($all as $card) {
            $this->assertNotSame('', $card['definition'], $card['key']);
            $this->assertStringStartsWith('/', $card['link'], $card['key']);
        }
        $this->assertSame(1, $all['complexes_total']['value']);

        // بازه: حسابی که ۴۰ روز پیش ساخته شده در ۳۰ روز نیست و در بازه‌ی دلخواه هست
        $before = $all['users_registered']['value'];
        $old = User::factory()->create(['complex_id' => null, 'role' => UserRole::Owner, 'phone' => '09120000953']);
        $old->forceFill(['created_at' => now()->subDays(40)])->save();
        $this->assertSame($before, $cards('range=30d')['users_registered']['value']);
        $this->assertSame(1, $cards('range=custom&from='.now()->subDays(41)->toDateString().'&to='.now()->subDays(39)->toDateString())['users_registered']['value']);
    }

    public function test_active_means_recently_seen_and_demo_data_is_not_counted(): void
    {
        User::query()->update(['last_seen_at' => null]);
        Complex::factory()->create(['is_demo' => true]);
        $this->owner->forceFill(['last_seen_at' => now()->subDay()])->save();
        $this->manager->forceFill(['last_seen_at' => now()->subDays(60)])->save();

        $cards = collect(app(PlatformOverview::class)->cards(PlatformRange::make('30d'), $this->admin))->keyBy('key');
        $this->assertSame(1, $cards['users_active']['value']);
        $this->assertSame(1, $cards['complexes_total']['value']);
    }

    /** «جزئیات ۷»، بندِ ۶: هدیه فروش نیست، و بازدید و زمانِ پاسخ عددِ واقعی دارند. */
    public function test_the_report_counts_real_sales_visits_and_reply_time(): void
    {
        $plan = $this->plan(PlanTier::Professional);
        $row = ['complex_id' => $this->complex->id, 'plan_id' => $plan->id, 'plan' => 'pro', 'status' => 'active', 'method' => 'manual', 'amount' => 900000, 'months' => 1, 'starts_at' => now(), 'ends_at' => now()->addMonth(), 'paid_at' => now()];
        (new Subscription($row))->save();
        $report = fn () => $this->as($this->admin)->getJson('/api/v1/system/stats/report?range=30d')->assertOk();
        $this->assertSame(0, $report()->json('sales.success'));
        $this->assertNull($report()->json('operations.avgFirstResponse'));

        // همان ردیف با روشِ آنلاین؛ نگهبانِ مدل فقط پرداختِ واقعی را می‌پذیرد، پس مستقیم
        DB::table('subscriptions')->insert([...$row, 'method' => 'online', 'created_at' => now(), 'updated_at' => now()]);
        $ticket = new SupportTicket(['title' => 'تیکت', 'topic' => 'other']);
        $ticket->forceFill(['user_id' => $this->owner->id, 'status' => 'answered', 'priority' => 'normal', 'last_activity_at' => now(), 'created_at' => now()->subMinutes(90)])->save();
        foreach ([['internal', 85], ['public', 30], ['public', 5]] as [$visibility, $ago]) {
            DB::table('support_ticket_messages')->insert(['support_ticket_id' => $ticket->id, 'author_id' => $this->admin->id, 'kind' => 'reply', 'visibility' => $visibility, 'from_staff' => true, 'body' => 'پاسخ', 'created_at' => now()->subMinutes($ago), 'updated_at' => now()]);
        }

        $data = $report();
        $this->assertSame(1, $data->json('sales.success'));
        $this->assertEquals(9000000, $data->json('sales.revenue'));
        $this->assertEquals(9000000, $data->json('sales.average'));
        $this->assertSame($plan->name, $data->json('sales.byPlan.0.plan'));
        $this->assertSame([60, '۱ ساعت'], [$data->json('operations.avgFirstResponse'), $data->json('operations.avgFirstResponseLabel')]);
        $this->assertSame([0, 0], [$data->json('views.pageViews'), $data->json('views.uniqueVisitors')]);
    }

    /** بازدید فقط برای صفحه‌ی HTML ِ مرورگر؛ ربات، API و خودِ سوپر ادمین نه. IP ذخیره نمی‌شود. */
    public function test_page_visits_are_counted_without_bots_or_raw_addresses(): void
    {
        $visit = fn (string $path, string $agent, string $ip) => $this->withServerVariables(['REMOTE_ADDR' => $ip])->withHeaders(['User-Agent' => $agent])->get($path);
        $visit('/support', 'Mozilla/5.0 Chrome', '10.0.0.1')->assertOk();
        $visit('/support', 'Mozilla/5.0 Chrome', '10.0.0.1')->assertOk();
        $visit('/login', 'Mozilla/5.0 Safari', '10.0.0.2')->assertOk();
        $visit('/support', 'Googlebot/2.1', '10.0.0.3')->assertOk();
        $visit('/robots.txt', 'Mozilla/5.0 Chrome', '10.0.0.4');
        $this->withHeaders(['User-Agent' => 'Mozilla/5.0 Chrome'])->getJson('/api/v1/plans');
        $this->as($this->admin)->withHeaders(['User-Agent' => 'Mozilla/5.0 Edge'])->get('/support')->assertOk();

        $views = SiteVisits::between(now(Jalali::zone())->toDateString(), now(Jalali::zone())->toDateString());
        $this->assertSame(['pageViews' => 3, 'uniqueVisitors' => 2], $views);
        $this->assertStringNotContainsString('10.0.0', (string) json_encode(DB::table('site_visits')->get()));
    }

    public function test_the_report_exports_with_safe_cells_and_a_private_response(): void
    {
        $xlsx = $this->as($this->admin)->get('/api/v1/system/stats/export?range=7d&format=xlsx')->assertOk();
        $this->assertStringContainsString('attachment', (string) $xlsx->headers->get('content-disposition'));
        $pdf = $this->as($this->admin)->get('/api/v1/system/stats/export?range=7d&format=pdf')->assertOk();
        $this->assertSame('application/pdf', $pdf->headers->get('content-type'));
        $this->assertSame(2, AuditLog::query()->where('action', 'platform.report_exported')->count());
    }

    /* ── جزئیات ───────────────────────────────────────────────────────── */

    /** «جزئیات ۷»، بندِ ۲: «نمای کلی» ِ مجتمع — همان فرمِ مدیر، فقط خواندنی، و فهرستِ مدیر و واحدها. */
    public function test_the_complex_overview_shows_the_managers_form_and_everyone_in_it(): void
    {
        $this->as($this->admin)->getJson("/api/v1/system/complexes/{$this->complex->id}/details")->assertOk()->assertJsonPath('name', 'مجتمع نمونه');
        $form = $this->as($this->admin)->getJson("/api/v1/system/complexes/{$this->complex->id}/information")->assertOk()->json();
        $this->assertEquals($this->as($this->manager)->getJson('/api/v1/complex/information')->assertOk()->json(), $form);
        $this->assertSame(1, AuditLog::query()->where('action', 'system.complex_viewed')->count());

        // واحدِ ۹ پیش از ۵۱ و ۵۱ پیش از ۱۰۰؛ مدیر همیشه اول
        foreach (['100', '9'] as $i => $number) {
            $unit = Unit::factory()->create(['complex_id' => $this->complex->id, 'unit_number' => $number]);
            $tenant = User::factory()->create(['complex_id' => $this->complex->id, 'role' => UserRole::Tenant, 'is_active' => true, 'phone' => '0912000096'.$i, 'name' => 'مستأجر '.$number]);
            app(TenureService::class)->open($unit, $tenant, ResidentRelation::Tenant, 100, now()->subYear());
        }
        $people = fn (string $query = '') => collect($this->as($this->admin)->getJson("/api/v1/system/complexes/{$this->complex->id}/people{$query}")->assertOk()->json('data'))
            ->map(fn (array $p) => $p['name'].' · '.$p['roleLabel'].' · '.$p['unitNumber'])->all();
        $this->assertSame(['مدیر نمونه · مدیر · ', 'مستأجر 9 · مستأجر · 9', 'مالک نمونه · مالک · 51', 'مستأجر 100 · مستأجر · 100'], $people());
        $this->assertSame(['مدیر نمونه · مدیر · '], $people('?filter=managers'));
        $this->assertSame(['مالک نمونه · مالک · 51'], $people('?filter=owners'));
        $this->assertCount(2, $people('?filter=tenants'));
        $this->assertCount(3, $people('?filter=units'));
        $this->assertSame(['مالک نمونه · مالک · 51'], $people('?q=09120000952'));
        $this->assertSame(['مالک نمونه · مالک · 51'], $people('?q='.urlencode('مالك نمونه')));

        $unit = $this->as($this->admin)->getJson("/api/v1/system/complexes/{$this->complex->id}/people/{$this->owner->id}/unit")->assertOk()->json();
        $this->assertSame('مالک نمونه', $unit['person']['name']);
        $mine = $this->as($this->owner)->getJson('/api/v1/my-unit/information')->assertOk()->json();
        unset($unit['person']);
        $this->assertEquals($mine, $unit);

        $this->assertSame([$this->complex->id], array_column($this->as($this->admin)->getJson('/api/v1/system/complexes?q='.urlencode('مدیر نمونه'))->assertOk()->json('data'), 'id'));
        $stranger = User::factory()->create(['complex_id' => null, 'role' => UserRole::Owner]);
        $this->as($this->admin)->getJson("/api/v1/system/complexes/{$this->complex->id}/people/{$stranger->id}/unit")->assertNotFound();
        $this->as($this->admin)->getJson('/api/v1/system/complexes/999999/details')->assertNotFound();
    }

    public function test_the_complex_list_filters_combine_on_the_server(): void
    {
        $other = Complex::factory()->create(['name' => 'برج تجاری', 'type' => 'commercial']);
        $other->forceFill(['is_active' => false])->save();
        $ids = fn (string $query) => array_column($this->as($this->admin)->getJson('/api/v1/system/complexes?'.$query)->assertOk()->json('data'), 'id');

        $this->assertSame([$other->id], $ids('q='.urlencode('تجاری')));
        $this->assertSame([$other->id], $ids('type=commercial'));
        $this->assertSame([$other->id], $ids('status=suspended'));
        $this->assertSame([], $ids('type=commercial&status=active'));
        $this->assertSame([$this->complex->id], $ids('q='.$this->complex->id));
        $this->assertSame([$this->complex->id], $ids('q=09120000951'));
    }

    /** بندِ ۳: همه‌ی «اطلاعات کاربر» و مجتمع‌هایش؛ رمز درهم‌ریخته است و فقط بود و نبودش گفته می‌شود. */
    public function test_the_account_page_shows_the_profile_and_every_complex_without_the_password(): void
    {
        $this->owner->forceFill(['password' => 'سری', 'username' => 'alirezaei'])->save();
        $second = Complex::factory()->create(['name' => 'برج دوم', 'type' => 'commercial']);
        app(MembershipLedger::class)->start($this->owner, $second, UserRole::Tenant, ComplexMembership::SOURCE_DIRECT, activate: false);

        $response = $this->as($this->admin)->getJson("/api/v1/system/members/{$this->owner->id}/details")->assertOk();
        $this->assertSame('09120000952', $response->json('profile.phone'));
        $this->assertSame('alirezaei', $response->json('profile.username'));
        $this->assertTrue($response->json('passwordSet'));
        foreach (['firstName', 'lastName', 'nationalId', 'birthDate'] as $key) {
            $this->assertArrayHasKey($key, $response->json('profile'), $key);
        }
        $this->assertSame([['برج دوم', 'مستاجر', 'تجاری'], ['مجتمع نمونه', 'مالک', 'مسکونی']], array_map(fn (array $c) => [$c['name'], $c['roleLabel'], $c['typeLabel']], $response->json('complexes')));

        $text = (string) json_encode($response->json(), JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString((string) $this->owner->fresh()?->password, $text);
        $this->assertStringNotContainsString('remember_token', $text);
        $this->assertSame(1, AuditLog::query()->where('action', 'system.member_viewed')->count());
    }

    /* ── audit ────────────────────────────────────────────────────────── */

    public function test_every_audit_row_carries_the_request_id(): void
    {
        $this->as($this->admin)->getJson("/api/v1/system/complexes/{$this->complex->id}/information", ['X-Request-Id' => 'abc-123'])->assertOk();
        $this->assertNotNull(AuditLog::query()->where('action', 'system.complex_viewed')->sole()->getAttribute('request_id'));
    }

    /* ── مرکزِ رویدادها ───────────────────────────────────────────────── */

    public function test_real_actions_create_one_event_each_and_demo_events_stay_on_their_side(): void
    {
        $complex = Complex::factory()->create(['name' => 'جدید']);
        Complex::factory()->create(['is_demo' => true, 'name' => 'آزمایشی']);
        $this->assertSame(1, PlatformEvent::query()->where('type', 'complex.created')->where('subject_id', $complex->id)->count());
        $this->assertTrue(PlatformEvent::query()->where('title', 'like', '%آزمایشی%')->sole()->is_demo);
        $this->assertNotContains('مجتمع جدید: آزمایشی', array_column($this->as($this->admin)->getJson('/api/v1/system/events')->assertOk()->json('data'), 'title'));

        // تکرارِ همان رخداد اعلانِ تازه نمی‌سازد
        PlatformEvents::record('backup.failed', PlatformEvent::CRITICAL, 'الف', null, null, null, null, 'same-key');
        PlatformEvents::record('backup.failed', PlatformEvent::CRITICAL, 'الف', null, null, null, null, 'same-key');
        $this->assertSame(1, PlatformEvent::query()->where('dedupe_key', 'same-key')->count());
    }

    public function test_events_filter_and_read_and_hide_only_for_this_admin(): void
    {
        $other = User::factory()->create(['complex_id' => null, 'role' => UserRole::SuperAdmin, 'is_active' => true, 'phone' => '09120000954']);
        PlatformEvent::query()->delete();
        PlatformEvents::record('backup.failed', PlatformEvent::CRITICAL, 'بکاپ شکست خورد', null, '/system/backup');
        PlatformEvents::record('feedback.received', PlatformEvent::INFO, 'بازخورد جدید', null, '/system/feedback');
        $critical = PlatformEvent::query()->where('severity', PlatformEvent::CRITICAL)->sole();

        $this->assertSame(['بکاپ شکست خورد'], array_column($this->as($this->admin)->getJson('/api/v1/system/events?severity=critical')->assertOk()->json('data'), 'title'));
        $this->assertSame(['بازخورد جدید'], array_column($this->as($this->admin)->getJson('/api/v1/system/events?type=feedback.received')->json('data'), 'title'));
        $this->assertSame(['بازخورد جدید'], array_column($this->as($this->admin)->getJson('/api/v1/system/events?q='.urlencode('بازخورد'))->json('data'), 'title'));

        $this->as($this->admin)->postJson("/api/v1/system/events/{$critical->id}/read")->assertOk();
        $this->assertSame(['بازخورد جدید'], array_column($this->as($this->admin)->getJson('/api/v1/system/events?unread=1')->json('data'), 'title'));

        $this->as($this->admin)->postJson("/api/v1/system/events/{$critical->id}/hide")->assertOk();
        $this->assertCount(1, $this->as($this->admin)->getJson('/api/v1/system/events')->json('data'));
        $this->assertCount(2, $this->as($other)->getJson('/api/v1/system/events')->json('data'), 'حذف فقط برای همان مدیر.');
        $this->assertNotNull(PlatformEvent::find($critical->id));

        // زنگوله و صفحه یک صندوق‌اند: عددشان یکی است و «خواندن همه» در هر کدام دیگری را صفر می‌کند («جزئیات ۷»، بندهای ۴ و ۸)
        $bell = $this->as($other)->getJson('/api/v1/notifications?limit=5')->assertOk();
        $this->assertSame([2, ['event', 'event']], [$bell->json('unreadCount'), array_column($bell->json('items'), 'kind')]);
        $this->assertContains('/system/backup', array_column($bell->json('items'), 'link'));

        $cards = collect(app(PlatformOverview::class)->cards(PlatformRange::make('30d'), $other))->keyBy('key');
        $this->assertSame(1, $cards['events_important']['value']);

        $this->as($other)->postJson('/api/v1/notifications/read-all')->assertOk()->assertJsonPath('unreadCount', 0);
        $this->assertSame([], $this->as($other)->getJson('/api/v1/system/events?unread=1')->json('data'));
        PlatformEvents::record('feedback.received', PlatformEvent::INFO, 'بازخورد دوم');
        $this->as($other)->postJson('/api/v1/system/events/read-all')->assertOk()->assertJsonPath('unreadCount', 0);
        $this->assertSame(0, $this->as($other)->getJson('/api/v1/notifications')->json('unreadCount'));

        $this->as($other)->postJson('/api/v1/system/events/clear')->assertOk()->assertJsonPath('unreadCount', 0);
        $this->assertSame([], $this->as($other)->getJson('/api/v1/system/events')->json('data'));
        $this->assertCount(2, $this->as($this->admin)->getJson('/api/v1/system/events')->json('data'), 'پاک کردن فقط برای همان مدیر.');
    }

    /* ── بازدیدِ مقاله ────────────────────────────────────────────────── */

    /** روزِ بازدید به وقتِ تهران است: بینِ نیمه‌شبِ تهران و نیمه‌شبِ UTC هم همان امروز شمرده می‌شود (۱۴/۱۱) */
    public function test_a_view_after_tehran_midnight_stays_in_the_report_range(): void
    {
        $this->travelTo(now()->setTimezone('UTC')->startOfDay()->addHours(21));
        $post = BlogPost::query()->create(['title' => 'مقاله', 'slug' => 'nimeshab', 'body' => 'متن', 'body_html' => '<p>متن</p>', 'search_text' => 'متن', 'status' => 'published', 'published_at' => now()]);
        app(BlogViews::class)->record(Request::create('/blog/nimeshab', 'GET', [], [], [], ['HTTP_USER_AGENT' => 'Mozilla/5.0 Chrome', 'REMOTE_ADDR' => '10.1.1.9']), 'nimeshab');

        $this->assertSame(1, (int) BlogPostView::query()->where('blog_post_id', $post->id)->sum('views'));
        $this->assertSame(1, $this->as($this->admin)->getJson('/api/v1/system/stats/report?range=today')->json('views.blogViews'));
    }

    public function test_a_view_is_counted_once_and_bots_are_not_counted(): void
    {
        $post = BlogPost::query()->create(['title' => 'مقاله', 'slug' => 'maghale', 'body' => 'متن', 'body_html' => '<p>متن</p>', 'search_text' => 'متن', 'status' => 'published', 'published_at' => now()->subDay()]);
        $views = app(BlogViews::class);
        $browser = fn () => Request::create('/blog/maghale', 'GET', [], [], [], ['HTTP_USER_AGENT' => 'Mozilla/5.0 Chrome', 'REMOTE_ADDR' => '10.0.0.1']);

        $views->record($browser(), 'maghale');
        $views->record($browser(), 'maghale');
        $views->record(Request::create('/blog/maghale', 'GET', [], [], [], ['HTTP_USER_AGENT' => 'Googlebot', 'REMOTE_ADDR' => '10.0.0.2']), 'maghale');
        $views->record(Request::create('/blog/maghale', 'GET', [], [], [], ['HTTP_USER_AGENT' => 'Mozilla/5.0 Safari', 'REMOTE_ADDR' => '10.0.0.3']), 'maghale');

        $this->assertSame(2, (int) BlogPostView::query()->where('blog_post_id', $post->id)->sum('views'));
        $this->assertSame(2, $this->as($this->admin)->getJson('/api/v1/system/stats/report?range=7d')->json('views.blogViews'));
        $row = collect($this->as($this->admin)->getJson('/api/v1/system/blog/posts')->assertOk()->json('data'))->firstWhere('id', $post->id);
        $this->assertSame(2, $row['views']);
        $this->assertSame(2, $row['views30d']);
    }

    /* ── خروجیِ کامل ──────────────────────────────────────────────────── */

    public function test_a_full_export_has_a_manifest_and_checksums_and_no_secrets(): void
    {
        Queue::fake();
        $this->as($this->manager)->postJson('/api/v1/system/platform-exports')->assertForbidden();
        $this->as($this->admin)->postJson('/api/v1/system/platform-exports')->assertStatus(403)->assertJsonPath('code', 'auth.reauth_required');

        $id = $this->confirmed()->postJson('/api/v1/system/platform-exports')->assertCreated()->json('id');
        Queue::assertPushed(BuildPlatformExport::class, 1);
        $this->confirmed()->postJson('/api/v1/system/platform-exports')->assertStatus(409);
        Feedback::query()->count();

        $job = new BuildPlatformExport($id);
        $job->handle();
        $job->handle();

        $export = PlatformExport::query()->findOrFail($id);
        $this->assertSame(PlatformExport::COMPLETED, $export->status);
        $this->assertNotNull($export->checksum);
        $this->assertNotNull($export->expires_at);

        $copy = tempnam(sys_get_temp_dir(), 'pexpt');
        file_put_contents($copy, Storage::disk(PrivateFiles::name())->get((string) $export->path));
        $this->assertSame($export->checksum, hash_file('sha256', $copy));
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($copy) === true);
        $manifest = json_decode((string) $zip->getFromName('manifest.json'), true);
        $this->assertSame('export', $manifest['kind']);
        $this->assertNotEmpty($manifest['schemaVersion']);

        $all = '';
        foreach ($manifest['files'] as $file) {
            $body = (string) $zip->getFromName($file['file']);
            $this->assertSame($file['sha256'], hash('sha256', $body), $file['file']);
            $all .= $body;
        }
        $zip->close();
        @unlink($copy);

        foreach (['password', 'remember_token', 'two_factor', 'iban', 'gateway_config', 'api_key'] as $secret) {
            $this->assertStringNotContainsString($secret, $all, $secret);
        }
        $this->assertStringContainsString('09120000952', $all);
    }

    public function test_download_needs_reauth_and_an_expired_export_is_gone(): void
    {
        Queue::fake();
        $id = $this->confirmed()->postJson('/api/v1/system/platform-exports')->json('id');
        (new BuildPlatformExport($id))->handle();

        $this->as($this->admin)->get("/api/v1/system/platform-exports/{$id}/download", ['Accept' => 'application/json'])->assertStatus(403);
        $this->as($this->manager)->get("/api/v1/system/platform-exports/{$id}/download", ['Accept' => 'application/json'])->assertForbidden();
        $this->confirmed()->get("/api/v1/system/platform-exports/{$id}/download")->assertOk();
        $this->assertSame(1, AuditLog::query()->where('action', 'platform_export.downloaded')->count());

        $path = (string) PlatformExport::query()->findOrFail($id)->path;
        $this->travel(8)->days();
        $this->confirmed()->get("/api/v1/system/platform-exports/{$id}/download")->assertNotFound();
        Artisan::call('platform-exports:prune');
        Storage::disk(PrivateFiles::name())->assertMissing($path);
        $this->assertSame(PlatformExport::EXPIRED, PlatformExport::query()->findOrFail($id)->status);
    }

    public function test_csv_cells_cannot_inject_formulas(): void
    {
        Queue::fake();
        $this->complex->forceFill(['name' => '=HYPERLINK("http://evil")'])->save();
        $id = $this->confirmed()->postJson('/api/v1/system/platform-exports')->json('id');
        (new BuildPlatformExport($id))->handle();

        $copy = tempnam(sys_get_temp_dir(), 'pexpt');
        file_put_contents($copy, Storage::disk(PrivateFiles::name())->get((string) PlatformExport::query()->findOrFail($id)->path));
        $zip = new ZipArchive;
        $zip->open($copy);
        $csv = (string) $zip->getFromName('complexes.csv');
        $zip->close();
        @unlink($copy);
        $this->assertStringNotContainsString(',=HYPERLINK', $csv);
        $this->assertStringContainsString("'=HYPERLINK", $csv);
    }

    /* ── ابزار ─────────────────────────────────────────────────────────── */

    private function plan(PlanTier $tier): Plan
    {
        return TestPlans::create(['name' => 'پلن '.$tier->label(), 'slug' => 'test-'.$tier->value, 'tier' => $tier->value, 'price' => 100000]);
    }

    private function confirmed(): static
    {
        return $this->as($this->admin)->withSession([PasswordConfirmation::KEY => now()->timestamp]);
    }

    private function as(User $user): static
    {
        $this->flushSession();

        return $this->actingAs(User::withoutGlobalScopes()->findOrFail($user->id));
    }
}
