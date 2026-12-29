<?php

namespace Tests\Feature;

use App\Enums\ManagerPermission;
use App\Enums\PlanTier;
use App\Models\Amenity;
use App\Models\AmenityBooking;
use App\Models\User;
use App\Notifications\OperationNotification;
use App\Services\Account\MembershipLedger;
use App\Services\Operations\AmenityDesk;
use App\Services\Operations\ServiceSchedule;
use App\Support\Jalali;
use App\Support\PrivateFiles;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsCommunity;
use Tests\Concerns\TestPlans;
use Tests\TestCase;

/** رزروِ مشاعات (۱۶/۱۰؛ فایلِ اجرایی، بندِ ۲۷): برنامه، نوبت، ظرفیت، سقفِ هر نفر، هم‌زمانی، لغو و حذف. */
class AmenityBookingTest extends TestCase
{
    use BuildsCommunity, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(PrivateFiles::name());
        // ساعتِ ثابتِ مجتمع: نوبتِ «امروز» به ساعتِ اجرای آزمون بند نباشد
        $this->travelTo(CarbonImmutable::parse('2031-01-06 10:30', Jalali::zone()));
        $this->buildCommunity();
    }

    public function test_the_page_shows_every_slot_of_the_week_as_free_mine_or_full(): void
    {
        $id = $this->amenity();
        $this->book($this->owner, $id, 1, '09:00')->assertCreated();

        $mine = $this->as($this->owner)->getJson("/api/v1/amenities/{$id}")->assertOk();
        $this->assertCount(7, $mine->json('days'));
        $this->assertSame(['08:00', '09:00', '10:00', '11:00'], array_column($mine->json('days.1.slots'), 'start'));
        $this->assertSame([1, 0, 1, 1], array_column($mine->json('days.1.slots'), 'left'));
        $this->assertTrue($mine->json('days.1.slots.1.mine'));
        $this->assertSame([true, true, true, false], array_column($mine->json('days.0.slots'), 'past'), 'نوبت گذشته‌ی امروز بسته است');

        $other = $this->as($this->neighbor)->getJson("/api/v1/amenities/{$id}")->assertOk();
        $this->assertFalse($other->json('days.1.slots.1.mine'));
        $this->assertStringNotContainsString('ساکن یک', (string) json_encode($other->json(), JSON_UNESCAPED_UNICODE), 'نام رزروکننده فقط برای مدیر');

        $who = $this->as($this->primary)->getJson("/api/v1/amenities/{$id}/bookings")->assertOk();
        $this->assertSame(['ساکن یک', 'واحد 21', '09120000803'], [$who->json('data.0.person'), $who->json('data.0.unit'), $who->json('data.0.phone')]);
        $this->as($this->neighbor)->getJson("/api/v1/amenities/{$id}/bookings")->assertForbidden();
    }

    /** «رزروِ هم‌زمانِ یک بازه نباید برای چند نفر موفق شود، مگر اینکه ظرفیت اجازه دهد» */
    public function test_a_slot_takes_exactly_its_capacity(): void
    {
        $one = $this->amenity();
        $this->book($this->owner, $one, 1, '09:00')->assertCreated();
        $this->book($this->owner, $one, 1, '09:00')->assertStatus(409)->assertJsonPath('code', 'amenity.already_yours');
        $this->book($this->neighbor, $one, 1, '09:00')->assertStatus(409)->assertJsonPath('code', 'amenity.full');

        $two = $this->amenity(['name' => 'استخر', 'capacity' => 2]);
        [$third] = $this->member('09120000805', 'سوم', '23');
        $this->book($this->owner, $two, 1, '09:00')->assertCreated();
        $this->book($this->neighbor, $two, 1, '09:00')->assertCreated();
        $this->book($third, $two, 1, '09:00')->assertStatus(409);
        $this->assertSame(3, AmenityBooking::count());
    }

    /** سدِ دوم زیرِ قفل: حتی اگر دو درخواست هر دو صندلی را خالی ببینند، پایگاه‌داده دومی را نمی‌پذیرد */
    public function test_the_database_itself_refuses_a_second_row_for_one_seat(): void
    {
        $id = $this->amenity();
        $this->book($this->owner, $id, 1, '09:00')->assertCreated();
        $row = (array) DB::table('amenity_bookings')->first();
        unset($row['id']);

        $this->expectException(UniqueConstraintViolationException::class);
        DB::table('amenity_bookings')->insert([...$row, 'user_id' => $this->neighbor->id]);
    }

    /** پُربودن از تداخلِ زمانی است: عوض‌کردنِ طولِ نوبت رزروِ پیشین را زیرِ نوبتِ تازه پنهان نمی‌کند */
    public function test_changing_the_slot_length_never_double_books_an_existing_reservation(): void
    {
        $id = $this->amenity();
        $this->book($this->owner, $id, 1, '09:00')->assertCreated();
        $this->as($this->primary)->putJson("/api/v1/amenities/{$id}", $this->body(['slot_minutes' => 90]))->assertOk();

        // ۰۸:۰۰–۰۹:۳۰ و ۰۹:۳۰–۱۱:۰۰ هر دو با ۰۹–۱۰ تداخل دارند
        $this->book($this->neighbor, $id, 1, '08:00')->assertStatus(409);
        $this->book($this->neighbor, $id, 1, '09:30')->assertStatus(409);
        $this->book($this->neighbor, $id, 2, '09:30')->assertCreated();
    }

    public function test_only_real_open_future_slots_are_bookable(): void
    {
        $id = $this->amenity(['schedule' => [$this->weekday(0) => ['from' => '08:00', 'to' => '12:00'], $this->weekday(1) => ['from' => '08:00', 'to' => '12:00']], 'advance_days' => 8]);

        $code = fn ($r) => $r->assertStatus(422)->json('code');
        $this->assertSame('amenity.no_such_slot', $code($this->book($this->owner, $id, 1, '09:15')));
        $this->assertSame('amenity.no_such_slot', $code($this->book($this->owner, $id, 1, '12:00')));
        $this->assertSame('amenity.no_such_slot', $code($this->book($this->owner, $id, 2, '09:00')), 'روز بسته');
        $this->assertSame('amenity.past', $code($this->book($this->owner, $id, 0, '10:00')));
        $this->assertSame('amenity.too_early', $code($this->book($this->owner, $id, 14, '09:00')));
        $this->book($this->owner, $id, -3, '09:00')->assertStatus(422);
        $this->book($this->owner, $id, 0, '11:00')->assertCreated();

        $this->as($this->primary)->putJson("/api/v1/amenities/{$id}", $this->body(['is_active' => false]))->assertOk();
        $this->book($this->owner, $id, 1, '09:00')->assertNotFound();
        $this->assertSame([], $this->as($this->owner)->getJson('/api/v1/amenities')->json('data'));
        $this->assertCount(1, $this->as($this->primary)->getJson('/api/v1/amenities')->json('data'));
    }

    /** «هر فرد در هر هفته یا دو هفته چند روز می‌تواند رزرو کند» — پنجره‌ی لغزان، نه هفته‌ی تقویمی */
    public function test_each_person_stays_within_the_days_the_manager_allows(): void
    {
        $id = $this->amenity(['limit_days' => 2, 'limit_period' => 7, 'slots_per_day' => 1]);
        $this->book($this->owner, $id, 5, '08:00')->assertCreated();
        $this->book($this->owner, $id, 5, '09:00')->assertStatus(422)->assertJsonPath('code', 'amenity.day_limit');
        $this->book($this->owner, $id, 8, '08:00')->assertCreated();

        // هر پنجره‌ی هفت‌روزه‌ای که ۵ و ۸ را دارد پر است؛ پیش و پس از آن هم
        foreach ([2, 6, 7, 11] as $day) {
            $this->book($this->owner, $id, $day, '08:00')->assertStatus(422)->assertJsonPath('code', 'amenity.period_limit');
        }
        $this->book($this->owner, $id, 1, '08:00')->assertCreated();
        $this->book($this->owner, $id, 13, '08:00')->assertCreated();
        $this->book($this->neighbor, $id, 6, '08:00')->assertCreated();
    }

    public function test_cancelling_frees_the_seat_and_respects_the_deadline(): void
    {
        $id = $this->amenity(['cancel_hours' => 24]);
        $soon = (int) $this->book($this->owner, $id, 1, '09:00')->json('id');
        $later = (int) $this->book($this->owner, $id, 3, '09:00')->json('id');
        $cancel = fn (User $u, int $booking, array $body = []) => $this->as($u)->postJson("/api/v1/amenities/bookings/{$booking}/cancel", $body);

        $cancel($this->neighbor, $later)->assertNotFound();
        $cancel($this->owner, $soon)->assertStatus(422)->assertJsonPath('code', 'amenity.too_late');
        $cancel($this->owner, $later)->assertOk();
        $cancel($this->owner, $later)->assertStatus(409)->assertJsonPath('code', 'amenity.already_cancelled');
        $this->book($this->neighbor, $id, 3, '09:00')->assertCreated();

        // مدیر بی مهلت لغو می‌کند و رزروکننده دلیل را می‌گیرد
        Notification::fake();
        $cancel($this->primary, $soon, ['reason' => 'تعمیرات'])->assertOk();
        Notification::assertSentTo($this->owner, OperationNotification::class, fn (OperationNotification $n) => str_contains((string) json_encode($n->toArray($this->owner), JSON_UNESCAPED_UNICODE), 'تعمیرات'));
        $this->assertSame(['لغو شد', 'لغو شد'], array_column($this->as($this->owner)->getJson('/api/v1/amenities/bookings')->json('data'), 'statusLabel'));

        $this->travelTo(CarbonImmutable::parse('2031-01-09 09:10', Jalali::zone()));
        $cancel($this->neighbor, (int) AmenityBooking::query()->where('user_id', $this->neighbor->id)->value('id'))->assertStatus(422)->assertJsonPath('code', 'amenity.started');
    }

    public function test_removing_an_amenity_cancels_what_is_ahead_and_keeps_the_past(): void
    {
        $id = $this->amenity();
        $this->book($this->owner, $id, 0, '11:00')->assertCreated();
        $this->book($this->neighbor, $id, 3, '09:00')->assertCreated();
        $this->travelTo(now()->addDay());
        Notification::fake();

        $this->as($this->primary)->deleteJson("/api/v1/amenities/{$id}")->assertOk();
        Notification::assertSentTo($this->neighbor, OperationNotification::class);
        Notification::assertNotSentTo($this->owner, OperationNotification::class);
        $this->assertSame(['booked', 'cancelled'], AmenityBooking::query()->orderBy('id')->pluck('status')->all());
        $this->as($this->primary)->getJson("/api/v1/amenities/{$id}")->assertNotFound();
        $this->assertNotNull(Amenity::sole()->removed_at);
    }

    public function test_someone_who_leaves_the_complex_gives_the_seat_back(): void
    {
        $id = $this->amenity();
        $this->book($this->owner, $id, 1, '09:00')->assertCreated();
        app(MembershipLedger::class)->end($this->owner, 'removed', $this->primary, $this->complex->id);

        $this->book($this->neighbor, $id, 1, '09:00')->assertCreated();
    }

    public function test_only_the_permitted_manager_builds_and_input_is_checked(): void
    {
        $this->as($this->owner)->postJson('/api/v1/amenities', $this->body())->assertForbidden();
        $this->permit($this->neighbor, ManagerPermission::Amenities);
        $id = $this->as($this->neighbor)->postJson('/api/v1/amenities', $this->body(['name' => 'سالن ورزشی']))->assertCreated()->json('id');
        $this->assertSame('gym', Amenity::findOrFail($id)->kind->value, 'نوع از روی نام');

        $bad = fn (array $extra, string $field) => $this->as($this->primary)->postJson('/api/v1/amenities', $this->body($extra))->assertStatus(422)->assertJsonValidationErrors($field);
        $bad(['schedule' => []], 'schedule');
        $bad(['schedule' => [1 => ['from' => '12:00', 'to' => '08:00']]], 'schedule');
        $bad(['slot_minutes' => 600], 'slot_minutes');
        $bad(['limit_days' => 9, 'limit_period' => 7], 'limit_days');
        $bad(['external_url' => 'javascript:alert(1)'], 'external_url');
        $bad(['capacity' => 0], 'capacity');
        $bad(['gap_minutes' => -5], 'gap_minutes');
        $bad(['cancel_hours' => -1], 'cancel_hours');
        $bad(['limit_days' => 2, 'limit_period' => 91], 'limit_period');
        // «تعداد روز انتخابی»: هر طولِ دوره‌ای تا ۹۰ روز
        $this->as($this->primary)->postJson('/api/v1/amenities', $this->body(['limit_days' => 3, 'limit_period' => 45]))->assertCreated();
    }

    public function test_an_amenity_with_its_own_site_is_not_booked_here(): void
    {
        // «با لینک» روز، ساعت و قاعده نمی‌خواهد؛ برگشت به «بدون لینک» دوباره می‌خواهد («جزئیات ۵»، بندِ ۱۱)
        $about = ['name' => 'استخر', 'is_active' => true];
        $id = $this->as($this->primary)->postJson('/api/v1/amenities', [...$about, 'external_url' => 'https://example.com/book'])->assertCreated()->json('id');
        $this->as($this->primary)->putJson("/api/v1/amenities/{$id}", $about)->assertStatus(422)->assertJsonValidationErrors(['schedule', 'slot_minutes']);
        $this->assertSame([], $this->as($this->owner)->getJson("/api/v1/amenities/{$id}")->assertOk()->json('days'));
        $this->book($this->owner, $id, 1, '09:00')->assertStatus(422)->assertJsonPath('code', 'amenity.external');
    }

    public function test_the_first_picture_is_the_cover_and_files_of_a_closed_amenity_are_closed(): void
    {
        $id = $this->amenity();
        $this->as($this->primary)->post("/api/v1/amenities/{$id}/files", ['file' => UploadedFile::fake()->image('c.jpg', 20, 20)], ['Accept' => 'application/json'])->assertCreated();
        $cover = $this->as($this->owner)->getJson('/api/v1/amenities')->json('data.0.cover');
        $this->as($this->owner)->get($cover)->assertOk();

        $this->as($this->primary)->putJson("/api/v1/amenities/{$id}", $this->body(['is_active' => false]))->assertOk();
        $this->as($this->owner)->get($cover)->assertNotFound();
        $this->as($this->primary)->get($cover)->assertOk();
    }

    public function test_it_belongs_to_the_advanced_plan(): void
    {
        $id = $this->amenity();
        DB::table('subscriptions')->where('complex_id', $this->complex->id)->update(['plan_id' => TestPlans::plan(PlanTier::Professional)->id]);
        $this->as($this->primary)->getJson('/api/v1/amenities')->assertStatus(402);
        $this->book($this->owner, $id, 1, '09:00')->assertStatus(402);
        $this->assertSame(0, AmenityBooking::count());
    }

    /** بازه‌ی «تا آخرِ شب» نوبتِ آخر را نمی‌اندازد و فاصله‌ی نظافت بینِ نوبت‌ها می‌ماند */
    public function test_slots_follow_the_gap_and_reach_midnight(): void
    {
        $day = ServiceSchedule::today();
        $amenity = new Amenity(['schedule' => [$day->dayOfWeek => ['from' => '20:00', 'to' => '23:59']], 'slot_minutes' => 60, 'gap_minutes' => 30]);
        $starts = array_map(fn (array $s) => $s['start']->format('H:i').'-'.$s['end']->format('H:i'), app(AmenityDesk::class)->slotsOn($amenity, $day));
        $this->assertSame(['20:00-21:00', '21:30-22:30', '23:00-00:00'], $starts);
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function body(array $extra = []): array
    {
        return ['name' => 'اتاق جلسات', 'schedule' => array_fill_keys(range(0, 6), ['from' => '08:00', 'to' => '12:00']), 'slot_minutes' => 60, 'capacity' => 1, 'slots_per_day' => 2, 'advance_days' => 14, 'is_active' => true, ...$extra];
    }

    /** @param  array<string, mixed>  $extra */
    private function amenity(array $extra = []): int
    {
        return (int) $this->as($this->primary)->postJson('/api/v1/amenities', $this->body($extra))->assertCreated()->json('id');
    }

    private function weekday(int $ahead): int
    {
        return ServiceSchedule::today()->addDays($ahead)->dayOfWeek;
    }

    private function book(User $user, int $amenity, int $ahead, string $time)
    {
        return $this->as($user)->postJson("/api/v1/amenities/{$amenity}/bookings", ['date' => ServiceSchedule::today()->addDays($ahead)->toDateString(), 'time' => $time]);
    }
}
