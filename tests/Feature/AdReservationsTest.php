<?php

namespace Tests\Feature;

use App\Enums\PlanTier;
use App\Enums\ResidentRelation;
use App\Enums\UserRole;
use App\Models\AdBooking;
use App\Models\AdOrder;
use App\Models\AdReservation;
use App\Models\Complex;
use App\Models\ComplexFile;
use App\Models\Unit;
use App\Models\User;
use App\Notifications\OperationNotification;
use App\Services\Operations\AdReservations;
use App\Services\Operations\ServiceSchedule;
use App\Services\Units\TenureService;
use App\Support\PrivateFiles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\BuildsCommunity;
use Tests\Concerns\TestPlans;
use Tests\TestCase;

/** رزرو و خریدِ جای تبلیغ توسطِ واحدها («جزئیات ۴»، بندِ ۱۰): نگه‌داشتنِ جا، مهلت، درگاه، رسید، سقفِ واحد و پولی که گم نمی‌شود. */
class AdReservationsTest extends TestCase
{
    use BuildsCommunity, RefreshDatabase;

    private const PRICE = 12_000_000;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(PrivateFiles::name());
        $this->buildCommunity(PlanTier::Advanced, 'commercial');
        $this->complex->forceFill(['payment_gateway' => 'fake', 'settings' => ['card_number' => '6037991111111111', 'card_holder' => 'مدیر اصلی', 'card_bank' => 'ملی']])->save();
    }

    public function test_a_space_reaches_the_units_only_when_a_place_is_theirs(): void
    {
        Notification::fake();
        $id = $this->space(['unit_places' => 0]);
        $this->as($this->owner)->getJson('/api/v1/my-ad-spaces')->assertOk()->assertJsonCount(0, 'data');
        $this->as($this->owner)->getJson("/api/v1/my-ad-spaces/{$id}")->assertNotFound();
        Notification::assertNothingSent();

        // حتی یک جا برای واحدها: کارت برای همه می‌رود و خبرش می‌رسد
        $this->edit($id, ['unit_places' => 1])->assertOk();
        $card = $this->as($this->owner)->getJson('/api/v1/my-ad-spaces')->assertOk()->assertJsonCount(1, 'data')->json('data.0');
        $this->assertSame([self::PRICE, 30, 1, 1], [$card['priceRial'], $card['periodDays'], $card['freePlaces'], count($card['places'])]);
        Notification::assertSentTo([$this->owner, $this->neighbor], OperationNotification::class);
        Notification::assertNotSentTo($this->primary, OperationNotification::class);
        // تعرفه و قراردادهای بیرونی به واحد نشان داده نمی‌شود
        $this->assertArrayNotHasKey('monthlyRial', $card);
        $this->assertArrayNotHasKey('capacity', $card);
    }

    public function test_places_price_and_days_must_fit_together(): void
    {
        $post = fn (array $extra): TestResponse => $this->as($this->primary)->postJson('/api/v1/ad-spaces', [...$this->body(), ...$extra]);
        $post(['unit_places' => 5])->assertStatus(422)->assertJsonValidationErrors('unit_places');
        $post(['price_rial' => null])->assertStatus(422)->assertJsonValidationErrors('price_rial');
        $post(['period_days' => null])->assertStatus(422)->assertJsonValidationErrors('period_days');
    }

    public function test_the_first_unit_holds_the_place_and_others_see_it_as_busy(): void
    {
        $id = $this->space();
        $held = $this->hold($this->owner, $id, 1)->assertCreated()->json('id');
        $mine = $this->as($this->owner)->getJson("/api/v1/my-ad-spaces/{$id}")->assertOk();
        $this->assertSame($held, $mine->json('held.id'));
        $this->assertEqualsWithDelta(AdReservations::HOLD_MINUTES * 60, $mine->json('held.secondsLeft'), 5);
        $this->assertSame('6037991111111111', $mine->json('card.number'));

        $this->assertSame(['busy', 'free'], $this->states($this->neighbor, $id));
        $this->hold($this->neighbor, $id, 1)->assertStatus(409)->assertJsonPath('code', 'ads.taken');
        // به همسایه نه رزرو نشان داده می‌شود نه نامِ گیرنده
        $this->assertStringNotContainsString('ساکن یک', (string) $this->as($this->neighbor)->getJson("/api/v1/my-ad-spaces/{$id}")->content());

        // برگشت از صفحه: همان لحظه آزاد
        $this->as($this->neighbor)->deleteJson("/api/v1/my-ad-spaces/reservations/{$held}")->assertNotFound();
        $this->as($this->owner)->deleteJson("/api/v1/my-ad-spaces/reservations/{$held}")->assertOk()->assertJsonPath('released', true);
        $this->hold($this->neighbor, $id, 1)->assertCreated();
    }

    public function test_an_expired_hold_is_free_without_any_scheduler(): void
    {
        $id = $this->space();
        $held = $this->hold($this->owner, $id, 1)->json('id');
        // دوباره انتخاب‌کردنِ همان جا مهلت را از نو شروع نمی‌کند
        $this->travel(6)->minutes();
        $this->hold($this->owner, $id, 1)->assertCreated()->assertJsonPath('id', $held);
        $this->assertLessThan(245, $this->as($this->owner)->getJson("/api/v1/my-ad-spaces/{$id}")->json('held.secondsLeft'));

        $this->travel(5)->minutes();
        $this->assertSame(['free', 'free'], $this->states($this->neighbor, $id));
        $this->receipt($this->owner, $held)->assertStatus(409)->assertJsonPath('code', 'ads.not_payable');
        $this->assertDatabaseMissing('complex_files', ['owner_type' => ComplexFile::AD_RECEIPT]);
        $this->hold($this->neighbor, $id, 1)->assertCreated();
        $this->assertSame(AdReservation::RELEASED, $this->row($held)->status);
    }

    public function test_the_unit_limit_is_shared_by_owner_and_tenant(): void
    {
        $id = $this->space();
        $tenant = $this->tenantOf($this->ownerUnit);
        $this->hold($this->owner, $id, 1)->assertCreated();
        $this->hold($tenant, $id, 2)->assertStatus(409)->assertJsonPath('code', 'ads.unit_limit');
        $this->assertSame(0, $this->as($tenant)->getJson("/api/v1/my-ad-spaces/{$id}")->json('units.0.left'));
        $this->hold($this->neighbor, $id, 2)->assertCreated();

        $this->edit($id, ['unit_places' => 3, 'unit_limit' => 2])->assertOk();
        $this->hold($tenant, $id, 3)->assertCreated();
    }

    public function test_changing_the_place_moves_the_same_hold(): void
    {
        $id = $this->space(['unit_limit' => 1]);
        $held = $this->hold($this->owner, $id, 1)->json('id');
        $this->hold($this->owner, $id, 2)->assertCreated()->assertJsonPath('id', $held);
        $this->assertSame(['free', 'busy'], $this->states($this->neighbor, $id));

        // انتخاب در فضای دیگر، انتخابِ نیمه‌تمامِ این‌جا را رها می‌کند
        $other = $this->space(['name' => 'تابلو آسانسور']);
        $this->hold($this->owner, $other, 1)->assertCreated();
        $this->assertSame(['free', 'free'], $this->states($this->neighbor, $id));
    }

    public function test_an_online_purchase_settles_and_becomes_a_contract(): void
    {
        Notification::fake();
        $id = $this->space();
        $held = $this->hold($this->owner, $id, 1, ['title' => 'حراج پاییز'])->json('id');
        $callback = $this->pay($this->owner, $held);
        $this->as($this->owner)->get($callback)->assertRedirectContains('payment=success');
        // بازگشتِ دوباره‌ی بانک چیزی را دو بار ثبت نمی‌کند
        $this->as($this->owner)->get($callback)->assertRedirectContains('payment=success');

        $row = $this->row($held);
        $today = ServiceSchedule::today();
        $this->assertSame([AdReservation::CONFIRMED, $today->toDateString(), $today->addDays(29)->toDateString()], [$row->status, $row->starts_on->toDateString(), $row->ends_on->toDateString()]);
        $booking = AdBooking::query()->with('payments')->sole();
        $this->assertSame(['حراج پاییز', self::PRICE, 1, self::PRICE], [$booking->brand, $booking->amount_rial, $booking->payments->count(), $booking->payments->first()->amount_rial]);
        Notification::assertSentTo($this->primary, OperationNotification::class, fn (OperationNotification $n) => $n->toArray($this->primary)['type'] === 'operations.ad_paid');

        $detail = $this->as($this->primary)->getJson("/api/v1/ad-spaces/{$id}/reservations")->assertOk();
        $detail->assertJsonPath('data.0.unitLabel', 'واحد ۲۱')->assertJsonPath('data.0.person', 'ساکن یک')->assertJsonPath('data.0.orders.0.method', 'online');
        $this->assertNotNull($detail->json('data.0.orders.0.trackingCode'));
        // خریدِ واحد در کارت‌های «بیرون از مجتمع» نیست
        $this->as($this->primary)->getJson("/api/v1/ad-spaces/{$id}/contracts")->assertOk()->assertJsonCount(0, 'data');
        $this->as($this->primary)->getJson("/api/v1/ad-spaces/{$id}")->assertOk()->assertJsonPath('units.bought', 1)->assertJsonPath('units.paidRial', self::PRICE)
            ->assertJsonPath('space.unitFree', 1)->assertJsonPath('space.outsideFree', 0)->assertJsonPath('outside.total', 0);

        // قراردادِ ساخته‌شده از رزرو از راهِ قراردادها دستکاری نمی‌شود
        $this->as($this->primary)->postJson("/api/v1/ad-spaces/bookings/{$booking->id}/cancel", ['reason' => 'x'])->assertStatus(409)->assertJsonPath('code', 'ads.unit_booking');
        $this->as($this->primary)->postJson("/api/v1/ad-spaces/payments/{$booking->payments->first()->id}/void", ['reason' => 'اشتباه'])->assertStatus(409);

        // پس از پایانِ مدت، جا خودش آزاد است و تاریخچه می‌ماند
        $this->travel(31)->days();
        $this->assertSame(['free', 'free'], $this->states($this->neighbor, $id));
        $this->hold($this->neighbor, $id, 1)->assertCreated();
        $this->as($this->owner)->getJson('/api/v1/my-ad-spaces/history')->assertOk()->assertJsonPath('data.0.statusLabel', 'پایان‌یافته');
    }

    public function test_a_failed_payment_leaves_time_to_retry(): void
    {
        $id = $this->space();
        $held = $this->hold($this->owner, $id, 1)->json('id');
        $callback = $this->pay($this->owner, $held);
        $this->as($this->owner)->get(strtok($callback, '?').'?ref=WRONG')->assertNotFound();
        app(AdReservations::class)->failOnline(AdOrder::query()->sole());
        $this->assertSame(AdReservation::HELD, $this->row($held)->status);
        $this->assertSame(['busy', 'free'], $this->states($this->neighbor, $id));
        $this->get($this->pay($this->owner, $held))->assertRedirectContains('payment=success');
        $this->assertSame([AdOrder::SUCCESS, AdOrder::FAILED], AdOrder::query()->orderByDesc('id')->pluck('status')->all());
    }

    public function test_money_that_arrives_late_takes_the_place_back_or_is_owed(): void
    {
        $id = $this->space(['unit_places' => 1]);
        $held = $this->hold($this->owner, $id, 1)->json('id');
        $callback = $this->pay($this->owner, $held);
        $this->travel(AdReservations::BANK_MINUTES + 1)->minutes();
        $taken = $this->hold($this->neighbor, $id, 1)->assertCreated()->json('id');

        $this->as($this->owner)->get($callback)->assertRedirectContains('payment=late');
        $order = AdOrder::query()->sole();
        $this->assertSame([AdOrder::SUCCESS, AdOrder::REFUND_DUE], [$order->status, $order->refund_state]);
        $this->assertSame(0, AdBooking::query()->count());
        $this->assertSame(AdReservation::HELD, $this->row($taken)->status);
        $this->as($this->primary)->getJson("/api/v1/ad-spaces/{$id}/reservations")->assertOk()->assertJsonPath('data.1.orders.0.refund', 'due')->assertJsonPath('data.1.canRemove', false);
        $this->as($this->primary)->getJson("/api/v1/ad-spaces/{$id}")->assertJsonPath('units.refundRial', self::PRICE);

        // برگرداندن یک بار ثبت می‌شود
        $url = "/api/v1/ad-spaces/orders/{$order->public_id}/refund";
        $this->as($this->primary)->postJson($url, ['reason' => 'کارت به کارت'])->assertOk();
        $this->as($this->primary)->postJson($url)->assertStatus(409);
        $this->as($this->primary)->getJson('/api/v1/ad-spaces/history')->assertJsonPath('summary.paidRial', 0)->assertJsonPath('summary.refundDueRial', 0);
    }

    public function test_late_money_gets_the_same_place_when_it_is_still_free(): void
    {
        $id = $this->space();
        $held = $this->hold($this->owner, $id, 2)->json('id');
        $callback = $this->pay($this->owner, $held);
        $this->travel(AdReservations::BANK_MINUTES + 1)->minutes();
        $this->hold($this->neighbor, $id, 1)->assertCreated();
        $this->as($this->owner)->get($callback)->assertRedirectContains('payment=success');
        $this->assertSame([AdReservation::CONFIRMED, 2], [$this->row($held)->status, $this->row($held)->place_no]);
    }

    public function test_a_receipt_waits_for_the_manager_and_approval_reserves_the_place(): void
    {
        Notification::fake();
        $id = $this->space();
        $held = $this->hold($this->owner, $id, 1)->json('id');
        $this->as($this->owner)->postJson("/api/v1/my-ad-spaces/reservations/{$held}/receipt", [])->assertStatus(422)->assertJsonValidationErrors('receipts');
        $this->receipt($this->owner, $held)->assertCreated();
        $this->receipt($this->owner, $held)->assertStatus(409);

        // رسید مهلت ندارد؛ جا تا تصمیمِ مدیر می‌ماند و با «برگشت» آزاد نمی‌شود
        $this->travel(3)->days();
        $this->as($this->owner)->deleteJson("/api/v1/my-ad-spaces/reservations/{$held}")->assertJsonPath('released', false);
        $this->assertSame(['taken', 'free'], $this->states($this->neighbor, $id));

        $list = $this->as($this->primary)->getJson('/api/v1/ad-spaces')->assertOk()->assertJsonPath('data.0.waiting', 1);
        $file = $this->as($this->primary)->getJson("/api/v1/ad-spaces/{$id}/reservations")->json('data.0.orders.0.files.0');
        // جای منتظرِ تایید خالی شمرده نمی‌شود، با این که هنوز قرارداد ندارد
        $this->assertSame([1, 1], [$list->json('data.0.unitFree'), $list->json('data.0.usedToday')]);
        $this->get($file['url'])->assertOk();
        // رسید سندِ واحد است: مدیر می‌بیند و حذف نمی‌کند؛ همسایه اصلاً نمی‌بیند
        $this->as($this->primary)->deleteJson("/api/v1/ad-spaces/files/{$file['id']}")->assertNotFound();
        $this->as($this->neighbor)->get("/api/v1/my-ad-spaces/files/{$file['id']}")->assertNotFound();
        $this->as($this->owner)->get("/api/v1/my-ad-spaces/files/{$file['id']}")->assertOk();

        $this->as($this->owner)->postJson("/api/v1/ad-spaces/reservations/{$held}/approve")->assertForbidden();
        $this->as($this->primary)->postJson("/api/v1/ad-spaces/reservations/{$held}/approve")->assertOk();
        $this->as($this->primary)->postJson("/api/v1/ad-spaces/reservations/{$held}/approve")->assertStatus(409);
        // مدت از روزِ تأیید شروع می‌شود، نه از روزِ فرستادنِ رسید
        $this->assertSame(ServiceSchedule::today()->toDateString(), $this->row($held)->starts_on->toDateString());
        Notification::assertSentTo($this->owner, OperationNotification::class, fn (OperationNotification $n) => $n->toArray($this->primary)['type'] === 'operations.ad_approved');
        $this->assertNotNull($list);
    }

    public function test_a_rejected_receipt_frees_the_place_and_keeps_the_reason(): void
    {
        $id = $this->space();
        $held = $this->hold($this->owner, $id, 1)->json('id');
        $this->receipt($this->owner, $held);
        $this->as($this->primary)->postJson("/api/v1/ad-spaces/reservations/{$held}/reject")->assertStatus(422)->assertJsonValidationErrors('reason');
        $this->as($this->primary)->postJson("/api/v1/ad-spaces/reservations/{$held}/reject", ['reason' => 'مبلغ نرسیده'])->assertOk();
        $this->assertSame(['free', 'free'], $this->states($this->neighbor, $id));
        $this->as($this->owner)->getJson('/api/v1/my-ad-spaces/history')->assertJsonPath('data.0.closeReason', 'مبلغ نرسیده')->assertJsonPath('data.0.orders.0.statusLabel', 'رد شد');
    }

    public function test_cancelling_and_removing_a_space_leave_the_money_owed(): void
    {
        $id = $this->space();
        $first = $this->hold($this->owner, $id, 1)->json('id');
        $this->get($this->pay($this->owner, $first));
        $this->as($this->primary)->postJson("/api/v1/ad-spaces/reservations/{$first}/cancel", ['reason' => 'تعمیر دیوار'])->assertOk();
        $this->assertSame(['free', 'free'], $this->states($this->neighbor, $id));
        $this->assertNotNull(AdBooking::query()->sole()->cancelled_at);

        $second = $this->hold($this->neighbor, $id, 1)->json('id');
        $this->get($this->pay($this->neighbor, $second));
        $this->as($this->primary)->deleteJson("/api/v1/ad-spaces/{$id}")->assertOk();
        $this->assertSame(AdReservation::CANCELLED, $this->row($second)->status);
        $this->as($this->primary)->getJson('/api/v1/ad-spaces/history?status=refund')->assertJsonCount(2, 'data')->assertJsonPath('summary.refundDueRial', 2 * self::PRICE)
            ->assertJsonPath('data.0.spaceRemoved', true);
    }

    public function test_the_history_filters_and_stays_private_to_each_account(): void
    {
        $id = $this->space();
        $this->get($this->pay($this->owner, $this->hold($this->owner, $id, 1)->json('id')));
        $this->receipt($this->neighbor, $this->hold($this->neighbor, $id, 2)->json('id'));

        $get = fn (string $query) => array_column($this->as($this->primary)->getJson('/api/v1/ad-spaces/history?'.$query)->assertOk()->json('data'), 'unitLabel');
        $this->assertSame(['واحد ۲۲', 'واحد ۲۱'], $get(''));
        $this->assertSame(['واحد ۲۱'], $get('method=online'));
        $this->assertSame(['واحد ۲۲'], $get('status=waiting'));
        $this->assertSame(['واحد ۲۱'], $get('q='.urlencode('واحد ۲۱')));
        $this->assertSame(['واحد ۲۲'], $get('q='.urlencode('همسایه')));
        $this->assertSame([], $get('period=1399'));
        $this->assertCount(1, $this->as($this->owner)->getJson('/api/v1/my-ad-spaces/history')->json('data'));
        $this->as($this->owner)->getJson('/api/v1/ad-spaces/history')->assertForbidden();
    }

    public function test_places_in_use_survive_edits_and_outside_contracts_have_their_own_places(): void
    {
        $id = $this->space(['capacity' => 3]);
        $this->hold($this->owner, $id, 2)->assertCreated();
        $this->edit($id, ['capacity' => 3, 'unit_places' => 1])->assertStatus(422)->assertJsonValidationErrors('unit_places');

        $contract = fn (): TestResponse => $this->as($this->primary)->postJson("/api/v1/ad-spaces/{$id}/bookings", ['brand' => 'کافه', 'contact_phone' => '09121110000',
            'starts_on' => ServiceSchedule::today()->toDateString(), 'ends_on' => ServiceSchedule::today()->addDays(9)->toDateString()]);
        $contract()->assertCreated();
        // فقط یک جا از سه جا مالِ بیرون است
        $contract()->assertStatus(422);
        $this->edit($id, ['capacity' => 3, 'unit_places' => 3])->assertStatus(422)->assertJsonValidationErrors('capacity');
    }

    /** «جزئیات ۶»، بندِ ۱: پس از پایان جا خودش برمی‌گردد و کارت برداشتنی است، ولی تاریخچه نه */
    public function test_a_finished_purchase_frees_the_place_and_its_card_can_go(): void
    {
        $id = $this->space(['unit_places' => 1]);
        $held = $this->hold($this->owner, $id, 1)->json('id');
        $this->receipt($this->owner, $held)->assertCreated();
        $this->as($this->primary)->postJson("/api/v1/ad-spaces/reservations/{$held}/approve")->assertOk();
        $remove = fn (): TestResponse => $this->as($this->primary)->deleteJson("/api/v1/ad-spaces/reservations/{$held}/card");
        $remove()->assertStatus(409)->assertJsonPath('code', 'ads.running');
        $this->as($this->owner)->deleteJson("/api/v1/ad-spaces/reservations/{$held}/card")->assertForbidden();
        $this->hold($this->neighbor, $id, 1)->assertStatus(409);

        $this->travel(30)->days();
        $this->as($this->primary)->getJson("/api/v1/ad-spaces/{$id}")->assertOk()->assertJsonPath('space.unitFree', 1)->assertJsonPath('units.bought', 0)->assertJsonPath('units.total', 1);
        $remove()->assertOk();
        $this->as($this->primary)->getJson("/api/v1/ad-spaces/{$id}/reservations")->assertOk()->assertJsonCount(0, 'data')->assertJsonPath('places.0.state', 'free');
        $this->as($this->primary)->getJson("/api/v1/ad-spaces/history?space={$id}")->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.cardRemoved', true)->assertJsonPath('summary.paidRial', self::PRICE);
        $this->hold($this->neighbor, $id, 1)->assertCreated();
    }

    public function test_a_cancelled_purchase_is_not_income_and_waits_for_its_refund(): void
    {
        $id = $this->space(['unit_places' => 1]);
        $held = $this->hold($this->owner, $id, 1)->json('id');
        $this->receipt($this->owner, $held)->assertCreated();
        $this->as($this->primary)->postJson("/api/v1/ad-spaces/reservations/{$held}/approve")->assertOk();
        $this->travel(5)->days();
        $this->as($this->primary)->postJson("/api/v1/ad-spaces/reservations/{$held}/cancel", ['reason' => 'تعمیرات'])->assertOk();
        $this->as($this->primary)->deleteJson("/api/v1/ad-spaces/reservations/{$held}/card")->assertStatus(409)->assertJsonPath('code', 'ads.refund_due');
        $this->assertSame([0, 0], array_values(array_intersect_key($this->as($this->primary)->getJson('/api/v1/ad-spaces/report')->assertOk()->json('totals'), ['contractedRial' => 1, 'receivedRial' => 1])));
        $this->as($this->primary)->postJson('/api/v1/ad-spaces/orders/'.AdOrder::query()->sole()->public_id.'/refund')->assertOk();
        $this->as($this->primary)->deleteJson("/api/v1/ad-spaces/reservations/{$held}/card")->assertOk();
    }

    public function test_other_plans_and_other_complexes_are_shut_out(): void
    {
        $id = $this->space();
        $held = $this->hold($this->owner, $id, 1)->json('id');
        [$complex, $user] = [$this->complex, $this->owner];
        $this->buildOther();
        $this->as($this->primary)->postJson("/api/v1/ad-spaces/reservations/{$held}/cancel", ['reason' => 'x'])->assertNotFound();
        $this->as($this->owner)->getJson("/api/v1/my-ad-spaces/{$id}")->assertNotFound();
        $this->as($this->owner)->post("/ad-reservations/{$held}/online")->assertNotFound();
        $this->assertNotSame($complex->id, $this->complex->id);
        $this->as($user)->getJson("/api/v1/my-ad-spaces/{$id}")->assertOk();
    }

    /* ── کمک‌ها ── */

    private function buildOther(): void
    {
        $this->complex = Complex::factory()->create(['type' => 'commercial']);
        TestPlans::subscribe($this->complex, PlanTier::Advanced);
        $this->primary = User::factory()->create(['complex_id' => $this->complex->id, 'role' => UserRole::ComplexAdmin, 'is_active' => true, 'phone' => '09120000901']);
        [$this->owner] = $this->member('09120000902', 'غریبه', '1');
    }

    /** @return array<string, mixed> */
    private function body(): array
    {
        return ['name' => 'بیلبورد ورودی', 'location' => 'لابی', 'capacity' => 2, 'unit_places' => 2, 'price_rial' => self::PRICE, 'period_days' => 30, 'unit_limit' => 1, 'is_active' => true];
    }

    /** @param  array<string, mixed>  $extra */
    private function space(array $extra = []): int
    {
        return (int) $this->as($this->primary)->postJson('/api/v1/ad-spaces', [...$this->body(), ...$extra])->assertCreated()->json('id');
    }

    /** @param  array<string, mixed>  $extra */
    private function edit(int $id, array $extra): TestResponse
    {
        $places = $extra['unit_places'] ?? 2;

        return $this->as($this->primary)->putJson("/api/v1/ad-spaces/{$id}", [...$this->body(), 'capacity' => max(2, $places), ...$extra]);
    }

    /** @param  array<string, mixed>  $extra */
    private function hold(User $user, int $space, int $place, array $extra = []): TestResponse
    {
        return $this->as($user)->postJson("/api/v1/my-ad-spaces/{$space}/hold", ['place' => $place, ...$extra]);
    }

    /** @return list<string> */
    private function states(User $viewer, int $space): array
    {
        return array_column($this->as($viewer)->getJson("/api/v1/my-ad-spaces/{$space}")->assertOk()->json('space.places'), 'state');
    }

    /** رفتن به بانک؛ نشانیِ بازگشتِ سندباکس */
    private function pay(User $user, int $reservation): string
    {
        return (string) $this->as($user)->post("/ad-reservations/{$reservation}/online")->assertRedirect()->headers->get('Location');
    }

    private function receipt(User $user, int $reservation): TestResponse
    {
        return $this->as($user)->post("/api/v1/my-ad-spaces/reservations/{$reservation}/receipt", ['receipts' => [UploadedFile::fake()->image('resid.jpg', 40, 40)]], ['Accept' => 'application/json']);
    }

    private function row(int $id): AdReservation
    {
        return AdReservation::withoutGlobalScopes()->findOrFail($id);
    }

    private function tenantOf(Unit $unit): User
    {
        $tenant = User::factory()->create(['complex_id' => $this->complex->id, 'role' => UserRole::Tenant, 'is_active' => true, 'phone' => '09120000810', 'name' => 'مستاجر']);
        app(TenureService::class)->open($unit, $tenant, ResidentRelation::Tenant, 100, now()->subMonth());

        return $tenant;
    }
}
