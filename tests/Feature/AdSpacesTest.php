<?php

namespace Tests\Feature;

use App\Enums\ManagerPermission;
use App\Enums\PlanTier;
use App\Enums\UserRole;
use App\Models\AdBooking;
use App\Models\Complex;
use App\Models\User;
use App\Notifications\OperationNotification;
use App\Services\Operations\ServiceSchedule;
use App\Support\Jalali;
use App\Support\PrivateFiles;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\BuildsCommunity;
use Tests\Concerns\TestPlans;
use Tests\TestCase;

/** فضاهای تبلیغاتی (۱۶/۱۱): رزروِ بی تداخل، وضعیت از تاریخ، فایلِ خصوصی، تاریخچه و تماسِ خودکار در دفترچه تلفن. */
class AdSpacesTest extends TestCase
{
    use BuildsCommunity, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(PrivateFiles::name());
        $this->buildCommunity(PlanTier::Advanced, 'commercial');
    }

    public function test_the_status_follows_the_booking_dates(): void
    {
        $id = $this->space();
        $status = fn (): string => $this->as($this->primary)->getJson('/api/v1/ad-spaces')->assertOk()->json('data.0.status');
        $this->assertSame('free', $status());

        $this->book($id, 10, 40)->assertCreated();
        $this->assertSame('reserved', $status());
        $this->travel(12)->days();
        $this->assertSame('running', $status());
        $this->travel(40)->days();
        $this->assertSame('free', $status());

        $detail = $this->as($this->primary)->getJson("/api/v1/ad-spaces/{$id}")->assertOk();
        $detail->assertJsonPath('bookings.0.statusLabel', 'پایان‌یافته')->assertJsonPath('bookings.0.days', 31)->assertJsonPath('space.booking', null);
        $this->assertSame(['ایجاد فضا', 'قرارداد با «کافه نمونه»'], array_column($detail->json('history'), 'summary'));

        $this->as($this->primary)->putJson("/api/v1/ad-spaces/{$id}", ['name' => 'بیلبورد ورودی', 'is_active' => false])->assertOk();
        $this->assertSame('out', $status());
        $this->book($id, 100, 110)->assertStatus(409);
    }

    public function test_two_live_bookings_never_overlap(): void
    {
        $id = $this->space();
        $first = $this->book($id, 10, 20)->assertCreated()->json('id');
        foreach ([[5, 10], [20, 25], [12, 15], [1, 60]] as [$from, $to]) {
            $this->book($id, $from, $to)->assertStatus(422)->assertJsonValidationErrors('starts_on');
        }
        $second = $this->book($id, 21, 30)->assertCreated()->json('id');

        // ویرایش با خودش تداخل ندارد، با دیگری دارد
        $this->as($this->primary)->putJson("/api/v1/ad-spaces/bookings/{$second}", $this->body(22, 35))->assertOk();
        $this->as($this->primary)->putJson("/api/v1/ad-spaces/bookings/{$second}", $this->body(15, 35))->assertStatus(422);

        // لغو جا را آزاد می‌کند و ردیف با دلیلش می‌ماند
        $this->as($this->primary)->postJson("/api/v1/ad-spaces/bookings/{$first}/cancel")->assertStatus(422);
        $this->as($this->primary)->postJson("/api/v1/ad-spaces/bookings/{$first}/cancel", ['reason' => 'انصراف'])->assertOk();
        $this->as($this->primary)->postJson("/api/v1/ad-spaces/bookings/{$first}/cancel", ['reason' => 'باز هم'])->assertStatus(409);
        $this->book($id, 10, 20)->assertCreated();
        $this->assertSame('انصراف', AdBooking::query()->findOrFail($first)->cancel_reason);
    }

    public function test_the_contact_is_in_the_managers_phone_book_while_the_booking_lives(): void
    {
        $id = $this->space();
        $this->book($id, 0, 5)->assertCreated();
        $find = fn (User $by, string $q): array => $this->as($by)->getJson('/api/v1/phone-book?q='.urlencode($q))->assertOk()->json('items');

        $row = $find($this->primary, 'تبلیغات')[0];
        $this->assertSame(['سارا رابط', '09121110000', 'تبلیغات کافه نمونه، بیلبورد ورودی', false], [$row['name'], $row['phone'], $row['role'], $row['canEdit']]);
        $this->assertCount(1, $find($this->primary, '09121110000'));
        // طرفِ تجاریِ مدیر در دفترچه‌ی واحد نیست
        $this->assertSame([], $find($this->owner, 'تبلیغات'));

        $this->travel(7)->days();
        $this->assertSame([], $find($this->primary, 'تبلیغات'));
    }

    public function test_files_are_private_and_land_on_the_space_or_its_booking(): void
    {
        $id = $this->space();
        $booking = $this->book($id, 0, 5)->assertCreated()->json('id');
        $this->as($this->primary)->post("/api/v1/ad-spaces/{$id}/files", ['file' => UploadedFile::fake()->image('board.jpg', 40, 30)], ['Accept' => 'application/json'])->assertCreated();
        $this->as($this->primary)->post("/api/v1/ad-spaces/bookings/{$booking}/files", ['file' => UploadedFile::fake()->createWithContent('contract.pdf', "%PDF-1.4\n%\xE2\xE3\n1 0 obj\n<<>>\nendobj\n%%EOF"), 'description' => 'قرارداد'], ['Accept' => 'application/json'])->assertCreated();

        $detail = $this->as($this->primary)->getJson("/api/v1/ad-spaces/{$id}")->assertOk();
        $this->assertNotNull($detail->json('space.cover'));
        $this->assertSame('قرارداد', $detail->json('bookings.0.files.0.description'));
        $url = $detail->json('bookings.0.files.0.url');
        $this->as($this->primary)->get($url)->assertOk();
        $this->as($this->owner)->get($url, ['Accept' => 'application/json'])->assertForbidden();
        $this->as($this->stranger())->get($url, ['Accept' => 'application/json'])->assertNotFound();

        // فایلِ معتبر از مجتمعِ دیگر هم جایی نمی‌نشیند
        foreach (["{$id}/files", "bookings/{$booking}/files"] as $path) {
            $this->as($this->stranger())->post("/api/v1/ad-spaces/{$path}", ['file' => UploadedFile::fake()->image('x.jpg', 20, 20)], ['Accept' => 'application/json'])->assertNotFound();
        }

        $file = $detail->json('bookings.0.files.0.id');
        $this->as($this->primary)->deleteJson("/api/v1/ad-spaces/files/{$file}")->assertOk();
        $this->as($this->primary)->get($url, ['Accept' => 'application/json'])->assertNotFound();
    }

    public function test_removing_a_space_cancels_what_is_left_of_it(): void
    {
        $id = $this->space();
        $booking = $this->book($id, 0, 5)->assertCreated()->json('id');
        $this->as($this->primary)->deleteJson("/api/v1/ad-spaces/{$id}")->assertOk()->assertJsonPath('message', 'فضا حذف شد و ۱ قراردادش لغو شد.');
        $this->assertSame([], $this->as($this->primary)->getJson('/api/v1/ad-spaces')->json('data'));
        $this->as($this->primary)->getJson("/api/v1/ad-spaces/{$id}")->assertNotFound();
        $this->as($this->primary)->putJson("/api/v1/ad-spaces/bookings/{$booking}", $this->body(0, 9))->assertNotFound();
        $this->assertNotNull(AdBooking::query()->findOrFail($booking)->cancelled_at);
    }

    public function test_only_the_primary_manager_of_an_advanced_commercial_complex_gets_in(): void
    {
        $id = $this->space();
        $this->permit($this->owner, ...ManagerPermission::cases());
        foreach ([$this->owner, $this->neighbor] as $member) {
            $this->as($member)->getJson('/api/v1/ad-spaces')->assertForbidden();
            $this->as($member)->postJson("/api/v1/ad-spaces/{$id}/bookings", $this->body(0, 5))->assertForbidden();
        }
        $stranger = $this->stranger();
        $this->as($stranger)->getJson("/api/v1/ad-spaces/{$id}")->assertNotFound();
        $this->as($stranger)->postJson("/api/v1/ad-spaces/{$id}/bookings", $this->body(0, 5))->assertNotFound();

        DB::table('subscriptions')->where('complex_id', $this->complex->id)->delete();
        TestPlans::subscribe($this->complex, PlanTier::Professional);
        $this->as($this->primary)->getJson('/api/v1/ad-spaces')->assertStatus(402);
        Complex::query()->whereKey($this->complex->id)->update(['type' => 'residential']);
        $this->as($this->primary)->getJson('/api/v1/ad-spaces')->assertForbidden();
    }

    public function test_the_input_is_checked_on_the_server(): void
    {
        $id = $this->space();
        $this->as($this->primary)->postJson('/api/v1/ad-spaces', ['name' => '', 'is_active' => true])->assertStatus(422)->assertJsonValidationErrors('name');
        $post = fn (array $change): TestResponse => $this->as($this->primary)->postJson("/api/v1/ad-spaces/{$id}/bookings", [...$this->body(5, 9), ...$change]);
        $post(['contact_phone' => 'abc'])->assertStatus(422)->assertJsonValidationErrors('contact_phone');
        $post(['ends_on' => ServiceSchedule::today()->toDateString()])->assertStatus(422)->assertJsonValidationErrors('ends_on');
        $post(['amount_rial' => -5])->assertStatus(422)->assertJsonValidationErrors('amount_rial');
        $post(['brand' => ''])->assertStatus(422)->assertJsonValidationErrors('brand');
        $this->assertSame(0, AdBooking::query()->count());
    }

    public function test_the_manager_hears_once_before_an_ad_ends(): void
    {
        $this->book($this->space(), 0, 6)->assertCreated();
        Notification::fake();
        $this->artisan('operations:alerts');
        $this->artisan('operations:alerts');
        Notification::assertSentToTimes($this->primary, OperationNotification::class, 1);
    }

    public function test_capacity_counts_only_ads_that_are_shown_together(): void
    {
        $id = $this->space(['kind' => 'screen', 'capacity' => 2]);
        $this->book($id, 0, 29)->assertCreated();
        $this->book($id, 10, 19)->assertCreated();
        $this->book($id, 15, 40)->assertStatus(422)->assertJsonValidationErrors('starts_on');
        // از روزِ بیستم یک جا خالی است
        $this->book($id, 20, 40)->assertCreated();

        $row = $this->as($this->primary)->getJson('/api/v1/ad-spaces')->assertOk()->json('data.0');
        $this->assertSame([2, 1, ServiceSchedule::today()->toDateString()], [$row['capacity'], $row['usedToday'], $row['freeFrom']]);
        // ۳۰ روز × ۲ جا؛ ۳۰ + ۱۰ + ۱۰ روزِ فروخته
        $this->assertSame([83, 10], [$row['sold30'], $row['freeDays30']]);

        $save = fn (int $capacity) => $this->as($this->primary)->putJson("/api/v1/ad-spaces/{$id}", ['name' => 'نمایشگر', 'capacity' => $capacity, 'is_active' => true]);
        $save(1)->assertStatus(422)->assertJsonValidationErrors('capacity');
        $save(3)->assertOk();
        $this->book($id, 15, 18)->assertCreated();
    }

    public function test_ads_on_different_hours_or_weekdays_share_one_place(): void
    {
        $id = $this->space();
        $this->book($id, 0, 30, ['show_from' => '08:00', 'show_to' => '14:00'])->assertCreated();
        $this->book($id, 0, 30, ['show_from' => '13:00', 'show_to' => '20:00'])->assertStatus(422);
        $this->book($id, 0, 30, ['show_from' => '14:00', 'show_to' => '20:00', 'show_weekdays' => [6, 0]])->assertCreated();
        $this->book($id, 0, 30, ['show_from' => '14:00', 'show_to' => '20:00', 'show_weekdays' => [1, 2]])->assertCreated();
        $this->book($id, 0, 30, ['show_from' => '14:00', 'show_to' => '20:00', 'show_weekdays' => [2, 3]])->assertStatus(422);
        $this->book($id, 40, 50, ['show_from' => '14:00'])->assertStatus(422)->assertJsonValidationErrors('show_to');
        $this->book($id, 40, 50, ['show_from' => '14:00', 'show_to' => '09:00'])->assertStatus(422)->assertJsonValidationErrors('show_to');
        $this->book($id, 40, 4000)->assertStatus(422)->assertJsonValidationErrors('ends_on');

        $rows = $this->as($this->primary)->getJson("/api/v1/ad-spaces/{$id}")->assertOk()->json('bookings');
        $this->assertContains('شنبه، یکشنبه؛ ۱۴:۰۰ تا ۲۰:۰۰', array_column($rows, 'showLabel'));
    }

    public function test_the_schedule_shows_who_is_on_each_day_of_the_month(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-22 09:00', Jalali::zone()));
        $id = $this->space(['capacity' => 2]);
        $this->book($id, 0, 9)->assertCreated();
        $this->book($id, 5, 60, ['show_weekdays' => [6]])->assertCreated();

        $month = $this->as($this->primary)->getJson('/api/v1/ad-spaces/schedule')->assertOk();
        $month->assertJsonPath('month', '1405-10')->assertJsonPath('label', 'دی ۱۴۰۵')->assertJsonCount(30, 'dates')->assertJsonPath('dates.0', '2026-12-22');
        // ۱ دی سه‌شنبه است؛ شنبه‌ها ۵، ۱۲، ۱۹ و ۲۶ — و قراردادِ دوم از ۶ دی
        $this->assertSame(['2027-01-02', '2027-01-09', '2027-01-16'], $month->json('spaces.0.bookings.1.shows'));
        $this->assertSame([1, 1, 0, 1], [$month->json('spaces.0.used.0'), $month->json('spaces.0.used.9'), $month->json('spaces.0.used.10'), $month->json('spaces.0.used.11')]);
        $this->as($this->primary)->getJson('/api/v1/ad-spaces/schedule?month=1405-13')->assertStatus(422);
    }

    public function test_money_is_received_up_to_the_contract_and_a_mistake_is_voided(): void
    {
        $id = $this->space();
        $booking = $this->book($id, 0, 29, ['contract_no' => 'ق-۱۲'])->assertCreated()->json('id');
        $pay = fn (int $amount, int $day = 0): TestResponse => $this->as($this->primary)->postJson("/api/v1/ad-spaces/bookings/{$booking}/payments", ['amount_rial' => $amount, 'paid_on' => ServiceSchedule::today()->addDays($day)->toDateString()]);
        $first = $pay(60_000_000)->assertCreated()->json('id');
        $pay(40_000_000)->assertStatus(422)->assertJsonPath('errors.amount_rial.0', 'مانده‌ی این قرارداد ۳۰,۰۰۰,۰۰۰ ریال است.');
        $pay(10_000, 1)->assertStatus(422)->assertJsonValidationErrors('paid_on');

        $list = fn (string $query = ''): TestResponse => $this->as($this->primary)->getJson('/api/v1/ad-spaces/contracts'.$query)->assertOk();
        $list('?status=owed')->assertJsonPath('data.0.leftRial', 30_000_000)->assertJsonPath('data.0.paidRial', 60_000_000)->assertJsonPath('data.0.spaceName', 'بیلبورد ورودی');
        $list('?q='.urlencode('كافه نمونه'))->assertJsonPath('meta.total', 1);
        $list('?q='.urlencode('ق-12'))->assertJsonPath('meta.total', 1);
        $list('?q='.urlencode('ناموجود'))->assertJsonPath('meta.total', 0);
        $list('?status=reserved')->assertJsonPath('meta.total', 0);

        // مبلغ زیرِ پولِ رسیده نمی‌رود
        $this->as($this->primary)->putJson("/api/v1/ad-spaces/bookings/{$booking}", ['amount_rial' => 50_000_000] + $this->body(0, 29))->assertStatus(422)->assertJsonValidationErrors('amount_rial');

        $this->as($this->primary)->postJson("/api/v1/ad-spaces/payments/{$first}/void", ['reason' => ''])->assertStatus(422);
        $this->as($this->primary)->postJson("/api/v1/ad-spaces/payments/{$first}/void", ['reason' => 'چک برگشت خورد'])->assertOk();
        $this->as($this->primary)->postJson("/api/v1/ad-spaces/payments/{$first}/void", ['reason' => 'باز'])->assertStatus(409);
        $list()->assertJsonPath('data.0.paidRial', 0)->assertJsonPath('data.0.payments.0.voidReason', 'چک برگشت خورد');
        $pay(90_000_000)->assertCreated();
        $list('?status=owed')->assertJsonPath('meta.total', 0);
    }

    public function test_the_yearly_report_splits_income_by_days_and_measures_use(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-12 09:00', Jalali::zone())); // ۲۱ آذر ۱۴۰۵
        $id = $this->space(['daily_rial' => 1_000_000]);
        $empty = $this->space(['name' => 'راهرو']);
        // ۲۱ آذر تا ۱۰ دی: ۱۰ روز در آذر و ۱۰ روز در دی
        $booking = $this->book($id, 0, 19)->assertCreated()->json('id');
        $this->as($this->primary)->postJson("/api/v1/ad-spaces/bookings/{$booking}/payments", ['amount_rial' => 20_000_000, 'paid_on' => '2026-12-12'])->assertCreated();
        $this->travel(39)->days(); // چهل روز از ثبت؛ ۲۰ روزِ آخر خالی

        $report = $this->as($this->primary)->getJson('/api/v1/ad-spaces/report?year=1405')->assertOk();
        $report->assertJsonPath('totals', ['contractedRial' => 90_000_000, 'receivedRial' => 20_000_000, 'owedRial' => 70_000_000, 'contracts' => 1, 'occupancy' => 25, 'missedRial' => 20_000_000 + 40 * intdiv(50_000_000, 30)]);
        $this->assertSame([45_000_000, 45_000_000], [$report->json('months.8.contractedRial'), $report->json('months.9.contractedRial')]);
        $this->assertSame(20_000_000, $report->json('months.8.receivedRial'));
        $report->assertJsonPath('spaces.0.id', $id)->assertJsonPath('spaces.0.occupancy', 50)->assertJsonPath('spaces.1.id', $empty)->assertJsonPath('spaces.1.occupancy', 0)
            ->assertJsonPath('brands.0', ['brand' => 'کافه نمونه', 'contracts' => 1, 'contractedRial' => 90_000_000]);
        $this->as($this->primary)->getJson('/api/v1/ad-spaces/report?year=1404')->assertOk()->assertJsonPath('totals.contractedRial', 0)->assertJsonPath('totals.occupancy', null);
    }

    public function test_a_cancelled_contract_counts_until_the_day_it_was_cancelled(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-22 09:00', Jalali::zone()));
        $booking = $this->book($this->space(), 0, 9)->assertCreated()->json('id');
        $this->travel(5)->days();
        $this->as($this->primary)->postJson("/api/v1/ad-spaces/bookings/{$booking}/cancel", ['reason' => 'انصراف'])->assertOk();
        $this->as($this->primary)->getJson('/api/v1/ad-spaces/report')->assertOk()
            ->assertJsonPath('totals.contractedRial', 45_000_000)->assertJsonPath('totals.owedRial', 0)->assertJsonPath('spaces.0.soldDays', 5);
    }

    public function test_common_places_are_added_together_with_numbered_names(): void
    {
        $identify = fn (array $items): TestResponse => $this->as($this->primary)->postJson('/api/v1/ad-spaces/identify', ['items' => $items]);
        $identify([['kind' => 'elevator', 'count' => 2], ['kind' => 'facade', 'count' => 1]])->assertCreated();
        $identify([['kind' => 'elevator', 'count' => 1]])->assertCreated();
        $data = $this->as($this->primary)->getJson('/api/v1/ad-spaces')->assertOk();
        $this->assertEqualsCanonicalizing(['آسانسور ۱', 'آسانسور ۲', 'آسانسور ۳', 'نمای بیرونی ۱'], $data->json('data.*.name'));
        $identify([['kind' => 'roof', 'count' => 1]])->assertStatus(422);
        $identify([['kind' => 'stand', 'count' => 31]])->assertStatus(422);
        foreach (['stand', 'screen', 'parking', 'corridor', 'escalator', 'entrance'] as $kind) {
            $identify([['kind' => $kind, 'count' => 30]])->assertCreated();
        }
        $identify([['kind' => 'billboard', 'count' => 17]])->assertStatus(422)->assertJsonPath('code', 'ads.limit');
    }

    /** @param  array<string, mixed>  $extra */
    private function space(array $extra = []): int
    {
        return (int) $this->as($this->primary)->postJson('/api/v1/ad-spaces', [...['name' => 'بیلبورد ورودی', 'location' => 'لابی', 'monthly_rial' => 50_000_000, 'is_active' => true], ...$extra])->assertCreated()->json('id');
    }

    /** @param  array<string, mixed>  $extra */
    private function book(int $space, int $from, int $to, array $extra = []): TestResponse
    {
        return $this->as($this->primary)->postJson("/api/v1/ad-spaces/{$space}/bookings", [...$this->body($from, $to), ...$extra]);
    }

    /** @return array<string, mixed> */
    private function body(int $from, int $to): array
    {
        $today = ServiceSchedule::today();

        return ['brand' => 'کافه نمونه', 'contact_name' => 'سارا رابط', 'contact_phone' => '۰۹۱۲۱۱۱۰۰۰۰', 'amount_rial' => 90_000_000,
            'starts_on' => $today->addDays($from)->toDateString(), 'ends_on' => $today->addDays($to)->toDateString()];
    }

    private function stranger(): User
    {
        $other = Complex::factory()->commercial()->create();
        TestPlans::subscribe($other, PlanTier::Advanced);

        return User::factory()->create(['complex_id' => $other->id, 'role' => UserRole::ComplexAdmin, 'is_active' => true]);
    }
}
