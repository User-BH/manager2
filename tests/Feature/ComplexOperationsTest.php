<?php

namespace Tests\Feature;

use App\Enums\ManagerPermission;
use App\Enums\NotificationChannelKey;
use App\Enums\PlanTier;
use App\Enums\ResidentRelation;
use App\Enums\UserRole;
use App\Models\Complex;
use App\Models\ComplexGuard;
use App\Models\ComplexMembership;
use App\Models\Expense;
use App\Models\GuardPerson;
use App\Models\GuardShift;
use App\Models\Incident;
use App\Models\NotificationSetting;
use App\Models\OperationReport;
use App\Models\PeriodicService;
use App\Models\ServiceRating;
use App\Models\Unit;
use App\Models\User;
use App\Notifications\OperationNotification;
use App\Services\Account\MembershipLedger;
use App\Services\Operations\GuardRoster;
use App\Services\Operations\ServiceSchedule;
use App\Services\Units\TenureService;
use App\Support\Jalali;
use App\Support\PrivateFiles;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\TestPlans;
use Tests\TestCase;

/**
 * عملیاتِ مجتمع (۱۴/۶؛ سندِ مدیر ۱۸–۲۰، سندِ واحد ۵۹–۷۷): سرویس و برنامه، تقویم، امتیاز و گزارش، نگهبان و شیفت، حادثه و
 * سیاستِ نمایش، و این‌که هیچ‌کدام خودبه‌خود هزینه نمی‌سازند.
 */
class ComplexOperationsTest extends TestCase
{
    use RefreshDatabase;

    private Complex $complex;

    private User $primary;

    private User $sub;

    private User $owner;

    private User $neighbor;

    private Unit $ownerUnit;

    private Unit $neighborUnit;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(PrivateFiles::name());

