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
use App\Support\PrivateFiles;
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
        $this->assertSame(['ایجادِ فضا', 'رزرو برای «کافه نمونه»'], array_column($detail->json('history'), 'summary'));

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
        $this->as($this->primary)->deleteJson("/api/v1/ad-spaces/{$id}")->assertOk()->assertJsonPath('message', 'فضا حذف شد و ۱ رزروش لغو شد.');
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

    private function space(): int
    {
        return (int) $this->as($this->primary)->postJson('/api/v1/ad-spaces', ['name' => 'بیلبورد ورودی', 'location' => 'لابی', 'monthly_rial' => 50_000_000, 'is_active' => true])->assertCreated()->json('id');
    }

    private function book(int $space, int $from, int $to): TestResponse
    {
        return $this->as($this->primary)->postJson("/api/v1/ad-spaces/{$space}/bookings", $this->body($from, $to));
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
