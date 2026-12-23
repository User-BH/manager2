<?php

namespace Tests\Feature;

use App\Enums\ComplexType;
use App\Enums\Feature;
use App\Enums\ManagerPermission;
use App\Enums\PlanTier;
use App\Enums\ResidentRelation;
use App\Enums\UserRole;
use App\Jobs\BuildUnitExport;
use App\Models\Announcement;
use App\Models\Bill;
use App\Models\Complex;
use App\Models\ComplexMembership;
use App\Models\Conversation;
use App\Models\Incident;
use App\Models\Payment;
use App\Models\PeriodicService;
use App\Models\SupportTicket;
use App\Models\Unit;
use App\Models\UnitExport;
use App\Models\User;
use App\Services\Account\ManagerAuthority;
use App\Services\Auth\PasswordConfirmation;
use App\Services\Subscription\Entitlements;
use App\Services\Units\TenureService;
use App\Services\Units\UnitExportContents;
use App\Support\PrivateFiles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\TestPlans;
use Tests\TestCase;
use ZipArchive;

/**
 * نمای کلیِ مدیر و واحد و بسته‌ی خروجیِ واحد (۱۴/۱۱؛ سندِ مدیر ۳، سندِ واحد ۹، ۱۱۴–۱۱۹).
 */
class DashboardOverviewTest extends TestCase
{
    use RefreshDatabase;

    private Complex $complex;

    private User $primary;

    private User $owner;

    private Unit $unit;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(PrivateFiles::name());

        $this->complex = Complex::factory()->create(['name' => 'مجتمع نمای کلی']);
        $this->primary = User::factory()->create(['complex_id' => $this->complex->id, 'role' => UserRole::ComplexAdmin, 'name' => 'مدیر اصلی']);
        app(ManagerAuthority::class)->ensurePrimary($this->complex->id);

