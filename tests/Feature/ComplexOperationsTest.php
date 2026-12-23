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
use App\Models\GuardShift;
use App\Models\Incident;
use App\Models\OperationEvent;
use App\Models\OperationReport;
use App\Models\PeriodicService;
use App\Models\ServiceRating;
use App\Models\Unit;
use App\Models\User;
use App\Notifications\OperationNotification;
use App\Services\Account\MembershipLedger;
use App\Services\Operations\ServiceSchedule;
use App\Services\ReportService;
use App\Services\Units\TenureService;
use App\Support\Jalali;
use App\Support\NotificationPreferences;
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
        $this->as($this->sub)->postJson('/api/v1/services', $this->serviceBody(['admin_note' => 'یادداشتِ محرمانه', 'estimated_cost' => 5000000]))->assertCreated();

        $view = $this->as($this->owner)->getJson('/api/v1/services')->assertOk();
        $text = (string) json_encode($view->json(), JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('سرویس آسانسور', $text);
        $this->assertStringNotContainsString('محرمانه', $text);
        $this->assertArrayNotHasKey('estimatedCost', $view->json('data.0'));
        $this->assertFalse($view->json('can.manage'));

        $this->assertEquals(5000000, $this->as($this->primary)->getJson('/api/v1/services')->json('data.0.estimatedCost'));
        $this->as($this->owner)->getJson('/api/v1/services/expense-options')->assertForbidden();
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
        $this->assertContains('تغییرِ برنامه', array_column($history, 'summary'));
    }

    public function test_recording_a_schedule_creates_no_expense_and_a_linked_expense_is_not_counted_twice(): void
    {
        $id = $this->as($this->primary)->postJson('/api/v1/services', $this->serviceBody(['estimated_cost' => 9000000]))->assertCreated()->json('id');
        $this->assertSame(0, Expense::count());
        $period = Jalali::currentPeriod();
        $this->assertSame(0.0, (new ReportService($this->complex))->monthlyExpense($period));

        $expense = Expense::factory()->create(['complex_id' => $this->complex->id, 'amount' => 700000, 'period' => $period]);
        $this->as($this->primary)->postJson("/api/v1/services/{$id}/expense", ['expense_id' => $expense->id])->assertOk();

        $this->assertEquals(700000, $this->as($this->primary)->getJson('/api/v1/services')->json('data.0.expensesTotal'));
        $this->assertSame(700000.0, (new ReportService($this->complex))->monthlyExpense($period), 'پیوند هزینه را دوبار نشمرد.');

        // فرمِ پیوند می‌داند هزینه به کدام سرویس وصل است؛ جزئیات همان را نشان می‌دهد
        $this->assertSame($id, $this->as($this->primary)->getJson('/api/v1/services/expense-options')->json('data.0.serviceId'));
        $this->assertSame([$expense->id], array_column($this->as($this->primary)->getJson("/api/v1/services/{$id}/details")->json('expenses'), 'id'));

        $foreign = Expense::factory()->create(['complex_id' => Complex::factory()->create()->id]);
        $this->as($this->primary)->postJson("/api/v1/services/{$id}/expense", ['expense_id' => $foreign->id])->assertStatus(422);
    }

    public function test_a_resident_rates_once_a_period_and_only_managers_see_who(): void
    {
        $service = $this->service();
        $this->as($this->owner)->postJson("/api/v1/services/{$service->id}/rate", ['score' => 6])->assertStatus(422);
        $this->as($this->primary)->postJson("/api/v1/services/{$service->id}/rate", ['score' => 5])->assertForbidden();

        $this->as($this->owner)->postJson("/api/v1/services/{$service->id}/rate", ['score' => 2, 'comment' => 'نظرِ من'])->assertOk();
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
        $guard = $this->guardRow();
        $shift = new GuardShift;
        $shift->forceFill(['complex_id' => $this->complex->id, 'complex_guard_id' => $guard->id, 'starts_at' => ServiceSchedule::stored(ServiceSchedule::today()->setTime(8, 0)), 'ends_at' => ServiceSchedule::stored(ServiceSchedule::today()->setTime(16, 0)), 'status' => 'scheduled'])->save();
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

    /** کانالِ خاموشِ «تنظیماتِ اعلان» واقعاً خاموش است */
    public function test_a_member_who_muted_the_channel_gets_nothing(): void
    {
        $this->service(['title' => 'امروز', 'repeat' => 'weekly', 'weekdays' => [0, 1, 2, 3, 4, 5, 6]]);
        app(NotificationPreferences::class)->set($this->owner, NotificationChannelKey::Operations, false);
        Notification::fake();
        Artisan::call('operations:alerts');

        Notification::assertNotSentTo($this->owner, OperationNotification::class);
        Notification::assertSentTo($this->neighbor, OperationNotification::class);
    }

    public function test_a_removed_service_leaves_every_view_and_its_history_stays(): void
    {
        $service = $this->service(['category' => 'other', 'category_other' => 'لایروبیِ فاضلاب', 'contact_name' => 'پیمانکار', 'contact_phone' => '02155559999']);
        $this->as($this->primary)->postJson('/api/v1/services', $this->serviceBody(['category' => 'other']))->assertStatus(422)->assertJsonValidationErrors('category_other');
        $this->assertSame('لایروبیِ فاضلاب', $this->as($this->owner)->getJson('/api/v1/services')->json('data.0.categoryLabel'));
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
        $id = $this->as($this->primary)->post('/api/v1/guards', ['name' => 'رضا', 'photo' => UploadedFile::fake()->image('g.jpg', 20, 20)], ['Accept' => 'application/json'])->assertCreated()->json('id');
        $this->as($this->primary)->post('/api/v1/guards', ['name' => 'بد', 'photo' => UploadedFile::fake()->create('g.svg', 1, 'image/svg+xml')], ['Accept' => 'application/json'])->assertStatus(422);
        $this->as($this->primary)->postJson("/api/v1/guards/{$id}/rate", ['score' => 5])->assertForbidden();
        $this->as($this->owner)->postJson("/api/v1/guards/{$id}/rate", ['score' => 2])->assertOk();
        $this->as($this->owner)->postJson("/api/v1/guards/{$id}/rate", ['score' => 5])->assertOk();
        $this->as($this->neighbor)->postJson("/api/v1/guards/{$id}/rate", ['score' => 4, 'comment' => 'مؤدب'])->assertOk();

        $row = $this->as($this->owner)->getJson('/api/v1/guards')->json('guards.0');
        $this->assertSame([90, 2, 5], [$row['ratingPercent'], $row['ratingCount'], $row['myScore']]);
        $this->as($this->owner)->get($row['photoUrl'])->assertOk();
        $this->as($this->owner)->getJson("/api/v1/guards/{$id}/details")->assertForbidden();
        $this->assertContains('مؤدب', array_column($this->as($this->primary)->getJson("/api/v1/guards/{$id}/details")->json('ratings'), 'comment'));

        $day = ServiceSchedule::today()->addDay()->toDateString();
        $this->as($this->primary)->postJson("/api/v1/guards/{$id}/shifts", ['from' => $day, 'to' => $day, 'start_time' => '08:00', 'end_time' => '16:00'])->assertCreated();
        $this->as($this->owner)->deleteJson("/api/v1/guards/{$id}")->assertForbidden();
        $this->as($this->primary)->deleteJson("/api/v1/guards/{$id}")->assertOk();
        $this->assertSame([], $this->as($this->primary)->getJson('/api/v1/guards')->json('guards'));
        $this->assertSame('cancelled', GuardShift::sole()->status);
        $this->as($this->owner)->postJson("/api/v1/guards/{$id}/rate", ['score' => 1])->assertNotFound();
        $this->assertSame(1, ComplexGuard::count());
    }

    /* ── نگهبان و شیفت ─────────────────────────────────────────────────── */

    public function test_shifts_refuse_overlap_and_rerunning_a_plan_creates_nothing_new(): void
    {
        $guard = $this->guardRow();
        $day = ServiceSchedule::today()->addDay()->toDateString();
        $last = ServiceSchedule::today()->addDays(3)->toDateString();
        $plan = ['from' => $day, 'to' => $last, 'start_time' => '08:00', 'end_time' => '16:00'];

        $first = $this->as($this->primary)->postJson("/api/v1/guards/{$guard->id}/shifts", $plan)->assertCreated();
        $this->assertCount(3, array_filter($first->json('results'), fn ($r) => $r['ok']));

        $again = $this->as($this->primary)->postJson("/api/v1/guards/{$guard->id}/shifts", $plan)->assertOk();
        $this->assertSame([], array_filter($again->json('results'), fn ($r) => $r['ok']));
        $this->assertSame(3, GuardShift::count());

        // نیمه‌تداخل با همان نگهبان رد؛ نگهبانِ دیگر آزاد
        $overlap = $this->as($this->primary)->postJson("/api/v1/guards/{$guard->id}/shifts", ['from' => $day, 'to' => $day, 'start_time' => '15:00', 'end_time' => '18:00'])->assertOk();
        $this->assertFalse($overlap->json('results.0.ok'));
        $other = $this->guardRow('نگهبان دو');
        $this->as($this->primary)->postJson("/api/v1/guards/{$other->id}/shifts", ['from' => $day, 'to' => $day, 'start_time' => '15:00', 'end_time' => '18:00'])->assertCreated();

        // شیفتِ شب به روزِ بعد می‌رود و با شیفتِ صبحِ فردا تداخل دارد
        $night = $this->guardRow('نگهبان شب');
        $this->as($this->primary)->postJson("/api/v1/guards/{$night->id}/shifts", ['from' => $day, 'to' => $day, 'start_time' => '22:00', 'end_time' => '06:00'])->assertCreated();
        $nextDay = ServiceSchedule::today()->addDays(2)->toDateString();
        $clash = $this->as($this->primary)->postJson("/api/v1/guards/{$night->id}/shifts", ['from' => $nextDay, 'to' => $nextDay, 'start_time' => '05:00', 'end_time' => '07:00'])->assertOk();
        $this->assertFalse($clash->json('results.0.ok'));
    }

    public function test_a_shift_is_changed_with_history_and_a_cancelled_one_leaves_the_calendar(): void
    {
        $guard = $this->guardRow();
        $day = ServiceSchedule::today()->addDay()->toDateString();
        $this->as($this->primary)->postJson("/api/v1/guards/{$guard->id}/shifts", ['from' => $day, 'to' => $day, 'start_time' => '08:00', 'end_time' => '16:00'])->assertCreated();
        $shift = GuardShift::sole();

        $this->as($this->owner)->putJson("/api/v1/guard-shifts/{$shift->id}", ['date' => $day, 'start_time' => '09:00', 'end_time' => '17:00'])->assertForbidden();
        $this->as($this->primary)->putJson("/api/v1/guard-shifts/{$shift->id}", ['date' => $day, 'start_time' => '09:00', 'end_time' => '17:00'])->assertOk();
        $this->assertSame('09:00', $this->as($this->owner)->getJson('/api/v1/guards')->json('shifts.0.startTime'));
        $this->assertSame(1, OperationEvent::where('subject_type', 'shift')->where('summary', 'تغییرِ شیفت')->count());

        $events = fn () => $this->as($this->owner)->getJson("/api/v1/community-calendar?from={$day}&to={$day}")->json('data');
        $this->assertCount(1, $events());

        $this->as($this->primary)->postJson("/api/v1/guard-shifts/{$shift->id}/cancel", ['reason' => 'مرخصی نگهبان'])->assertOk();
        $this->as($this->primary)->postJson("/api/v1/guard-shifts/{$shift->id}/cancel", ['reason' => 'مرخصی نگهبان'])->assertStatus(409);
        $this->assertSame([], $events());
        $this->assertSame([], $this->as($this->owner)->getJson('/api/v1/guards')->json('shifts'));
        $this->assertSame('cancelled', $this->as($this->primary)->getJson('/api/v1/guards')->json('shifts.0.status'));
        $this->as($this->primary)->putJson("/api/v1/guard-shifts/{$shift->id}", ['date' => $day, 'start_time' => '09:00', 'end_time' => '17:00'])->assertStatus(409);

        // لغو جای همان ساعت را آزاد می‌کند
        $this->as($this->primary)->postJson("/api/v1/guards/{$guard->id}/shifts", ['from' => $day, 'to' => $day, 'start_time' => '09:00', 'end_time' => '17:00'])->assertCreated();
    }

    public function test_guard_phone_follows_the_managers_choice_and_inactive_guards_leave_the_resident_view(): void
    {
        $open = $this->guardRow('نگهبان باز', '02155550001', true);
        $hidden = $this->guardRow('نگهبان بسته', '02155550002', false);

        $guards = collect($this->as($this->owner)->getJson('/api/v1/guards')->assertOk()->json('guards'))->keyBy('name');
        $this->assertSame('02155550001', $guards['نگهبان باز']['phone']);
        $this->assertNull($guards['نگهبان بسته']['phone']);
        $this->assertSame('02155550002', collect($this->as($this->primary)->getJson('/api/v1/guards')->json('guards'))->firstWhere('name', 'نگهبان بسته')['phone']);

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
        $this->as($this->primary)->patchJson("/api/v1/incidents/{$id}", ['visibility' => 'all', 'admin_note' => 'یادداشتِ محرمانه'])->assertOk();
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
        $this->assertSame('managers', Incident::latest('id')->first()->visibility, 'ساکن سیاستِ نمایش را تعیین نمی‌کند.');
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
        $this->assertNull($history[0]['actor'], 'ساکن نامِ انجام‌دهنده را نمی‌گیرد.');
        $this->assertNotContains('پنهان‌کردنِ پیوست «d.jpg»', array_column($history, 'summary'));
        $this->assertContains('پنهان‌کردنِ پیوست «d.jpg»', array_column($this->as($this->primary)->getJson("/api/v1/incidents/{$id}")->json('history'), 'summary'));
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
        return ['title' => 'سرویس آسانسور', 'category' => 'elevator', 'repeat' => 'once', 'start_date' => ServiceSchedule::today()->toDateString(), 'start_time' => '09:00', ...$extra];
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

    private function guardRow(string $name = 'نگهبان یک', ?string $phone = '02155550000', bool $show = true): ComplexGuard
    {
        $id = $this->as($this->primary)->postJson('/api/v1/guards', ['name' => $name, 'phone' => $phone, 'show_phone' => $show])->assertCreated()->json('id');

        return ComplexGuard::findOrFail($id);
    }

    private function incident(User $by, string $title = 'خسارت سقف'): int
    {
        return (int) $this->as($by)->postJson('/api/v1/incidents', ['title' => $title, 'category' => 'water', 'description' => 'شرحِ کامل', 'occurred_on' => now()->toDateString()])->assertCreated()->json('id');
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
