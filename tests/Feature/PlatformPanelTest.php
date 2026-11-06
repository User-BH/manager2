<?php

namespace Tests\Feature;

use App\Enums\Feature;
use App\Enums\PlanTier;
use App\Enums\ResidentRelation;
use App\Enums\UserRole;
use App\Jobs\BuildPlatformExport;
use App\Models\AuditLog;
use App\Models\BlogPost;
use App\Models\BlogPostView;
use App\Models\Complex;
use App\Models\Feedback;
use App\Models\Plan;
use App\Models\PlanCardVersion;
use App\Models\PlanPrice;
use App\Models\PlatformEvent;
use App\Models\PlatformExport;
use App\Models\SettlementAccount;
use App\Models\Subscription;
use App\Models\SupportTicket;
use App\Models\Unit;
use App\Models\User;
use App\Services\Auth\PasswordConfirmation;
use App\Services\Blog\BlogViews;
use App\Services\Subscription\Entitlements;
use App\Services\System\PlatformEvents;
use App\Services\System\PlatformOverview;
use App\Services\System\PlatformRange;
use App\Services\Units\TenureService;
use App\Support\PlanCatalog;
use App\Support\PrivateFiles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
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
            "/api/v1/system/complexes/{$this->complex->id}/details", "/api/v1/system/complexes/{$this->complex->id}/units",
            "/api/v1/system/members/{$this->owner->id}/details", "/api/v1/system/plans/{$plan->id}/card", '/api/v1/system/platform-exports',
        ] as $path) {
            $this->as($this->manager)->getJson($path)->assertForbidden();
            $this->as($this->owner)->getJson($path)->assertForbidden();
            $this->as($this->admin)->get($path, ['Accept' => 'application/json'])->assertOk();
        }
    }

    /* ── نمای کلی ─────────────────────────────────────────────────────── */

    public function test_the_overview_has_all_twenty_defined_cards_and_follows_the_range(): void
    {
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

    public function test_plan_money_stays_separate_and_unmeasured_values_are_never_invented(): void
    {
        $plan = $this->plan(PlanTier::Professional);
        $sub = new Subscription(['complex_id' => $this->complex->id, 'plan_id' => $plan->id, 'plan' => 'pro', 'status' => 'active', 'method' => 'manual', 'amount' => 900000, 'months' => 1, 'starts_at' => now(), 'ends_at' => now()->addMonth(), 'paid_at' => now()]);
        $sub->save();

        $report = $this->as($this->admin)->getJson('/api/v1/system/stats/report?range=30d')->assertOk();
        $this->assertSame(1, $report->json('sales.success'));
        $this->assertEquals(900000, $report->json('sales.revenue'));
        $this->assertEquals(900000, $report->json('sales.average'));
        $this->assertSame($plan->name, $report->json('sales.byPlan.0.plan'));
        $this->assertNull($report->json('views.uniqueVisitors'));
        $this->assertNull($report->json('views.pageViews'));
        $this->assertNull($report->json('operations.avgFirstResponse'));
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

    public function test_the_complex_page_reads_canonical_data_and_masks_the_iban(): void
    {
        SettlementAccount::query()->withoutGlobalScopes()->insert(['complex_id' => $this->complex->id, 'iban' => 'IR820540102680020817909002', 'holder_name' => 'صاحب حساب', 'status' => 'approved', 'created_at' => now(), 'updated_at' => now()]);
        $response = $this->as($this->admin)->getJson("/api/v1/system/complexes/{$this->complex->id}/details")->assertOk();

        $this->assertSame('مجتمع نمونه', $response->json('identity.name'));
        $this->assertSame(1, $response->json('structure.units'));
        $this->assertSame(1, $response->json('structure.occupied'));
        $this->assertSame(0, $response->json('structure.vacant'));
        $this->assertSame('مدیر نمونه', $response->json('managers.0.name'));
        $this->assertStringNotContainsString('0817909002', (string) $response->json('settlement.iban'));
        $this->assertStringNotContainsString('IR820540102680020817909002', $response->getContent());
        $this->assertSame(1, AuditLog::query()->where('action', 'system.complex_viewed')->count());
        $this->assertSame([$this->complex->id], array_column($this->as($this->admin)->getJson('/api/v1/system/complexes?q='.urlencode('مدیر نمونه'))->assertOk()->json('data'), 'id'));

        $units = $this->as($this->admin)->getJson("/api/v1/system/complexes/{$this->complex->id}/units")->assertOk();
        $this->assertSame('51', $units->json('data.0.number'));
        $this->assertSame('مالک نمونه', $units->json('data.0.residents.0.name'));
        $this->assertSame('مالک', $units->json('data.0.residents.0.relation'));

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

    public function test_the_account_page_shows_history_without_secrets_or_private_messages(): void
    {
        $this->owner->forceFill(['password' => 'سری'])->save();
        $ticket = new SupportTicket(['title' => 'تیکت نمونه', 'topic' => 'other']);
        $ticket->forceFill(['user_id' => $this->owner->id, 'status' => 'new', 'priority' => 'normal', 'last_activity_at' => now()])->save();

        $response = $this->as($this->admin)->getJson("/api/v1/system/members/{$this->owner->id}/details")->assertOk();
        $this->assertSame('مجتمع نمونه', $response->json('memberships.0.complex'));
        $this->assertTrue($response->json('memberships.0.isCurrent'));
        $this->assertSame('51', $response->json('units.0.unit'));
        $this->assertSame('تیکت نمونه', $response->json('tickets.0.title'));

        $text = (string) json_encode($response->json(), JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString('password', $text);
        $this->assertStringNotContainsString('remember_token', $text);
        $this->assertArrayNotHasKey('messages', $response->json());
        $this->assertSame(1, AuditLog::query()->where('action', 'system.member_viewed')->count());
    }

    /* ── audit ────────────────────────────────────────────────────────── */

    public function test_every_audit_row_carries_the_request_id(): void
    {
        $this->as($this->admin)->getJson("/api/v1/system/complexes/{$this->complex->id}/details", ['X-Request-Id' => 'abc-123'])->assertOk();
        $this->assertNotNull(AuditLog::query()->where('action', 'system.complex_viewed')->sole()->getAttribute('request_id'));
    }

    /* ── کارتِ پلن ────────────────────────────────────────────────────── */

    public function test_a_card_goes_from_draft_to_published_and_the_buyer_sees_it_only_after_publishing(): void
    {
        $plan = $this->plan(PlanTier::Professional);
        $original = PlanCatalog::card($plan->fresh())['name'];

        $this->as($this->admin)->putJson("/api/v1/system/plans/{$plan->id}/card", $this->cardBody(['title' => 'حرفه‌ای ویژه']))->assertOk();
        $this->assertSame($original, PlanCatalog::card($plan->fresh())['name'], 'پیش‌نویس به خریدار نمی‌رسد.');

        // انتشار تأییدِ دوباره می‌خواهد
        $this->as($this->admin)->postJson("/api/v1/system/plans/{$plan->id}/card/publish")->assertStatus(403);
        $this->confirmed()->postJson("/api/v1/system/plans/{$plan->id}/card/publish")->assertOk();

        $card = PlanCatalog::card($plan->fresh());
        $this->assertSame('حرفه‌ای ویژه', $card['name']);
        $this->assertSame('پیشنهادی', $card['badge']);
        $this->assertSame(1, AuditLog::query()->where('action', 'plan_card.published')->count());

        // نسخه‌ی تازه، نسخه‌ی قبلی بایگانی
        $this->as($this->admin)->putJson("/api/v1/system/plans/{$plan->id}/card", $this->cardBody(['title' => 'نسخه دو']))->assertOk();
        $this->confirmed()->postJson("/api/v1/system/plans/{$plan->id}/card/publish")->assertOk();
        $this->assertSame(['published', 'archived'], PlanCardVersion::query()->where('plan_id', $plan->id)->orderByDesc('number')->pluck('status')->all());
        $this->confirmed()->postJson("/api/v1/system/plans/{$plan->id}/card/publish")->assertStatus(409);
    }

    public function test_removing_a_line_from_the_card_never_changes_real_access_or_past_orders(): void
    {
        $plan = $this->plan(PlanTier::Professional);
        TestPlans::subscribe($this->complex, PlanTier::Professional);
        $subscription = Subscription::withoutGlobalScopes()->where('complex_id', $this->complex->id)->firstOrFail();
        $amount = (float) $subscription->amount;
        $activePlan = $subscription->plan_id;
        $this->assertTrue(app(Entitlements::class)->allows($this->complex, Feature::BuildingFund));

        $target = Plan::query()->findOrFail($activePlan);
        $this->as($this->admin)->putJson("/api/v1/system/plans/{$target->id}/card", ['title' => 'کارت کوتاه', 'items' => ['units', 'sms']])->assertOk();
        $this->confirmed()->postJson("/api/v1/system/plans/{$target->id}/card/publish")->assertOk();

        $this->assertNotContains(Feature::BuildingFund->label(), PlanCatalog::capabilities($target->fresh()));
        $this->assertTrue(app(Entitlements::class)->allows($this->complex->fresh(), Feature::BuildingFund));
        $this->assertEquals($amount, (float) $subscription->fresh()->amount);
        $this->assertNotNull($plan->id);
    }

    public function test_a_card_cannot_promise_what_the_plan_lacks_or_list_a_line_twice(): void
    {
        $plan = $this->plan(PlanTier::Basic);
        $this->as($this->admin)->putJson("/api/v1/system/plans/{$plan->id}/card", $this->cardBody(['items' => ['units', Feature::Contracts->value]]))->assertStatus(422)->assertJsonValidationErrors('items');
        $this->as($this->admin)->putJson("/api/v1/system/plans/{$plan->id}/card", $this->cardBody(['items' => ['units', 'نامعلوم']]))->assertStatus(422);
        $this->as($this->admin)->putJson("/api/v1/system/plans/{$plan->id}/card", $this->cardBody(['items' => ['units', 'units']]))->assertStatus(422);

        $legacy = Plan::query()->create(['name' => 'قدیمی', 'slug' => 'old-plan', 'price' => 1000, 'months' => 1, 'unit_limit' => 10, 'real_gateway' => false, 'excel_export' => false, 'is_active' => true]);
        $this->as($this->admin)->putJson("/api/v1/system/plans/{$legacy->id}/card", $this->cardBody(['items' => ['units']]))->assertStatus(422);
        $this->assertSame(0, PlanCardVersion::query()->count());
    }

    public function test_a_plan_without_an_active_price_is_not_published(): void
    {
        $plan = $this->plan(PlanTier::Professional);
        PlanPrice::query()->where('plan_id', $plan->id)->update(['is_active' => false]);
        $this->as($this->admin)->putJson("/api/v1/system/plans/{$plan->id}/card", $this->cardBody())->assertOk();
        $this->confirmed()->postJson("/api/v1/system/plans/{$plan->id}/card/publish")->assertStatus(422);
        $this->assertSame('draft', PlanCardVersion::query()->sole()->status);
    }

    /* ── مرکزِ رویدادها ───────────────────────────────────────────────── */

    public function test_real_actions_create_one_event_each_and_demo_data_creates_none(): void
    {
        $complex = Complex::factory()->create(['name' => 'تازه']);
        Complex::factory()->create(['is_demo' => true, 'name' => 'آزمایشی']);
        $this->assertSame(1, PlatformEvent::query()->where('type', 'complex.created')->where('subject_id', $complex->id)->count());
        $this->assertSame(0, PlatformEvent::query()->where('title', 'like', '%آزمایشی%')->count());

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
        PlatformEvents::record('feedback.received', PlatformEvent::INFO, 'بازخورد تازه', null, '/system/feedback');
        $critical = PlatformEvent::query()->where('severity', PlatformEvent::CRITICAL)->sole();

        $this->assertSame(['بکاپ شکست خورد'], array_column($this->as($this->admin)->getJson('/api/v1/system/events?severity=critical')->assertOk()->json('data'), 'title'));
        $this->assertSame(['بازخورد تازه'], array_column($this->as($this->admin)->getJson('/api/v1/system/events?type=feedback.received')->json('data'), 'title'));
        $this->assertSame(['بازخورد تازه'], array_column($this->as($this->admin)->getJson('/api/v1/system/events?q='.urlencode('بازخورد'))->json('data'), 'title'));

        $this->as($this->admin)->postJson("/api/v1/system/events/{$critical->id}/read")->assertOk();
        $this->assertSame(['بازخورد تازه'], array_column($this->as($this->admin)->getJson('/api/v1/system/events?unread=1')->json('data'), 'title'));

        $this->as($this->admin)->postJson("/api/v1/system/events/{$critical->id}/hide")->assertOk();
        $this->assertCount(1, $this->as($this->admin)->getJson('/api/v1/system/events')->json('data'));
        $this->assertCount(2, $this->as($other)->getJson('/api/v1/system/events')->json('data'), 'حذف فقط برای همان مدیر.');
        $this->assertNotNull(PlatformEvent::find($critical->id));

        $cards = collect(app(PlatformOverview::class)->cards(PlatformRange::make('30d'), $other))->keyBy('key');
        $this->assertSame(1, $cards['events_important']['value']);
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

        $this->assertSame(2, BlogPostView::query()->where('blog_post_id', $post->id)->sum('views'));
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

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function cardBody(array $extra = []): array
    {
        return [...['title' => 'عنوان کارت', 'description' => 'توضیح', 'badge' => 'پیشنهادی', 'items' => ['units', 'sms']], ...$extra];
    }

    private function plan(PlanTier $tier): Plan
    {
        $plan = TestPlans::create(['name' => 'پلن '.$tier->label(), 'slug' => 'test-'.$tier->value, 'tier' => $tier->value]);
        PlanPrice::query()->updateOrCreate(['plan_id' => $plan->id, 'months' => 1], ['price' => 100000, 'is_active' => true]);

        return $plan;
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