        $this->unit = Unit::factory()->create(['complex_id' => $this->complex->id, 'unit_number' => '7', 'unit_type' => 'residential', 'rooms_count' => 3, 'bedrooms_count' => 2, 'bathrooms_count' => 1]);
        $this->owner = $this->resident($this->unit, 'مالک هفت');
    }

    private function resident(Unit $unit, string $name): User
    {
        $user = User::factory()->create(['complex_id' => $unit->complex_id, 'role' => UserRole::Owner, 'name' => $name]);
        app(TenureService::class)->open($unit, $user, ResidentRelation::Owner);

        return $user;
    }

    private function as(User $user): static
    {
        $this->flushSession();

        return $this->actingAs(User::withoutGlobalScopes()->findOrFail($user->id));
    }

    /** @return array<string, array<string, mixed>> */
    private function cards(User $user): array
    {
        // پیش‌فرض همه‌ی کارت‌ها را نشان نمی‌دهد (۱۶/۵)؛ موضوعِ این آزمون‌ها خودِ کارت‌هاست، پس کاربر همه را روشن کرده
        $widgets = $this->as($user)->getJson('/api/v1/dashboard/preferences')->assertOk()->json('widgets');
        $this->as($user)->putJson('/api/v1/dashboard/preferences', [
            'widgets' => array_map(fn (array $w): array => ['key' => $w['key'], 'visible' => true], $widgets),
        ])->assertOk();

        return collect($this->as($user)->getJson('/api/v1/dashboard/overview')->assertOk()->json('cards'))->keyBy('key')->all();
    }

    /** @param array<string, mixed> $attributes */
    private function incident(array $attributes): Incident
    {
        $row = new Incident(['category' => 'water', 'description' => 'شرح', 'occurred_on' => now()->toDateString()]);
        $row->forceFill($attributes)->save();

        return $row;
    }

    /** @param array<string, mixed> $attributes */
    private function ticket(array $attributes): SupportTicket
    {
        return SupportTicket::query()->create([...$attributes, 'topic' => 'account']);
    }

    private function subManager(array $permissions): User
    {
        $sub = User::factory()->create(['complex_id' => $this->complex->id, 'role' => UserRole::ComplexAdmin]);
        ComplexMembership::query()->where('user_id', $sub->id)->where('complex_id', $this->complex->id)
            ->update(['permissions' => json_encode(array_map(fn (ManagerPermission $p) => $p->value, $permissions))]);

        return $sub;
    }

    public function test_the_primary_manager_gets_every_card_of_a_residential_complex_with_canonical_numbers(): void
    {
        TestPlans::subscribe($this->complex, PlanTier::Advanced);
        Bill::factory()->create(['complex_id' => $this->complex->id, 'unit_id' => $this->unit->id, 'total_amount' => 500_000, 'paid_amount' => 0, 'due_date' => now()->subDays(5)->toDateString()]);
        Payment::factory()->create(['complex_id' => $this->complex->id, 'unit_id' => $this->unit->id, 'user_id' => $this->owner->id, 'amount' => 120_000, 'status' => 'pending']);

        $cards = $this->cards($this->primary);

        $this->assertSame(
            // صندوق بازنشسته است (ت-۱) و هزینه و درآمد فقط مالِ تجاری‌اند (ماتریسِ ۱۶)
            ['notices', 'plan', 'managers', 'bills', 'payments', 'services', 'guards', 'incidents', 'join-requests', 'information', 'bank', 'sms', 'messenger'],
            array_keys($cards),
        );
        $this->assertSame('/payments', $cards['payments']['to']);
        $this->assertSame('۱', $cards['payments']['lines'][0]['value']);
        $this->assertSame('۱', $cards['bills']['lines'][2]['value'], 'قبضِ سررسیدگذشته شمرده می‌شود');
        $this->assertSame('مدیر اصلی', $cards['managers']['lines'][0]['value']);
    }

    /** ۱۶/۵: کارتِ پنهان نه در پاسخ است و نه ساخته می‌شود؛ `/dashboard` ترتیبِ خودِ کاربر را می‌دهد */
    public function test_a_hidden_card_is_neither_sent_nor_built(): void
    {
        $this->as($this->primary)->putJson('/api/v1/dashboard/preferences', [
            'widgets' => [['key' => 'incidents', 'visible' => true], ['key' => 'services', 'visible' => false], ['key' => 'bills', 'visible' => true]],
        ])->assertOk();
        // اگر ساخته می‌شد، نبودِ جدولش کارتِ «بارگذاری نشد» می‌ساخت
        Schema::drop('periodic_services');

        $keys = array_column($this->as($this->primary)->getJson('/api/v1/dashboard/overview')->assertOk()->json('cards'), 'key');
        $this->assertNotContains('services', $keys);
        $this->assertContains('bills', $keys);
        $this->assertSame(['incidents', 'bills'], array_slice($this->as($this->primary)->getJson('/api/v1/dashboard')->json('widgets'), 0, 2));
    }

    public function test_a_commercial_complex_gets_its_expenses_and_incomes_cards_and_still_no_fund(): void
    {
        $this->complex->forceFill(['type' => ComplexType::Commercial])->save();
        TestPlans::subscribe($this->complex, PlanTier::Advanced);

        $cards = $this->cards($this->primary);

        $this->assertSame('ready', $cards['expenses']['state']);
        $this->assertSame('ready', $cards['incomes']['state']);
        $this->assertArrayNotHasKey('fund', $cards);
    }

    /** ۱۶/۱: مالی، دعوت، پیامک، پلن و بانک فقط با مدیرِ اصلی است — مدیرِ فرعی با هر هفت مجوز هم داده‌ای از آن‌ها نمی‌گیرد */
    public function test_a_sub_manager_gets_no_data_for_a_primary_only_section(): void
    {
        TestPlans::subscribe($this->complex, PlanTier::Advanced);
        Bill::factory()->create(['complex_id' => $this->complex->id, 'unit_id' => $this->unit->id, 'total_amount' => 777_000, 'paid_amount' => 0]);
        $sub = $this->subManager(ManagerPermission::cases());

        $cards = $this->cards($sub);

        foreach (['bills', 'payments', 'sms', 'plan', 'bank', 'join-requests'] as $key) {
            $this->assertSame('denied', $cards[$key]['state'], $key);
            $this->assertSame([], $cards[$key]['lines'], $key);
            $this->assertNull($cards[$key]['to'], $key);
        }
        $this->assertSame('ready', $cards['services']['state']);

        // آمار و نمودارِ `/dashboard` هم همان مرز را دارند
        $dashboard = $this->as($sub)->getJson('/api/v1/dashboard')->assertOk();
        $this->assertNull($dashboard->json('income'));
        $this->assertNull($dashboard->json('trend'));
        $this->assertNull($dashboard->json('totalDebt'));
        $this->assertNull($dashboard->json('debtors'));
        $this->assertNull($dashboard->json('statusCounts'));
    }

    public function test_a_feature_outside_the_plan_shows_the_plan_state_without_data(): void
    {
        // هزینه و درآمد در تجاری با پلنِ حرفه‌ای باز می‌شوند؛ با پایه کارت هست ولی داده نه
        $this->complex->forceFill(['type' => ComplexType::Commercial])->save();
        TestPlans::subscribe($this->complex, PlanTier::Basic);

        $cards = $this->cards($this->primary);

        foreach (['expenses', 'incomes'] as $key) {
            $this->assertSame('plan', $cards[$key]['state'], $key);
            $this->assertSame([], $cards[$key]['lines'], $key);
            $this->assertSame('/account', $cards[$key]['to'], $key);
        }
    }

    public function test_a_missing_setup_is_named_and_a_failed_section_never_becomes_zero(): void
    {
        $this->complex->update(['address' => null]);
        // منبعِ یک کارت از کار می‌افتد
        Schema::drop('periodic_services');
        TestPlans::subscribe($this->complex, PlanTier::Advanced);

        $cards = $this->cards($this->primary);

        $this->assertSame('setup', $cards['information']['state']);
        $this->assertStringContainsString('ناقص است', (string) $cards['information']['message']);
        $this->assertSame('failed', $cards['services']['state']);
        $this->assertSame([], $cards['services']['lines'], 'خطا صفر نشان داده نمی‌شود');
        $this->assertSame('ready', $cards['bills']['state'], 'خطای یک کارت بقیه را نمی‌برد');
    }

    public function test_unit_cards_follow_the_visibility_policy_and_hide_others_private_incidents(): void
    {
        TestPlans::subscribe($this->complex, PlanTier::Advanced);
        $neighborUnit = Unit::factory()->create(['complex_id' => $this->complex->id, 'unit_number' => '8', 'unit_type' => 'residential', 'rooms_count' => 3, 'bedrooms_count' => 2, 'bathrooms_count' => 1]);
        $neighbor = $this->resident($neighborUnit, 'همسایه');
        $this->incident(['complex_id' => $this->complex->id, 'reporter_id' => $neighbor->id, 'unit_id' => $neighborUnit->id, 'title' => 'حادثه‌ی خصوصی همسایه', 'visibility' => Incident::MANAGERS]);
        $this->incident(['complex_id' => $this->complex->id, 'reporter_id' => $this->owner->id, 'unit_id' => $this->unit->id, 'title' => 'حادثه‌ی خودم', 'visibility' => Incident::MANAGERS]);

        $this->complex->update(['finance_visibility' => null]);
        $cards = $this->cards($this->owner);

        $this->assertSame(['announcements', 'messenger', 'bills', 'managers', 'services', 'guards', 'incidents'], array_keys($cards));
        $this->assertArrayNotHasKey('wallet', $cards);
        $response = json_encode($cards, JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('حادثه‌ی خودم', (string) $response);
        $this->assertStringNotContainsString('حادثه‌ی خصوصی همسایه', (string) $response);
        $this->assertSame('۱', $cards['incidents']['lines'][0]['value'], 'حادثه‌ی همسایه شمرده هم نمی‌شود');
    }

    /** سندِ واحد ۹.۱، ۹.۴، ۹.۷ و ۹.۹: محتوایی که هر کارت باید نشان بدهد */
    public function test_unit_cards_carry_the_details_the_spec_lists_for_them(): void
    {
        $announcement = Announcement::withoutGlobalScopes()->create([
            'complex_id' => $this->complex->id, 'title' => 'قطعی آب', 'body' => 'متنِ خلاصه‌ی اطلاعیه',
            'audience' => 'all', 'is_active' => true, 'published_at' => now(), 'created_by' => $this->primary->id,
        ]);
        $this->incident(['complex_id' => $this->complex->id, 'reporter_id' => $this->owner->id, 'unit_id' => $this->unit->id, 'title' => 'حادثه‌ی خودم', 'visibility' => Incident::MANAGERS]);
        $this->incident(['complex_id' => $this->complex->id, 'reporter_id' => $this->primary->id, 'unit_id' => null, 'title' => 'حادثه‌ی عمومی', 'visibility' => Incident::ALL]);
        $this->incident(['complex_id' => $this->complex->id, 'reporter_id' => $this->primary->id, 'unit_id' => null, 'title' => 'حادثه‌ی خصوصی', 'visibility' => Incident::MANAGERS]);
        foreach ([[PeriodicService::ACTIVE, 'سرویسِ فعال'], [PeriodicService::PAUSED, 'سرویسِ متوقف']] as [$status, $title]) {
            $service = new PeriodicService(['title' => $title, 'category' => 'cleaning', 'repeat' => PeriodicService::EVERY_DAYS, 'every_days' => 1, 'start_date' => now()->subDays(30)->toDateString(), 'start_time' => '09:00']);
            $service->forceFill(['complex_id' => $this->complex->id, 'status' => $status])->save();
        }

        $this->primary->forceFill(['phone' => '09127776655'])->save();

        $cards = $this->cards($this->owner);
        $lines = fn (string $key) => collect($cards[$key]['lines'])->pluck('value', 'label');

        $this->assertSame('/announcements?focus='.$announcement->id, $cards['announcements']['items'][0]['to']);
        $this->assertStringContainsString('متنِ خلاصه‌ی اطلاعیه', (string) $cards['announcements']['items'][0]['meta']);
        $this->assertSame('09127776655', $lines('managers')['تماس']);
        $this->assertSame('۷', $lines('services')['موعدِ هفت روزِ گذشته'], 'فقط سرویسِ فعال، روزی یک بار');
        $this->assertSame('۱', $lines('services')['متوقف‌شده']);
        $this->assertSame('۱', $lines('incidents')['مربوط به واحدِ شما']);
        $this->assertSame('۱', $lines('incidents')['منتشرشده برای شما'], 'حادثه‌ی خصوصی شمرده نمی‌شود');
    }

    /** زمانی که به «۷» ختم می‌شود: `trim` ِ بایتی با «·» همین رقم را می‌برید و کلِ پاسخ خطا می‌شد */
    public function test_the_messenger_card_keeps_valid_text_for_a_time_ending_in_seven(): void
    {
        $this->travelTo(now()->startOfHour()->addMinutes(7));
        $this->as($this->owner)->getJson('/api/v1/messenger/conversations')->assertOk();
        $conversation = Conversation::query()->where('complex_id', $this->complex->id)->visibleTo($this->owner)->firstOrFail();
        $this->as($this->primary)->postJson("/api/v1/messenger/conversations/{$conversation->id}/messages", ['body' => 'پیام تازه'])->assertSuccessful();

        $cards = $this->cards($this->owner);

        $this->assertSame('/messenger/'.$conversation->id, $cards['messenger']['items'][0]['to']);
        $meta = (string) $cards['messenger']['items'][0]['meta'];
        $this->assertStringContainsString('پیام تازه · ', $meta);
        $this->assertStringEndsWith('۷', $meta);
    }

    public function test_an_incomplete_unit_gets_only_the_lock_and_the_percent(): void
    {
        $this->unit->forceFill(['rooms_count' => null, 'bathrooms_count' => null])->save();

        $this->as($this->owner)->getJson('/api/v1/dashboard/overview')->assertOk()->assertExactJson(['locked' => true, 'cards' => []]);
        $this->assertSame(50, $this->as($this->owner)->getJson('/api/v1/dashboard')->assertOk()->json('informationPercent'));
    }

    /**
     * ۱۴/۱۲ (جهشِ E5): عنوانِ حادثه را خودِ ساکن می‌نویسد و در CSV می‌آید؛ فرمول باید متن بماند (Formula Injection).
     * دانلود هم هرگز روی دیسکِ مرورگر یا Service Worker نمی‌نشیند (`no-store`).
     */
    public function test_the_export_csv_neutralises_formulas_and_the_download_is_never_cached(): void
    {
        $this->incident(['complex_id' => $this->complex->id, 'reporter_id' => $this->owner->id, 'unit_id' => $this->unit->id, 'title' => '=HYPERLINK("http://x")']);

        $id = $this->as($this->owner)->withSession([PasswordConfirmation::KEY => now()->timestamp])
            ->postJson('/api/v1/unit-exports')->assertStatus(202)->json('id');
        $export = UnitExport::query()->findOrFail($id);

        $file = tempnam(sys_get_temp_dir(), 'test');
        file_put_contents($file, Storage::disk(PrivateFiles::name())->get((string) $export->path));
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($file));
        $csv = (string) $zip->getFromName('incidents.csv');
        $zip->close();
        @unlink($file);

        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringNotContainsString(',=HYPERLINK', $csv);
        $this->assertStringNotContainsString('"=HYPERLINK', $csv);

        $download = $this->as($this->owner)->get("/api/v1/unit-exports/{$id}/download")->assertOk();
        $this->assertStringContainsString('no-store', (string) $download->headers->get('Cache-Control'));
    }

    public function test_the_export_holds_only_own_data_and_excludes_private_fields(): void
    {
        $other = $this->resident(Unit::factory()->create(['complex_id' => $this->complex->id, 'unit_number' => '9']), 'ساکن دیگر');
        Payment::factory()->create(['complex_id' => $this->complex->id, 'unit_id' => $this->unit->id, 'user_id' => $this->owner->id, 'amount' => 111_000, 'status' => 'success']);
        Payment::factory()->create(['complex_id' => $this->complex->id, 'unit_id' => $this->unit->id, 'user_id' => $other->id, 'amount' => 222_000, 'status' => 'success']);
        $ticket = $this->ticket(['user_id' => $this->owner->id, 'complex_id' => $this->complex->id, 'title' => 'تیکت خودم']);
        $this->ticket(['user_id' => $other->id, 'complex_id' => $this->complex->id, 'title' => 'تیکت دیگری']);
        $ticket->messages()->create(['kind' => 'note', 'visibility' => 'internal', 'from_staff' => true, 'body' => 'یادداشت داخلی تیم']);
        $this->incident(['complex_id' => $this->complex->id, 'reporter_id' => $other->id, 'unit_id' => null, 'title' => 'حادثه دیگری', 'visibility' => Incident::MANAGERS]);

        $id = $this->as($this->owner)->withSession([PasswordConfirmation::KEY => now()->timestamp])
            ->postJson('/api/v1/unit-exports')->assertStatus(202)->json('id');

        $export = UnitExport::query()->findOrFail($id);
        $this->assertSame(UnitExport::COMPLETED, $export->status);
        $this->assertSame($this->owner->id, $export->user_id);

        $file = tempnam(sys_get_temp_dir(), 'test');
        file_put_contents($file, Storage::disk(PrivateFiles::name())->get((string) $export->path));
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($file));
        foreach (['data.json', 'bills.csv', 'payments.csv', 'summary.pdf', 'manifest.json'] as $name) {
            $this->assertNotFalse($zip->locateName($name), $name);
        }
        $data = (string) $zip->getFromName('data.json');
        $manifest = json_decode((string) $zip->getFromName('manifest.json'), true);
        $zip->close();
        @unlink($file);

        $this->assertStringContainsString('تیکت خودم', $data);
        $this->assertStringContainsString('111000', $data);
        foreach (['222000', 'تیکت دیگری', 'یادداشت داخلی تیم', 'حادثه دیگری', 'ساکن دیگر', 'password'] as $private) {
            $this->assertStringNotContainsString($private, $data, $private);
        }
        $this->assertSame('personal-export', $manifest['kind']);
        $this->assertNotEmpty($manifest['excluded']);
        $this->assertSame(1, $manifest['counts']['payments']);
        $this->assertSame(UnitExportContents::LIMIT, $manifest['rowLimit']);
        $this->assertSame([], $manifest['reachedLimit']);

        $list = $this->as($this->owner)->getJson('/api/v1/unit-exports')->assertOk();
        $list->assertJsonPath('rowLimit', UnitExportContents::LIMIT);
        $this->assertStringEndsWith('کیلوبایت', (string) $list->json('data.0.sizeLabel'));
    }

    public function test_only_the_owner_can_list_or_download_and_the_link_expires(): void
    {
        $other = $this->resident(Unit::factory()->create(['complex_id' => $this->complex->id, 'unit_number' => '9']), 'ساکن دیگر');
        $id = $this->as($this->owner)->withSession([PasswordConfirmation::KEY => now()->timestamp])
            ->postJson('/api/v1/unit-exports')->assertStatus(202)->json('id');

        $this->as($this->owner)->getJson('/api/v1/unit-exports')->assertOk()->assertJsonPath('data.0.id', $id)->assertJsonPath('data.0.canDownload', true);
        $this->as($other)->getJson('/api/v1/unit-exports')->assertOk()->assertJsonCount(0, 'data');
        $this->as($other)->get("/api/v1/unit-exports/{$id}/download")->assertNotFound();
        $this->as($this->primary)->get("/api/v1/unit-exports/{$id}/download")->assertForbidden();
        $this->as($this->owner)->get("/api/v1/unit-exports/{$id}/download")->assertOk();

        $this->travel(UnitExport::KEEP_DAYS + 1)->days();
        $this->as($this->owner)->get("/api/v1/unit-exports/{$id}/download")->assertNotFound();
        Artisan::call('unit-exports:prune');
        $export = UnitExport::query()->findOrFail($id);
        $this->assertSame(UnitExport::EXPIRED, $export->status);
        $this->assertNull($export->path);
    }

    public function test_creating_an_export_needs_a_confirmed_password_and_one_runs_at_a_time(): void
    {
        Queue::fake();

        $this->as($this->owner)->postJson('/api/v1/unit-exports')->assertForbidden()->assertJsonPath('code', 'auth.reauth_required');
        $this->as($this->owner)->withSession([PasswordConfirmation::KEY => now()->timestamp])->postJson('/api/v1/unit-exports')->assertStatus(202);
        Queue::assertPushed(BuildUnitExport::class, 1);
        $this->as($this->owner)->withSession([PasswordConfirmation::KEY => now()->timestamp])->postJson('/api/v1/unit-exports')->assertStatus(409);
    }

    /** worker مرده نباید کاربر را برای همیشه پشتِ «در حال ساخت است» نگه دارد */
    public function test_a_stuck_export_stops_blocking_a_new_one(): void
    {
        Queue::fake();
        $confirmed = fn () => $this->as($this->owner)->withSession([PasswordConfirmation::KEY => now()->timestamp]);

        $stuck = $confirmed()->postJson('/api/v1/unit-exports')->assertStatus(202)->json('id');
        $this->travel(UnitExport::STALE_MINUTES - 1)->minutes();
        $confirmed()->postJson('/api/v1/unit-exports')->assertStatus(409);

        $this->travel(2)->minutes();
        $confirmed()->postJson('/api/v1/unit-exports')->assertStatus(202);
        $this->assertSame(UnitExport::FAILED, UnitExport::query()->findOrFail($stuck)->status);
    }

    public function test_the_entitlement_check_stays_on_the_server(): void
    {
        TestPlans::subscribe($this->complex, PlanTier::Basic);
        $this->assertFalse(app(Entitlements::class)->allows($this->complex->refresh(), Feature::CalendarReminders));
        $this->as($this->primary)->getJson('/api/v1/reminders')->assertStatus(402);
    }
}