        // تجاری: پیوندِ هزینه فقط آن‌جاست (۱۶/۹)؛ بقیه در مسکونی (`residential`) همین است
        $this->complex = Complex::factory()->create(['type' => 'commercial']);
        TestPlans::subscribe($this->complex, PlanTier::Advanced);
        $this->primary = User::factory()->create(['complex_id' => $this->complex->id, 'role' => UserRole::ComplexAdmin, 'is_active' => true, 'phone' => '09120000701', 'name' => 'مدیر اصلی']);
        $invited = User::factory()->create(['complex_id' => null, 'role' => UserRole::Owner, 'is_active' => true, 'phone' => '09120000702', 'name' => 'مدیر فرعی']);
        app(MembershipLedger::class)->start($invited, $this->complex, UserRole::Owner, ComplexMembership::SOURCE_INVITATION);
        $this->sub = $invited->fresh();
        app(TenureService::class)->open(Unit::factory()->create(['complex_id' => $this->complex->id, 'unit_number' => '99']), $this->sub, ResidentRelation::Owner);
        $this->ownerUnit = Unit::factory()->create(['complex_id' => $this->complex->id, 'unit_number' => '21']);
        $this->neighborUnit = Unit::factory()->create(['complex_id' => $this->complex->id, 'unit_number' => '22']);
        $this->owner = $this->resident('09120000703', 'ساکن یک', $this->ownerUnit);
        $this->neighbor = $this->resident('09120000704', 'همسایه', $this->neighborUnit);
    }

    /* ── سرویس و برنامه ───────────────────────────────────────────────── */

    public function test_a_schedule_occurs_on_the_right_days_and_loading_the_calendar_creates_no_rows(): void
    {
        $monday = CarbonImmutable::parse('2031-01-06', Jalali::zone());
        $this->assertSame(1, $monday->dayOfWeek);
        $schedule = app(ServiceSchedule::class);

        $weekly = new PeriodicService(['repeat' => 'weekly', 'weekdays' => [1, 3], 'start_date' => '2031-01-01', 'start_time' => '09:00']);
        $weekly->forceFill(['status' => 'active']);
        $this->assertTrue($schedule->occursOn($weekly, $monday));
        $this->assertFalse($schedule->occursOn($weekly, $monday->addDay()));
        $this->assertCount(2, $schedule->datesBetween($weekly, $monday, $monday->addDays(6)));

        $every = new PeriodicService(['repeat' => 'every_days', 'every_days' => 10, 'start_date' => '2031-01-06', 'end_date' => '2031-01-20', 'start_time' => '09:00']);
        $every->forceFill(['status' => 'active']);
        $this->assertSame(['2031-01-06', '2031-01-16'], $schedule->datesBetween($every, $monday, $monday->addDays(30)));

        // ماهانه: همان روزِ ماهِ شمسی
        $monthly = new PeriodicService(['repeat' => 'monthly', 'start_date' => '2031-01-06', 'start_time' => '09:00']);
        $monthly->forceFill(['status' => 'active']);
        $this->assertCount(2, $schedule->datesBetween($monthly, $monday, $monday->addDays(35)));

        $monthly->forceFill(['status' => 'paused']);
        $this->assertSame([], $schedule->datesBetween($monthly, $monday, $monday->addDays(35)));

        $this->service(['repeat' => 'weekly', 'weekdays' => [0, 1, 2, 3, 4, 5, 6]]);
        $rows = DB::table('periodic_services')->count() + DB::table('operation_notices')->count();
        $from = ServiceSchedule::today()->toDateString();
        $to = ServiceSchedule::today()->addDays(6)->toDateString();
        for ($i = 0; $i < 3; $i++) {
            $events = $this->actingAs($this->owner)->getJson("/api/v1/community-calendar?from={$from}&to={$to}")->assertOk();
        }
        $this->assertCount(7, $events->json('data'));
        $this->assertSame($rows, DB::table('periodic_services')->count() + DB::table('operation_notices')->count());
    }

    public function test_only_operations_managers_write_and_residents_never_see_internal_fields(): void
    {
        $this->as($this->sub)->postJson('/api/v1/services', $this->serviceBody())->assertForbidden();
        $this->as($this->owner)->postJson('/api/v1/services', $this->serviceBody())->assertForbidden();

        $this->grant([ManagerPermission::PeriodicServices->value]);
        $this->as($this->sub)->postJson('/api/v1/services', $this->serviceBody(['admin_note' => 'یادداشت محرمانه', 'estimated_cost' => 5000000]))->assertCreated();

        $view = $this->as($this->owner)->getJson('/api/v1/services')->assertOk();
        $text = (string) json_encode($view->json(), JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('سرویس آسانسور', $text);
        $this->assertStringNotContainsString('محرمانه', $text);
        $this->assertArrayNotHasKey('adminNote', $view->json('data.0'));
        $this->assertFalse($view->json('can.manage'));

        $this->assertEquals(5000000, $this->as($this->primary)->getJson('/api/v1/services')->json('data.0.estimatedCost'));
        $this->as($this->owner)->getJson('/api/v1/services/expense-options')->assertForbidden();
    }

    /** «جزئیات ۴»، بندِ ۹ */
    public function test_a_service_runs_only_on_the_chosen_dates(): void
    {
        $post = fn (array $extra) => $this->as($this->primary)->postJson('/api/v1/services', $this->serviceBody(['repeat' => 'dates', ...$extra]));
        $post([])->assertStatus(422)->assertJsonValidationErrors('dates');
        $post(['dates' => ['2031-02-01', '2031-02-01']])->assertStatus(422);
        $post(['dates' => ['2031-13-01']])->assertStatus(422);

        // بی ترتیب فرستاده می‌شود؛ آغاز و پایان از خودِ روزها می‌آید، نه از فرم
        $id = $post(['dates' => ['2031-03-05', '2031-01-06', '2031-02-10'], 'start_date' => '2031-12-01'])->assertCreated()->json('id');
        $service = PeriodicService::findOrFail($id);
        $this->assertSame(['2031-01-06', '2031-02-10', '2031-03-05'], $service->dates);
        $this->assertSame(['2031-01-06', '2031-03-05'], [$service->start_date->toDateString(), $service->end_date?->toDateString()]);
        $from = CarbonImmutable::parse('2031-01-01', Jalali::zone());
        $this->assertSame($service->dates, app(ServiceSchedule::class)->datesBetween($service, $from, $from->addDays(120)));
        $this->assertStringStartsWith('روزهای انتخابی: ', $this->as($this->owner)->getJson('/api/v1/services')->json('data.0.repeatLabel'));

        // تکرارِ دیگر روزهای پیشین را پاک می‌کند
        $this->as($this->primary)->postJson("/api/v1/services/{$id}", $this->serviceBody())->assertOk();
        $this->assertNull($service->fresh()?->dates);
    }

    /** نشانیِ تصویر با فایلِ تازه عوض می‌شود، وگرنه مرورگر همان قبلی را نشان می‌دهد */
    public function test_a_new_image_changes_the_image_address_at_once(): void
    {
        $service = $this->service(['attachment' => UploadedFile::fake()->image('a.jpg')]);
        $address = fn () => $this->as($this->primary)->getJson('/api/v1/services')->json('data.0.attachmentUrl');
        $before = $address();
        $this->as($this->primary)->postJson("/api/v1/services/{$service->id}", $this->serviceBody(['attachment' => UploadedFile::fake()->image('b.jpg')]))->assertOk();
        $this->assertNotNull($before);
        $this->assertNotSame($before, $address());
    }

    public function test_the_schedule_is_validated_on_the_server_and_changes_keep_history(): void
    {
        $this->as($this->primary)->postJson('/api/v1/services', $this->serviceBody(['repeat' => 'weekly']))->assertStatus(422)->assertJsonValidationErrors('weekdays');
        $this->as($this->primary)->postJson('/api/v1/services', $this->serviceBody(['repeat' => 'every_days']))->assertStatus(422)->assertJsonValidationErrors('every_days');
        $this->as($this->primary)->postJson('/api/v1/services', $this->serviceBody(['start_time' => '25:00']))->assertStatus(422);
        $this->as($this->primary)->postJson('/api/v1/services', $this->serviceBody(['end_date' => '2020-01-01']))->assertStatus(422);

        $id = $this->as($this->primary)->postJson('/api/v1/services', $this->serviceBody())->assertCreated()->json('id');
        $this->as($this->primary)->postJson("/api/v1/services/{$id}", $this->serviceBody(['start_time' => '14:30']))->assertOk();

        $history = $this->as($this->primary)->getJson("/api/v1/services/{$id}/details")->assertOk()->json('history');
        $this->assertContains('تغییر برنامه', array_column($history, 'summary'));
    }

    public function test_recording_a_schedule_creates_no_expense(): void
    {
        $id = $this->as($this->primary)->postJson('/api/v1/services', $this->serviceBody(['estimated_cost' => 9000000]))->assertCreated()->json('id');
        $this->assertSame(0, Expense::count());
        $this->assertSame(['ratings', 'history'], array_keys($this->as($this->primary)->getJson("/api/v1/services/{$id}/details")->assertOk()->json()));
    }

    /** «جزئیات ۳»، بندِ ۱۵: تلفن اجباری، و مدیر برای هر مورد می‌گوید واحدها ببینند یا نه */
    public function test_the_manager_chooses_what_units_see_of_a_service(): void
    {
        $this->as($this->primary)->postJson('/api/v1/services', $this->serviceBody(['contact_phone' => '']))->assertStatus(422)->assertJsonValidationErrors('contact_phone');
        $this->as($this->primary)->postJson('/api/v1/services', $this->serviceBody(['link' => 'javascript:alert(1)']))->assertStatus(422)->assertJsonValidationErrors('link');

        $body = ['provider_company' => 'آسان‌بر', 'link' => 'asanbar.example', 'estimated_cost' => 7000000, 'contact_phone' => '02155551234'];
        $service = $this->service($body);
        $row = fn (User $user): ?array => $this->as($user)->getJson('/api/v1/services')->assertOk()->json('data.0');
        $seen = fn (User $user): array => array_map(fn (string $key) => $row($user)[$key], ['providerCompany', 'contactPhone', 'link', 'estimatedCost']);
        $book = fn (User $user): bool => in_array('02155551234', array_column($this->as($user)->getJson('/api/v1/phone-book')->json('items'), 'phone'), true);

        // پیش‌فرض: همه دیده می‌شود، و نشانیِ بی پیشوند پیوندِ درست می‌شود
        $this->assertEquals(['آسان‌بر', '02155551234', 'https://asanbar.example', 7000000], $seen($this->owner));
        $this->assertTrue($book($this->owner));

        $this->as($this->primary)->postJson("/api/v1/services/{$service->id}", $this->serviceBody([...$body, 'show_phone' => false, 'show_link' => false, 'show_company' => false, 'show_cost' => false]))->assertOk();
        $this->assertSame([null, null, null, null], $seen($this->owner));
        $this->assertFalse($book($this->owner));
        $this->assertEquals(['آسان‌بر', '02155551234', 'https://asanbar.example', 7000000], $seen($this->primary));
        $this->assertTrue($book($this->primary));

        // خاموش: برای واحدها نه در فهرست، نه تقویم، نه امتیاز؛ برای مدیر همه‌جا
        $this->as($this->primary)->postJson("/api/v1/services/{$service->id}", $this->serviceBody([...$body, 'visible_to_units' => false]))->assertOk();
        $today = ServiceSchedule::today()->toDateString();
        $calendar = fn (User $user): int => count($this->as($user)->getJson("/api/v1/community-calendar?from={$today}&to={$today}")->assertOk()->json('data'));
        $this->assertNull($row($this->owner));
        $this->assertNotNull($row($this->primary));
        $this->assertSame([0, 1], [$calendar($this->owner), $calendar($this->primary)]);
        $this->as($this->owner)->postJson("/api/v1/services/{$service->id}/rate", ['score' => 4])->assertNotFound();
        $this->assertFalse($book($this->owner));

        Notification::fake();
        Artisan::call('operations:alerts');
        Notification::assertNotSentTo($this->owner, OperationNotification::class);
        Notification::assertSentTo($this->primary, OperationNotification::class);
    }

    public function test_a_resident_rates_once_a_period_and_only_managers_see_who(): void
    {
        $service = $this->service();
        $this->as($this->owner)->postJson("/api/v1/services/{$service->id}/rate", ['score' => 6])->assertStatus(422);
        $this->as($this->primary)->postJson("/api/v1/services/{$service->id}/rate", ['score' => 5])->assertForbidden();

        $this->as($this->owner)->postJson("/api/v1/services/{$service->id}/rate", ['score' => 2, 'comment' => 'نظر من'])->assertOk();
        $this->as($this->owner)->postJson("/api/v1/services/{$service->id}/rate", ['score' => 4])->assertOk();
        $this->as($this->neighbor)->postJson("/api/v1/services/{$service->id}/rate", ['score' => 2])->assertOk();

        $this->assertSame(2, ServiceRating::count());
        $view = $this->as($this->neighbor)->getJson('/api/v1/services')->assertOk();
        $this->assertSame(3.0, (float) $view->json('data.0.ratingAverage'));
        $this->assertSame(2, $view->json('data.0.myScore'));
        $this->assertStringNotContainsString('ساکن یک', (string) json_encode($view->json(), JSON_UNESCAPED_UNICODE));
        $this->as($this->neighbor)->getJson("/api/v1/services/{$service->id}/details")->assertForbidden();
        $this->assertContains('ساکن یک', array_column($this->as($this->primary)->getJson("/api/v1/services/{$service->id}/details")->json('ratings'), 'name'));

        // هنوز شروع نشده
        $later = $this->service(['start_date' => ServiceSchedule::today()->addDays(5)->toDateString()]);
        $this->as($this->owner)->postJson("/api/v1/services/{$later->id}/rate", ['score' => 3])->assertStatus(422);

        // مجتمعِ دیگر
        $foreign = $this->foreignService();
        $this->as($this->owner)->postJson("/api/v1/services/{$foreign->id}/rate", ['score' => 3])->assertNotFound();
    }

    /** هشدارِ خودکار (۱۶/۱۰): امروز به همه، سه روز پیش و نگهبانیِ امروز به مدیران؛ هر کدام یک بار، فقط با پلنِ پیشرفته */
    public function test_the_automatic_alerts_go_once_and_to_the_right_people(): void
    {
        $this->service(['title' => 'امروز', 'repeat' => 'weekly', 'weekdays' => [0, 1, 2, 3, 4, 5, 6]]);
        $this->service(['title' => 'سه روز دیگر', 'start_date' => ServiceSchedule::today()->addDays(3)->toDateString()]);
        $this->service(['title' => 'فردا', 'start_date' => ServiceSchedule::today()->addDay()->toDateString()]);
        $removed = $this->service(['title' => 'حذف‌شده']);
        $this->as($this->primary)->deleteJson("/api/v1/services/{$removed->id}")->assertOk();
        $this->guardRow();
        Notification::fake();

        DB::table('subscriptions')->update(['plan_id' => TestPlans::plan(PlanTier::Professional)->id]);
        Artisan::call('operations:alerts');
        Notification::assertNothingSent();

        DB::table('subscriptions')->update(['plan_id' => TestPlans::plan(PlanTier::Advanced)->id]);
        Artisan::call('operations:alerts');
        Artisan::call('operations:alerts');

        Notification::assertSentToTimes($this->owner, OperationNotification::class, 1);
        Notification::assertSentToTimes($this->primary, OperationNotification::class, 3);
        $this->assertSame(['guard_today', 'service_today', 'service_upcoming'], DB::table('operation_notices')->orderBy('kind')->pluck('kind')->all());
    }

    /** تنظیماتِ اعلان برداشته شد؛ خاموشیِ قدیمی جلوی خبر را نمی‌گیرد («جزئیات ۴»، بندِ ۱۴) */
    public function test_an_old_mute_does_not_stop_the_service_alert(): void
    {
        $this->service(['title' => 'امروز', 'repeat' => 'weekly', 'weekdays' => [0, 1, 2, 3, 4, 5, 6]]);
        NotificationSetting::query()->create(['user_id' => $this->owner->id, 'channel_key' => NotificationChannelKey::Operations->value, 'enabled' => false]);
        Notification::fake();
        Artisan::call('operations:alerts');

        Notification::assertSentTo($this->owner, OperationNotification::class);
        Notification::assertSentTo($this->neighbor, OperationNotification::class);
    }

    public function test_a_removed_service_leaves_every_view_and_its_history_stays(): void
    {
        $service = $this->service(['category' => 'other', 'category_other' => 'لایروبی فاضلاب', 'contact_name' => 'پیمانکار', 'contact_phone' => '02155559999']);
        $this->as($this->primary)->postJson('/api/v1/services', $this->serviceBody(['category' => 'other']))->assertStatus(422)->assertJsonValidationErrors('category_other');
        $this->assertSame('لایروبی فاضلاب', $this->as($this->owner)->getJson('/api/v1/services')->json('data.0.categoryLabel'));
        $this->as($this->owner)->postJson("/api/v1/services/{$service->id}/rate", ['score' => 4])->assertOk();
        $this->assertSame(80, $this->as($this->owner)->getJson('/api/v1/services')->json('data.0.ratingPercent'));

        $this->as($this->owner)->deleteJson("/api/v1/services/{$service->id}")->assertForbidden();
        $this->as($this->primary)->deleteJson("/api/v1/services/{$service->id}")->assertOk();

        foreach ([$this->primary, $this->owner] as $user) {
            $this->assertSame([], $this->as($user)->getJson('/api/v1/services')->json('data'));
        }
        $this->as($this->primary)->getJson("/api/v1/services/{$service->id}/details")->assertNotFound();
        $this->assertNotContains('02155559999', array_column($this->as($this->owner)->getJson('/api/v1/phone-book')->json('items'), 'phone'));
        $today = ServiceSchedule::today()->toDateString();
        $this->assertSame([], $this->as($this->owner)->getJson("/api/v1/community-calendar?from={$today}&to={$today}")->json('data'));
        $this->assertSame([1, 1], [PeriodicService::count(), ServiceRating::count()]);
    }

    public function test_a_guard_is_rated_monthly_shown_with_a_photo_and_removed_with_the_shifts_ahead(): void
    {
        $id = $this->as($this->primary)->post('/api/v1/guards', $this->guardBody([['name' => 'رضا', 'phone' => '09120001111', 'photo' => UploadedFile::fake()->image('g.jpg', 20, 20)]]), ['Accept' => 'application/json'])->assertCreated()->json('id');
        $this->as($this->primary)->post('/api/v1/guards', $this->guardBody([['name' => 'بد نام', 'phone' => '09120001112', 'photo' => UploadedFile::fake()->create('g.svg', 1, 'image/svg+xml')]]), ['Accept' => 'application/json'])->assertStatus(422);
        $this->as($this->primary)->postJson("/api/v1/guards/{$id}/rate", ['score' => 5])->assertForbidden();
        $this->as($this->owner)->postJson("/api/v1/guards/{$id}/rate", ['score' => 2])->assertOk();
        $this->as($this->owner)->postJson("/api/v1/guards/{$id}/rate", ['score' => 5])->assertOk();
        $this->as($this->neighbor)->postJson("/api/v1/guards/{$id}/rate", ['score' => 4, 'comment' => 'مؤدب'])->assertOk();

        $row = $this->as($this->owner)->getJson('/api/v1/guards')->json('guards.0');
        $this->assertSame([90, 2, 5], [$row['ratingPercent'], $row['ratingCount'], $row['myScore']]);
        $this->as($this->owner)->get($row['people'][0]['photoUrl'])->assertOk();
        $this->as($this->owner)->getJson("/api/v1/guards/{$id}/details")->assertForbidden();
        $this->assertContains('مؤدب', array_column($this->as($this->primary)->getJson("/api/v1/guards/{$id}/details")->json('ratings'), 'comment'));

        $this->assertNotSame([], $this->as($this->owner)->getJson('/api/v1/guards/day')->assertOk()->json('shifts'));
        $this->as($this->owner)->deleteJson("/api/v1/guards/{$id}")->assertForbidden();
        $this->as($this->primary)->deleteJson("/api/v1/guards/{$id}")->assertOk();
        $this->assertSame([], $this->as($this->primary)->getJson('/api/v1/guards')->json('guards'));
        $this->assertSame([], $this->as($this->primary)->getJson('/api/v1/guards/day')->json('shifts'));
        $this->as($this->owner)->postJson("/api/v1/guards/{$id}/rate", ['score' => 1])->assertNotFound();
        $this->assertSame(1, ComplexGuard::count());
    }

    /* ── نگهبان و شیفت ─────────────────────────────────────────────────── */

    /** چهار الگوی «روزهای شیفت»، در بازه‌ی استخدام */
    public function test_the_shift_days_come_from_the_pattern_inside_the_employment(): void
    {
        $roster = app(GuardRoster::class);
        // ۱ تا ۱۰ دی ۱۴۰۵ = ۲۲ تا ۳۱ دسامبرِ ۲۰۲۶؛ ۱ دی سه‌شنبه است
        $first = CarbonImmutable::parse('2026-12-22', Jalali::zone());
        $days = function (array $card) use ($roster, $first): array {
            $guard = new ComplexGuard(['employed_from' => '2026-12-22', 'employed_to' => '2026-12-31', 'shift_from' => '08:00', 'shift_to' => '20:00', ...$card]);

            return array_values(array_filter(range(1, 12), fn (int $d): bool => $roster->worksOn($guard, $first->addDays($d - 1))));
        };

        $this->assertSame([1, 3, 5, 7, 9], $days(['shift_pattern' => 'odd']));
        $this->assertSame([2, 4, 6, 8, 10], $days(['shift_pattern' => 'even']));
        // سه‌شنبه و جمعه
        $this->assertSame([1, 4, 8], $days(['shift_pattern' => 'weekdays', 'shift_weekdays' => [2, 5]]));
        // «۳ روز در میان»: روزِ ۲ سرِ کار، ۳ و ۴ و ۵ نه، ۶ دوباره
        $this->assertSame([2, 6, 10], $days(['shift_pattern' => 'interval', 'shift_start' => '2026-12-23', 'shift_gap' => 3]));
        $this->assertSame([1, 3], $days(['shift_pattern' => 'odd', 'employed_to' => '2026-12-24']));
    }

    public function test_every_field_of_the_shift_is_required_and_belongs_to_its_pattern(): void
    {
        $send = fn (array $extra) => $this->as($this->primary)->postJson('/api/v1/guards', [...$this->guardBody(), ...$extra]);

        foreach (['employed_from', 'employed_to', 'shift_pattern', 'shift_from', 'shift_to', 'people'] as $field) {
            $send([$field => null])->assertStatus(422)->assertJsonValidationErrors($field);
        }
        $send(['people' => [['name' => 'بی شماره']]])->assertJsonValidationErrors('people.0.phone');
        $send(['shift_pattern' => 'weekdays', 'shift_weekdays' => []])->assertJsonValidationErrors('shift_weekdays');
        $send(['shift_pattern' => 'interval'])->assertJsonValidationErrors(['shift_start', 'shift_gap']);
        $send(['shift_pattern' => 'interval', 'shift_start' => '2026-12-22', 'shift_gap' => 0])->assertJsonValidationErrors('shift_gap');
        $send(['employed_from' => '2027-01-01', 'employed_to' => '2026-01-01'])->assertJsonValidationErrors('employed_to');
        $this->as($this->owner)->postJson('/api/v1/guards', $this->guardBody())->assertForbidden();
        $this->assertSame(0, ComplexGuard::count());
    }

    /** چند نگهبان در یک کارت با هم سرِ کارند؛ ویرایش همان کارت را عوض می‌کند و تقویم و «نگهبان‌های یک روز» همراهش می‌آیند */
    public function test_a_team_shares_one_schedule_and_the_card_is_the_only_way_to_change_it(): void
    {
        $today = ServiceSchedule::today();
        $day = $today->toDateString();
        $this->travelTo($today->setTime(9, 0));
        $id = $this->as($this->primary)->postJson('/api/v1/guards', $this->guardBody([
            ['name' => 'رضا کریمی', 'phone' => '09120001111'], ['name' => 'علی سعیدی', 'phone' => '09120002222', 'show_phone' => false],
        ]))->assertCreated()->json('id');

        $card = fn (User $user): array => $this->as($user)->getJson('/api/v1/guards')->assertOk()->json('guards.0');
        $this->assertSame(['رضا کریمی، علی سعیدی', '20:00'], [$card($this->owner)['name'], $card($this->owner)['onShiftUntil']]);
        $this->assertSame(['09120001111', null], array_column($card($this->owner)['people'], 'phone'));
        $this->assertSame(['09120001111', '09120002222'], array_column($card($this->primary)['people'], 'phone'));
        $this->assertSame($today->addDay()->toDateString(), $card($this->owner)['next']['date']);

        $shifts = fn (string $date): array => $this->as($this->owner)->getJson('/api/v1/guards/day?date='.$date)->assertOk()->json('shifts');
        $this->assertSame([true, '08:00', '20:00'], [$shifts($day)[0]['isNow'], $shifts($day)[0]['startTime'], $shifts($day)[0]['endTime']]);
        $events = fn (string $date): array => array_column($this->as($this->owner)->getJson("/api/v1/community-calendar?from={$date}&to={$date}")->json('data'), 'title');
        $this->assertSame(['نگهبانی: رضا کریمی، علی سعیدی'], $events($day));
        $this->as($this->owner)->getJson('/api/v1/guards/day?date=bad')->assertStatus(422);

        // ویرایش: یک نفر می‌ماند، نفرِ تازه می‌آید، شیفتِ شب به فردا می‌رود
        $kept = $card($this->primary)['people'][0]['id'];
        $this->as($this->primary)->postJson("/api/v1/guards/{$id}", $this->guardBody([
            ['id' => $kept, 'name' => 'رضا کریمی', 'phone' => '09120001111'], ['name' => 'حسن نوری', 'phone' => '09120003333'],
        ], ['shift_from' => '20:00', 'shift_to' => '08:00']))->assertOk();
        $this->assertSame(['رضا کریمی', 'حسن نوری'], array_column($card($this->primary)['people'], 'name'));
        $this->assertSame($kept, $card($this->primary)['people'][0]['id']);
        $this->assertTrue($shifts($day)[0]['endsNextDay']);
        $this->assertSame(3, GuardPerson::count(), 'سابقه‌ی نفرِ رفته پاک شد.');
        $this->assertContains('تغییر برنامه‌ی شیفت', array_column($this->as($this->primary)->getJson("/api/v1/guards/{$id}/details")->json('history'), 'summary'));

        // غیرفعال یعنی بی شیفت
        $this->as($this->primary)->postJson("/api/v1/guards/{$id}/active", ['active' => false])->assertOk();
        $this->assertSame([[], []], [$shifts($day), $events($day)]);
    }

    /** کارتِ پیش از برنامه‌ی خودکار با شیفت‌های دستیِ خودش می‌ماند تا مدیر برنامه بنویسد */
    public function test_an_old_card_keeps_its_manual_shifts_until_it_gets_a_schedule(): void
    {
        $guard = tap(new ComplexGuard(['name' => 'نگهبان قدیمی']), fn (ComplexGuard $g) => $g->forceFill(['complex_id' => $this->complex->id])->save());
        $tomorrow = ServiceSchedule::today()->addDay();
        $shift = tap(new GuardShift, fn (GuardShift $s) => $s->forceFill(['complex_id' => $this->complex->id, 'complex_guard_id' => $guard->id, 'starts_at' => ServiceSchedule::stored($tomorrow->setTime(7, 0)), 'ends_at' => ServiceSchedule::stored($tomorrow->setTime(15, 0)), 'status' => GuardShift::SCHEDULED])->save());
        $times = fn (): array => array_column($this->as($this->owner)->getJson('/api/v1/guards/day?date='.$tomorrow->toDateString())->assertOk()->json('shifts'), 'startTime');

        $this->assertSame(['07:00'], $times());
        $this->as($this->primary)->postJson("/api/v1/guards/{$guard->id}", $this->guardBody())->assertOk();
        $this->assertSame(['08:00'], $times());
        $this->assertSame(GuardShift::CANCELLED, $shift->fresh()->status);
    }

    public function test_guard_phone_follows_the_managers_choice_and_inactive_guards_leave_the_resident_view(): void
    {
        $open = $this->guardRow('نگهبان باز', '02155550001', true);
        $hidden = $this->guardRow('نگهبان بسته', '02155550002', false);

        $guards = collect($this->as($this->owner)->getJson('/api/v1/guards')->assertOk()->json('guards'))->keyBy('name');
        $this->assertSame('02155550001', $guards['نگهبان باز']['people'][0]['phone']);
        $this->assertNull($guards['نگهبان بسته']['people'][0]['phone']);
        $this->assertSame('02155550002', collect($this->as($this->primary)->getJson('/api/v1/guards')->json('guards'))->firstWhere('name', 'نگهبان بسته')['people'][0]['phone']);

        // دفترچه‌ی تلفن: همان مرز
        $book = array_column($this->as($this->owner)->getJson('/api/v1/phone-book')->assertOk()->json('items'), 'phone');
        $this->assertContains('02155550001', $book);
        $this->assertNotContains('02155550002', $book);

        $this->as($this->primary)->postJson("/api/v1/guards/{$open->id}/active", ['active' => false])->assertOk();
        $this->assertNotContains('نگهبان باز', array_column($this->as($this->owner)->getJson('/api/v1/guards')->json('guards'), 'name'));
        $this->assertSame(2, ComplexGuard::count(), 'نگهبان حذف نمی‌شود.');
        $this->assertSame($hidden->id, $hidden->fresh()->id);
    }

    public function test_a_report_reaches_managers_stays_private_and_changes_nothing_on_the_subject(): void
    {
        $service = $this->service();
        Notification::fake();

        $file = UploadedFile::fake()->image('p.jpg', 20, 20);
        $id = $this->as($this->owner)->post('/api/v1/operation-reports', [
            'subject_type' => 'service', 'subject_id' => $service->id, 'topic' => 'نیامدند', 'body' => 'سرویس انجام نشد', 'occurred_on' => now()->toDateString(), 'attachment' => $file,
        ], ['Accept' => 'application/json'])->assertCreated()->json('id');
        Notification::assertSentTo($this->primary, OperationNotification::class);

        $foreign = $this->foreignService();
        $this->as($this->owner)->postJson('/api/v1/operation-reports', ['subject_type' => 'service', 'subject_id' => $foreign->id, 'topic' => 'بیگانه', 'body' => 'متن بلند', 'occurred_on' => now()->toDateString()])->assertNotFound();

        $this->assertSame([], $this->as($this->neighbor)->getJson('/api/v1/operation-reports')->assertOk()->json('data'));
        $this->as($this->neighbor)->get("/api/v1/operation-reports/{$id}/attachment")->assertNotFound();
        $this->as($this->owner)->get("/api/v1/operation-reports/{$id}/attachment")->assertOk();
        $this->as($this->owner)->postJson("/api/v1/operation-reports/{$id}/respond", ['status' => 'resolved'])->assertForbidden();

        $this->as($this->primary)->postJson("/api/v1/operation-reports/{$id}/respond", ['status' => 'resolved', 'response' => 'پیگیری شد'])->assertOk();
        $this->assertSame('پیگیری شد', $this->as($this->owner)->getJson('/api/v1/operation-reports')->json('data.0.response'));
        $this->assertSame('رسیدگی‌شده', OperationReport::sole()->status->label());
    }

    /* ── حادثه ──────────────────────────────────────────────────────────── */

    public function test_incident_visibility_is_enforced_in_list_detail_and_attachment(): void
    {
        $id = $this->incident($this->owner);
        $this->as($this->owner)->post("/api/v1/incidents/{$id}/attachments", ['attachment' => UploadedFile::fake()->image('d.jpg', 20, 20)], ['Accept' => 'application/json'])->assertCreated();
        $attachment = DB::table('incident_attachments')->value('id');

        $seen = fn (User $u) => array_column($this->as($u)->getJson('/api/v1/incidents')->assertOk()->json('data'), 'id');

        // پیش‌فرض: فقط مدیران و ثبت‌کننده
        $this->assertSame([$id], $seen($this->owner));
        $this->assertSame([], $seen($this->neighbor));
        $this->as($this->neighbor)->getJson("/api/v1/incidents/{$id}")->assertNotFound();
        $this->as($this->neighbor)->get("/api/v1/incidents/{$id}/attachments/{$attachment}")->assertNotFound();
        $this->as($this->neighbor)->post("/api/v1/incidents/{$id}/attachments", ['attachment' => UploadedFile::fake()->image('n.jpg', 20, 20)], ['Accept' => 'application/json'])->assertNotFound();

        // واحدهای مشخص
        $this->as($this->primary)->patchJson("/api/v1/incidents/{$id}", ['visibility' => 'units'])->assertStatus(422);
        $foreignUnit = Unit::factory()->create(['complex_id' => Complex::factory()->create()->id]);
        $this->as($this->primary)->patchJson("/api/v1/incidents/{$id}", ['visibility' => 'units', 'unit_ids' => [$foreignUnit->id]])->assertStatus(422);
        $this->as($this->primary)->patchJson("/api/v1/incidents/{$id}", ['visibility' => 'units', 'unit_ids' => [$this->neighborUnit->id]])->assertOk();
        $this->assertSame([$id], $seen($this->neighbor));
        $this->as($this->neighbor)->get("/api/v1/incidents/{$id}/attachments/{$attachment}")->assertOk();

        // همه؛ ولی یادداشت و گزینه‌های مدیر به ساکن نمی‌رسد
        $this->as($this->primary)->patchJson("/api/v1/incidents/{$id}", ['visibility' => 'all', 'admin_note' => 'یادداشت محرمانه'])->assertOk();
        $tenant = $this->resident('09120000705', 'سوم', Unit::factory()->create(['complex_id' => $this->complex->id, 'unit_number' => '23']));
        $detail = $this->as($tenant)->getJson("/api/v1/incidents/{$id}")->assertOk();
        $this->assertStringNotContainsString('محرمانه', (string) json_encode($detail->json(), JSON_UNESCAPED_UNICODE));
        $this->assertSame([], $detail->json('managers'));
        $this->assertArrayNotHasKey('visibility', $detail->json('incident'));

        // برگشت به فقط‌مدیر
        $this->as($this->primary)->patchJson("/api/v1/incidents/{$id}", ['visibility' => 'managers'])->assertOk();
        $this->assertSame([], $seen($this->neighbor));
        $this->assertSame([$id], $seen($this->owner));
    }

    public function test_a_resident_files_only_for_their_own_unit_or_a_common_area_and_cannot_change_it(): void
    {
        $body = ['title' => 'نشتی سقف', 'category' => 'water', 'description' => 'آب از سقف می‌آید', 'occurred_on' => now()->toDateString()];

        $this->as($this->owner)->postJson('/api/v1/incidents', [...$body, 'unit_id' => $this->neighborUnit->id])->assertStatus(422)->assertJsonValidationErrors('unit_id');
        $foreignUnit = Unit::factory()->create(['complex_id' => Complex::factory()->create()->id]);
        $this->as($this->owner)->postJson('/api/v1/incidents', [...$body, 'unit_id' => $foreignUnit->id])->assertStatus(422);

        Notification::fake();
        $id = $this->as($this->owner)->postJson('/api/v1/incidents', [...$body, 'unit_id' => $this->ownerUnit->id])->assertCreated()->json('id');
        $this->as($this->owner)->postJson('/api/v1/incidents', [...$body, 'title' => 'فضای مشترک'])->assertCreated();
        Notification::assertSentTo($this->primary, OperationNotification::class);

        $row = Incident::findOrFail($id);
        $this->assertSame('registered', $row->status->value);
        $this->assertSame('managers', $row->visibility);

        $this->as($this->owner)->patchJson("/api/v1/incidents/{$id}", ['status' => 'resolved'])->assertForbidden();
        $this->as($this->owner)->postJson('/api/v1/incidents', [...$body, 'status' => 'resolved', 'visibility' => 'all'])->assertCreated();
        $this->assertSame('managers', Incident::latest('id')->first()->visibility, 'ساکن سیاست نمایش را تعیین نمی‌کند.');
    }

    public function test_status_changes_notify_the_reporter_and_history_survives_hidden_attachments(): void
    {
        $id = $this->incident($this->owner);
        $this->as($this->owner)->post("/api/v1/incidents/{$id}/attachments", ['attachment' => UploadedFile::fake()->image('d.jpg', 20, 20)], ['Accept' => 'application/json'])->assertCreated();
        $attachment = DB::table('incident_attachments')->value('id');

        // مسئولِ پیگیری فقط کسی است که مجوزِ همین کار را دارد
        $this->as($this->primary)->patchJson("/api/v1/incidents/{$id}", ['assignee_id' => $this->sub->id])->assertStatus(422);
        $this->grant([ManagerPermission::Incidents->value]);
        Notification::fake();
        $this->as($this->primary)->patchJson("/api/v1/incidents/{$id}", ['status' => 'resolved', 'public_note' => 'تعمیر شد', 'assignee_id' => $this->sub->id])->assertOk();
        Notification::assertSentTo($this->owner, OperationNotification::class);
        $this->as($this->primary)->patchJson("/api/v1/incidents/{$id}", ['assignee_id' => $this->owner->id])->assertStatus(422);

        $this->as($this->primary)->postJson("/api/v1/incidents/{$id}/attachments/{$attachment}/hide")->assertOk();
        $this->as($this->owner)->get("/api/v1/incidents/{$id}/attachments/{$attachment}")->assertNotFound();
        $this->as($this->primary)->get("/api/v1/incidents/{$id}/attachments/{$attachment}")->assertOk();
        $this->assertSame(1, DB::table('incident_attachments')->count());

        $owner = $this->as($this->owner)->getJson("/api/v1/incidents/{$id}")->assertOk();
        $this->assertSame([], $owner->json('incident.attachments'));
        $history = $owner->json('history');
        $this->assertContains('تعمیر شد', array_column($history, 'note'));
        $this->assertNull($history[0]['actor'], 'ساکن نام انجام‌دهنده را نمی‌گیرد.');
        $this->assertNotContains('پنهان‌کردن پیوست «d.jpg»', array_column($history, 'summary'));
        $this->assertContains('پنهان‌کردن پیوست «d.jpg»', array_column($this->as($this->primary)->getJson("/api/v1/incidents/{$id}")->json('history'), 'summary'));
    }

    public function test_an_incident_never_creates_an_expense_and_one_expense_links_to_one_incident(): void
    {
        $first = $this->incident($this->owner);
        $second = $this->incident($this->owner, 'دوم');
        $this->assertSame(0, Expense::count());

        $expense = Expense::factory()->create(['complex_id' => $this->complex->id, 'amount' => 300000]);
        $this->as($this->primary)->patchJson("/api/v1/incidents/{$first}", ['expense_id' => $expense->id])->assertOk();
        $this->as($this->primary)->patchJson("/api/v1/incidents/{$second}", ['expense_id' => $expense->id])->assertStatus(422)->assertJsonValidationErrors('expense_id');
        $this->assertSame(1, Expense::count());
        $this->assertSame($expense->id, Incident::findOrFail($first)->expense_id);
    }

    /* ── کمکی ───────────────────────────────────────────────────────────── */

    private function resident(string $phone, string $name, Unit $unit): User
    {
        $user = User::factory()->create(['complex_id' => $this->complex->id, 'role' => UserRole::Owner, 'is_active' => true, 'phone' => $phone, 'name' => $name]);
        app(TenureService::class)->open($unit, $user, ResidentRelation::Owner, 100, now()->subYear());

        return $user;
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function serviceBody(array $extra = []): array
    {
        return ['title' => 'سرویس آسانسور', 'category' => 'elevator', 'repeat' => 'once', 'start_date' => ServiceSchedule::today()->toDateString(), 'start_time' => '09:00', 'contact_phone' => '02155550099', ...$extra];
    }

    /** @param  array<string, mixed>  $extra */
    private function service(array $extra = []): PeriodicService
    {
        $id = $this->as($this->primary)->postJson('/api/v1/services', $this->serviceBody($extra))->assertCreated()->json('id');

        return PeriodicService::findOrFail($id);
    }

    private function foreignService(): PeriodicService
    {
        $service = new PeriodicService(['title' => 'بیگانه', 'category' => 'other', 'repeat' => 'once', 'start_date' => now()->toDateString(), 'start_time' => '09:00']);
        $service->forceFill(['complex_id' => Complex::factory()->create()->id, 'status' => 'active'])->save();

        return $service;
    }

    /**
     * هر روزِ هفته، ۸ تا ۲۰
     *
     * @param  list<array<string, mixed>>|null  $people
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function guardBody(?array $people = null, array $extra = []): array
    {
        return [
            'people' => $people ?? [['name' => 'نگهبان یک', 'phone' => '02155550000']],
            'employed_from' => ServiceSchedule::today()->subMonth()->toDateString(), 'employed_to' => ServiceSchedule::today()->addYear()->toDateString(),
            'shift_pattern' => 'weekdays', 'shift_weekdays' => [0, 1, 2, 3, 4, 5, 6], 'shift_from' => '08:00', 'shift_to' => '20:00', ...$extra,
        ];
    }

    private function guardRow(string $name = 'نگهبان یک', string $phone = '02155550000', bool $show = true): ComplexGuard
    {
        $id = $this->as($this->primary)->postJson('/api/v1/guards', $this->guardBody([['name' => $name, 'phone' => $phone, 'show_phone' => $show]]))->assertCreated()->json('id');

        return ComplexGuard::findOrFail($id);
    }

    private function incident(User $by, string $title = 'خسارت سقف'): int
    {
        return (int) $this->as($by)->postJson('/api/v1/incidents', ['title' => $title, 'category' => 'water', 'description' => 'شرح کامل', 'occurred_on' => now()->toDateString()])->assertCreated()->json('id');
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
