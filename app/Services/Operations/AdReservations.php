<?php

namespace App\Services\Operations;

use App\Enums\UserRole;
use App\Exceptions\DomainException;
use App\Models\AdBooking;
use App\Models\AdOrder;
use App\Models\AdPayment;
use App\Models\AdReservation;
use App\Models\AdSpace;
use App\Models\Complex;
use App\Models\ComplexFile;
use App\Models\Unit;
use App\Models\User;
use App\Notifications\OperationNotification;
use App\Services\Account\ComplexMembers;
use App\Services\Messenger\AttachmentPolicy;
use App\Services\Payment\GatewayManager;
use App\Services\Payment\TrackingCodes;
use App\Support\Jalali;
use App\Support\Uploads;
use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * رزروِ جای تبلیغ توسطِ واحدها («جزئیات ۴»، بندِ ۱۰).
 *
 * اولین واحدی که جایی را انتخاب می‌کند، پیش از پرداخت، آن را برای چند دقیقه می‌گیرد؛ یا می‌پردازد (درگاه یا رسید) یا جا برای همه
 * آزاد می‌شود. هر تغییری زیرِ قفلِ ردیفِ همان فضاست، پس درخواست‌های هم‌زمانِ یک فضا پشتِ هم می‌ایستند؛ ستونِ یکتای `slot` هم
 * نگهبانِ دوم است. مهلت‌ها نه با زمان‌بند، که با خودِ ساعت سنجیده می‌شوند: جای مهلت‌گذشته همان لحظه برای همه خالی است.
 *
 * پول گم نمی‌شود: پرداختی که پس از مهلت برسد اول همان جا، بعد هر جای خالیِ دیگرِ همان فضا را می‌گیرد؛ اگر هیچ جا نبود «باید
 * برگردد» علامت می‌خورد و مدیر و واحد هر دو خبردار می‌شوند.
 */
final class AdReservations
{
    /** مهلتِ پرداخت پس از انتخاب */
    public const HOLD_MINUTES = 10;

    /** مهلتِ کسی که به صفحه‌ی بانک رفته است */
    public const BANK_MINUTES = 20;

    /** پس از پرداختِ ناموفق، برای تلاشِ دوباره */
    public const RETRY_MINUTES = 5;

    /** با هیچ تلاشی یک انتخاب بیشتر از این جا را نگه نمی‌دارد */
    public const MAX_MINUTES = 60;

    public function __construct(private readonly OperationsDesk $desk, private readonly GatewayManager $gateways) {}

    /* ── واحد ───────────────────────────────────────────────────────────── */

    /** @param  array{place: int, unit_id?: int|null, title?: string|null, note?: string|null}  $data */
    public function hold(Complex $complex, AdSpace $space, User $user, array $data): AdReservation
    {
        $unit = $this->unitOf($user, $complex, $data['unit_id'] ?? null);

        // انتخابِ تازه یعنی کنار گذاشتنِ انتخابِ نیمه‌تمامِ قبلی در فضای دیگر؛ یک نفر با چند تب همه‌ی جاها را نگه نمی‌دارد
        AdReservation::query()->where('complex_id', $complex->id)->where('user_id', $user->id)->where('status', AdReservation::HELD)->where('ad_space_id', '!=', $space->id)
            // کسی که همین حالا در صفحه‌ی بانک است جایش را از دست نمی‌دهد
            ->whereDoesntHave('orders', fn ($q) => $q->where('method', AdOrder::ONLINE)->where('status', AdOrder::PENDING))
            ->update(['status' => AdReservation::RELEASED, 'slot' => null, 'close_reason' => 'انتخاب جای دیگر', 'updated_at' => now()]);

        return $this->onSpace($space->id, function (AdSpace $row) use ($user, $unit, $data): AdReservation {
            if ($row->removed_at !== null || ! $row->is_active || $row->unit_places < 1 || $row->price_rial === null || $row->period_days === null) {
                throw DomainException::conflict('این فضا دیگر برای واحدها باز نیست.', 'ads.closed');
            }
            if ($data['place'] > $row->unit_places) {
                throw DomainException::conflict('این جا دیگر وجود ندارد؛ جای دیگری انتخاب کنید.', 'ads.no_place');
            }
            $taken = AdReservation::query()->where('ad_space_id', $row->id)->occupying()->get();
            $own = $taken->first(fn (AdReservation $r) => $r->user_id === $user->id && $r->status === AdReservation::HELD);
            $taken = $own === null ? $taken : $taken->except([$own->id]);
            if ($taken->contains('place_no', $data['place'])) {
                throw DomainException::conflict('همین حالا واحد دیگری این جا را انتخاب کرد؛ جای دیگری را انتخاب کنید.', 'ads.taken');
            }
            if ($taken->where('unit_id', $unit->id)->count() >= $row->unit_limit) {
                throw DomainException::conflict('هر واحد حداکثر '.Jalali::digits((string) $row->unit_limit).' جا از این فضا می‌گیرد و '.self::unitLabel($unit).' سهمش را گرفته است.', 'ads.unit_limit');
            }
            if ($own !== null) {
                // جابه‌جایی همان رزرو است، نه رزروِ تازه: مهلت از نو شروع نمی‌شود و پولی که از قبل در راهِ بانک است هم گم نمی‌شود
                $own->forceFill([
                    'place_no' => $data['place'], 'slot' => self::slot($row->id, $data['place']), 'unit_id' => $unit->id, 'title' => $data['title'] ?? $own->title, 'note' => $data['note'] ?? $own->note,
                ])->save();

                return $own;
            }

            $reservation = new AdReservation;
            $reservation->forceFill([
                'complex_id' => $row->complex_id, 'ad_space_id' => $row->id, 'unit_id' => $unit->id, 'user_id' => $user->id, 'place_no' => $data['place'],
                'status' => AdReservation::HELD, 'slot' => self::slot($row->id, $data['place']), 'amount_rial' => $row->price_rial, 'days' => $row->period_days,
                'title' => $data['title'] ?? null, 'note' => $data['note'] ?? null, 'held_until' => now()->addMinutes(self::HOLD_MINUTES),
            ])->save();

            return $reservation;
        });
    }

    /** «انصراف» یا برگشت از صفحه: جا همان لحظه برای همه خالی می‌شود. رزروی که رسید یا پولش رسیده با این رها نمی‌شود. */
    public function release(AdReservation $reservation): bool
    {
        return $this->onSpace($reservation->ad_space_id, function () use ($reservation): bool {
            $row = $this->fresh($reservation);
            if ($row->status !== AdReservation::HELD) {
                return false;
            }
            $this->close($row, AdReservation::RELEASED, 'انصراف');

            return true;
        });
    }

    /** سفارشِ درگاه؛ تا وقتی کاربر در بانک است جا نگه داشته می‌شود */
    public function beginOnline(AdReservation $reservation, User $user, ?string $title = null): AdOrder
    {
        return $this->onSpace($reservation->ad_space_id, function () use ($reservation, $user, $title): AdOrder {
            $row = $this->payable($reservation);
            $row->forceFill(['title' => $title ?? $row->title, 'held_until' => $this->until($row, self::BANK_MINUTES)])->save();

            // همان سفارشِ بازِ قبلی، تا دو کلیک دو تراکنشِ بانکی نشود
            $order = AdOrder::query()->where('ad_reservation_id', $row->id)->where('method', AdOrder::ONLINE)->where('status', AdOrder::PENDING)->latest('id')->first() ?? new AdOrder;
            $order->forceFill([
                'complex_id' => $row->complex_id, 'ad_reservation_id' => $row->id, 'user_id' => $user->id, 'method' => AdOrder::ONLINE, 'status' => AdOrder::PENDING,
                'amount_rial' => $row->amount_rial, 'settlement_iban' => $this->gateways->settlementIban($row->complex), 'gateway_receipt' => null,
            ])->save();

            return $order;
        });
    }

    /**
     * رسیدِ کارت‌به‌کارت: از این لحظه مهلت ندارد و تا تصمیمِ مدیر جا مالِ همین واحد است.
     *
     * @param  list<UploadedFile>  $files
     * @param  array{paid_on?: string|null, description?: string|null, title?: string|null}  $data
     */
    public function submitReceipt(AdReservation $reservation, User $user, array $files, array $data): AdReservation
    {
        $kinds = array_map(fn (UploadedFile $f): array => [(string) AttachmentPolicy::kindOf($f), $f->getSize() ?: 0], $files);

        $saved = Uploads::keepAll($files, 'operations/'.$reservation->complex_id, fn (array $stored): AdReservation => $this->onSpace($reservation->ad_space_id, function () use ($reservation, $user, $stored, $kinds, $data): AdReservation {
            $row = $this->payable($reservation);
            $order = new AdOrder;
            $order->forceFill([
                'complex_id' => $row->complex_id, 'ad_reservation_id' => $row->id, 'user_id' => $user->id, 'method' => AdOrder::RECEIPT, 'status' => AdOrder::PENDING,
                'amount_rial' => $row->amount_rial, 'paid_on' => $data['paid_on'] ?? ServiceSchedule::today()->toDateString(), 'description' => $data['description'] ?? null,
            ])->save();
            foreach ($stored as $index => $file) {
                (new ComplexFile)->forceFill([
                    'complex_id' => $row->complex_id, 'owner_type' => ComplexFile::AD_RECEIPT, 'owner_id' => $order->id, 'kind' => $kinds[$index][0], 'size' => $kinds[$index][1],
                    'path' => $file['path'], 'name' => $file['name'], 'uploaded_by' => $user->id,
                ])->save();
            }
            $row->forceFill(['status' => AdReservation::REVIEW, 'held_until' => null, 'title' => $data['title'] ?? $row->title])->save();

            return $row;
        }));

        $this->tellManagers($saved, 'ad_receipt', fn (string $unit, string $space): string => $unit.' برای '.$space.' رسید واریز فرستاد؛ منتظر تایید شماست');

        return $saved;
    }

    /* ── نتیجه‌ی درگاه ─────────────────────────────────────────────────── */

    /** @return 'settled'|'already'|'replayed' */
    public function completeOnline(AdOrder $order, string $tracking): string
    {
        $reservation = AdReservation::withoutGlobalScopes()->findOrFail($order->ad_reservation_id);
        $outcome = TrackingCodes::exclusively($tracking, fn (): string => $this->onSpace($reservation->ad_space_id, function (AdSpace $space) use ($order, $reservation, $tracking): string {
            $row = AdOrder::withoutGlobalScopes()->lockForUpdate()->findOrFail($order->id);
            if ($row->status !== AdOrder::PENDING) {
                return 'already';
            }
            // یک کدِ رهگیریِ بانک فقط یک پرداخت را می‌بندد
            if (TrackingCodes::claimedElsewhere($tracking, $row)) {
                $this->fail($row, $this->fresh($reservation));

                return 'replayed';
            }
            $row->forceFill(['status' => AdOrder::SUCCESS, 'tracking_code' => $tracking, 'paid_at' => now(), 'paid_on' => ServiceSchedule::today()->toDateString()])->save();
            $this->grant($space, $this->fresh($reservation), $row);

            return 'settled';
        }));

        if ($outcome === 'settled') {
            $this->announceOnline($order->refresh(), $reservation->refresh());
        }

        return $outcome;
    }

    /** بانک گفت پرداخت نشد: جا چند دقیقه‌ی دیگر برای تلاشِ دوباره می‌ماند */
    public function failOnline(AdOrder $order): void
    {
        $reservation = AdReservation::withoutGlobalScopes()->findOrFail($order->ad_reservation_id);
        $this->onSpace($reservation->ad_space_id, function () use ($order, $reservation): void {
            $row = AdOrder::withoutGlobalScopes()->lockForUpdate()->findOrFail($order->id);
            if ($row->status === AdOrder::PENDING) {
                $this->fail($row, $this->fresh($reservation));
            }
        });
    }

    /** نتیجه نامعلوم است: شاید پول کم شده، پس جا تا روشن شدنِ تکلیف به کسی داده نمی‌شود */
    public function markChecking(AdOrder $order): void
    {
        $reservation = AdReservation::withoutGlobalScopes()->findOrFail($order->ad_reservation_id);
        $this->onSpace($reservation->ad_space_id, function () use ($reservation): void {
            $row = $this->fresh($reservation);
            if ($row->status === AdReservation::HELD) {
                $row->forceFill(['status' => AdReservation::CHECKING, 'held_until' => null])->save();
            }
        });
    }

    /* ── مدیر ───────────────────────────────────────────────────────────── */

    public function approve(AdReservation $reservation, User $by): AdReservation
    {
        $done = $this->onSpace($reservation->ad_space_id, function (AdSpace $space) use ($reservation, $by): AdReservation {
            $row = $this->fresh($reservation);
            $order = $this->pendingReceipt($row);
            $order->forceFill(['status' => AdOrder::SUCCESS, 'paid_at' => now(), 'reviewed_by' => $by->id, 'reviewed_at' => now()])->save();
            $this->grant($space, $row, $order);
            $this->desk->log($row->complex, 'ad_space', $row->ad_space_id, $by, 'تایید رسید '.$this->who($row), $this->rangeLabel($row));

            return $row;
        });
        $this->tellUnit($done, 'ad_approved', fn (string $space): string => 'رسید شما تایید شد؛ '.$space.' '.$this->rangeLabel($done).' برای شماست');

        return $done;
    }

    public function reject(AdReservation $reservation, User $by, string $reason): void
    {
        $this->onSpace($reservation->ad_space_id, function () use ($reservation, $by, $reason): void {
            $row = $this->fresh($reservation);
            $this->pendingReceipt($row)->forceFill(['status' => AdOrder::REJECTED, 'reviewed_by' => $by->id, 'reviewed_at' => now(), 'review_note' => $reason])->save();
            $this->close($row, AdReservation::REJECTED, $reason);
            $this->desk->log($row->complex, 'ad_space', $row->ad_space_id, $by, 'رد رسید '.$this->who($row), $reason);
        });
        $this->tellUnit($reservation, 'ad_rejected', fn (string $space): string => 'رسید شما برای '.$space.' تایید نشد: '.$reason);
    }

    /** لغوِ رزروِ برقرار؛ پولی که رسیده «باید برگردد» می‌شود، نه پاک */
    public function cancel(AdReservation $reservation, ?User $by, string $reason): void
    {
        $this->onSpace($reservation->ad_space_id, function () use ($reservation, $by, $reason): void {
            $row = $this->fresh($reservation);
            if (! $row->occupies()) {
                throw DomainException::conflict('این رزرو دیگر برقرار نیست.', 'ads.reservation_closed');
            }
            $this->revoke($row, $by, $reason);
            $this->desk->log($row->complex, 'ad_space', $row->ad_space_id, $by, 'لغو رزرو '.$this->who($row), $reason);
        });
        $this->tellUnit($reservation, 'ad_cancelled', fn (string $space): string => 'رزرو شما در '.$space.' لغو شد: '.$reason);
    }

    /** برداشتنِ کارتِ تمام‌شده از صفحه‌ی مدیر؛ رزرو و پرداختش در تاریخچه می‌ماند («جزئیات ۶»، بندِ ۱) */
    public function removeCard(AdReservation $reservation): void
    {
        $this->onSpace($reservation->ad_space_id, function () use ($reservation): void {
            $row = $this->fresh($reservation);
            if ($row->occupies()) {
                throw DomainException::conflict('این رزرو هنوز برقرار است؛ بعد از پایان یا لغو می‌توانید کارتش را بردارید.', 'ads.running');
            }
            if ($row->orders()->where('refund_state', AdOrder::REFUND_DUE)->exists()) {
                throw DomainException::conflict('اول برگشت مبلغ این رزرو را ثبت کنید.', 'ads.refund_due');
            }
            $row->forceFill(['card_removed_at' => $row->card_removed_at ?? now()])->save();
        });
    }

    /** مدیر پول را بیرون از برنامه برگردانده و این‌جا ثبت می‌کند */
    public function refunded(AdOrder $order, User $by, ?string $note): void
    {
        $reservation = AdReservation::query()->findOrFail($order->ad_reservation_id);
        $this->onSpace($reservation->ad_space_id, function () use ($order, $reservation, $by, $note): void {
            $row = AdOrder::query()->lockForUpdate()->findOrFail($order->id);
            if ($row->refund_state !== AdOrder::REFUND_DUE) {
                throw DomainException::conflict('این پرداخت برگشت‌دادنی نیست یا پیش‌تر برگشته است.', 'ads.no_refund');
            }
            $row->forceFill(['refund_state' => AdOrder::REFUND_DONE, 'refunded_at' => now(), 'refund_note' => $note])->save();
            $this->desk->log($reservation->complex, 'ad_space', $reservation->ad_space_id, $by, 'برگرداندن '.Jalali::money($row->amount_rial).' ریال به '.$this->who($reservation), $note);
        });
        $this->tellUnit($reservation, 'ad_refunded', fn (string $space): string => 'مبلغ رزرو '.$space.' به شما برگردانده شد');
    }

    /** کارتِ تازه برای واحدها؛ یک بار، وقتی فضا برایشان باز می‌شود */
    public function announce(AdSpace $space): void
    {
        $this->desk->notify(
            ComplexMembers::query($space->complex_id, [UserRole::Owner, UserRole::Tenant])->where('users.is_active', true)->get(),
            new OperationNotification($space->complex_id, 'ad_space', 'فضای تبلیغاتی تازه برای واحدها: '.$space->name, '/ad-spaces/'.$space->id),
        );
    }

    /** با حذفِ فضا، در همان تراکنش و زیرِ همان قفل @return list<AdReservation> رزروهایی که لغو شدند */
    public function cancelAll(AdSpace $space, ?User $by, string $reason): array
    {
        $live = AdReservation::query()->where('ad_space_id', $space->id)->occupying()->lockForUpdate()->get();
        foreach ($live as $row) {
            $row->status === AdReservation::HELD ? $this->close($row, AdReservation::RELEASED, $reason) : $this->revoke($row, $by, $reason);
        }

        return $live->where('status', AdReservation::CANCELLED)->values()->all();
    }

    /** @param  list<AdReservation>  $cancelled */
    public function tellCancelled(array $cancelled, string $reason): void
    {
        foreach ($cancelled as $row) {
            $this->tellUnit($row, 'ad_cancelled', fn (string $space): string => 'رزرو شما در '.$space.' لغو شد: '.$reason);
        }
    }

    /* ── درون ───────────────────────────────────────────────────────────── */

    /**
     * کار زیرِ قفلِ ردیفِ فضا؛ جاهای مهلت‌گذشته و پایان‌یافته پیش از کار آزاد می‌شوند.
     *
     * @template T
     *
     * @param  Closure(AdSpace): T  $work
     * @return T
     */
    private function onSpace(int $spaceId, Closure $work): mixed
    {
        return DB::transaction(function () use ($spaceId, $work): mixed {
            $space = AdSpace::withoutGlobalScopes()->lockForUpdate()->findOrFail($spaceId);
            AdReservation::withoutGlobalScopes()->where('ad_space_id', $spaceId)->where('status', AdReservation::HELD)->where('held_until', '<=', now())
                ->update(['status' => AdReservation::RELEASED, 'slot' => null, 'close_reason' => 'مهلت پرداخت تمام شد', 'updated_at' => now()]);
            AdReservation::withoutGlobalScopes()->where('ad_space_id', $spaceId)->where('status', AdReservation::CONFIRMED)->whereNotNull('slot')
                ->whereDate('ends_on', '<', ServiceSchedule::today()->toDateString())->update(['slot' => null, 'updated_at' => now()]);

            return $work($space);
        }, attempts: 3);
    }

    /** پول رسیده؛ جا را قطعی کن، یا اگر دیگر جایی نیست پول را بدهکار شو */
    private function grant(AdSpace $space, AdReservation $row, AdOrder $order): void
    {
        $place = match (true) {
            in_array($row->status, [AdReservation::HELD, AdReservation::CHECKING, AdReservation::REVIEW], true) => $row->place_no,
            $row->status === AdReservation::RELEASED => $this->freePlace($space, $row),
            default => null,
        };
        if ($place === null) {
            $order->forceFill(['refund_state' => AdOrder::REFUND_DUE])->save();

            return;
        }

        $today = ServiceSchedule::today();
        $row->forceFill([
            'status' => AdReservation::CONFIRMED, 'place_no' => $place, 'slot' => self::slot($space->id, $place), 'held_until' => null, 'confirmed_at' => now(), 'close_reason' => null,
            'starts_on' => $today->toDateString(), 'ends_on' => $today->addDays($row->days - 1)->toDateString(),
        ])->save();
        // هم‌زمان رسید هم فرستاده بود: دیگر منتظرِ تأیید نیست
        if ($order->method === AdOrder::ONLINE) {
            AdOrder::withoutGlobalScopes()->where('ad_reservation_id', $row->id)->where('method', AdOrder::RECEIPT)->where('status', AdOrder::PENDING)->update([
                'status' => AdOrder::REJECTED, 'review_note' => 'همین رزرو از درگاه پرداخت شد؛ اگر کارت‌به‌کارت هم رسیده، مبلغش را برگردانید.', 'updated_at' => now(),
            ]);
        }

        $user = $row->user;
        $unit = self::unitLabel($row->unit);
        $booking = new AdBooking([
            'brand' => $row->title ?: $unit, 'contact_name' => $user?->name, 'contact_phone' => (string) $user?->phone,
            'starts_on' => $row->starts_on, 'ends_on' => $row->ends_on, 'note' => $row->note,
        ]);
        $booking->forceFill(['amount_rial' => $row->amount_rial, 'complex_id' => $space->complex_id, 'ad_space_id' => $space->id, 'ad_reservation_id' => $row->id, 'created_by' => $row->user_id])->save();
        $payment = new AdPayment(['amount_rial' => $order->amount_rial, 'paid_on' => $today->toDateString(), 'note' => $order->method === AdOrder::ONLINE ? 'درگاه، پیگیری '.$order->tracking_code : 'کارت‌به‌کارت']);
        $payment->forceFill(['complex_id' => $space->complex_id, 'ad_booking_id' => $booking->id, 'created_by' => $row->user_id])->save();
    }

    /** همان جای قبلی، وگرنه اولین جای خالیِ دیگر؛ سقفِ واحد این‌جا هم هست */
    private function freePlace(AdSpace $space, AdReservation $row): ?int
    {
        if ($space->removed_at !== null || ! $space->is_active) {
            return null;
        }
        $taken = AdReservation::withoutGlobalScopes()->where('ad_space_id', $space->id)->occupying()->get();
        if ($taken->where('unit_id', $row->unit_id)->count() >= $space->unit_limit) {
            return null;
        }

        return collect([$row->place_no, ...($space->unit_places > 0 ? range(1, $space->unit_places) : [])])
            ->first(fn (int $place): bool => $place <= $space->unit_places && ! $taken->contains('place_no', $place));
    }

    private function fail(AdOrder $order, AdReservation $row): void
    {
        $order->forceFill(['status' => AdOrder::FAILED])->save();
        if ($row->status === AdReservation::CHECKING) {
            $this->close($row, AdReservation::RELEASED, 'پرداخت انجام نشد');
        } elseif ($row->status === AdReservation::HELD) {
            $row->forceFill(['held_until' => $this->until($row, self::RETRY_MINUTES)])->save();
        }
    }

    private function revoke(AdReservation $row, ?User $by, string $reason): void
    {
        AdOrder::query()->where('ad_reservation_id', $row->id)->where('status', AdOrder::SUCCESS)->whereNull('refund_state')->update(['refund_state' => AdOrder::REFUND_DUE, 'updated_at' => now()]);
        AdOrder::query()->where('ad_reservation_id', $row->id)->where('method', AdOrder::RECEIPT)->where('status', AdOrder::PENDING)
            ->update(['status' => AdOrder::REJECTED, 'review_note' => $reason, 'reviewed_by' => $by?->id, 'reviewed_at' => now(), 'updated_at' => now()]);
        AdBooking::query()->where('ad_reservation_id', $row->id)->whereNull('cancelled_at')->update(['cancelled_at' => now(), 'cancel_reason' => mb_substr($reason, 0, 255), 'updated_at' => now()]);
        AdPayment::query()->whereIn('ad_booking_id', AdBooking::query()->where('ad_reservation_id', $row->id)->select('id'))->whereNull('voided_at')
            ->update(['voided_at' => now(), 'void_reason' => 'لغو رزرو: '.mb_substr($reason, 0, 400), 'updated_at' => now()]);
        $this->close($row, AdReservation::CANCELLED, $reason);
    }

    private function close(AdReservation $row, string $status, string $reason): void
    {
        $row->forceFill(['status' => $status, 'slot' => null, 'held_until' => null, 'close_reason' => $reason])->save();
    }

    private function fresh(AdReservation $reservation): AdReservation
    {
        return AdReservation::withoutGlobalScopes()->lockForUpdate()->findOrFail($reservation->id);
    }

    private function payable(AdReservation $reservation): AdReservation
    {
        $row = $this->fresh($reservation);
        if ($row->status !== AdReservation::HELD) {
            throw DomainException::conflict($row->status === AdReservation::RELEASED
                ? 'مهلت این انتخاب تمام شده و جا آزاد شده است؛ دوباره انتخاب کنید.'
                : 'برای این رزرو پیش‌تر پرداخت یا رسید ثبت شده است.', 'ads.not_payable');
        }

        return $row;
    }

    private function pendingReceipt(AdReservation $row): AdOrder
    {
        $order = $row->status !== AdReservation::REVIEW ? null
            : AdOrder::query()->where('ad_reservation_id', $row->id)->where('method', AdOrder::RECEIPT)->where('status', AdOrder::PENDING)->lockForUpdate()->latest('id')->first();

        return $order ?? throw DomainException::conflict('این رزرو رسیدی در انتظار تایید ندارد.', 'ads.no_receipt');
    }

    private function until(AdReservation $row, int $minutes): \DateTimeInterface
    {
        $limit = ($row->created_at ?? now())->copy()->addMinutes(self::MAX_MINUTES);

        return max($row->held_until ?? now(), min($limit, now()->addMinutes($minutes)));
    }

    private function unitOf(User $user, Complex $complex, ?int $unitId): Unit
    {
        $units = $user->currentUnits()->where('units.complex_id', $complex->id)->orderBy('units.id')->get();
        $unit = $unitId === null ? ($units->count() === 1 ? $units->first() : null) : $units->firstWhere('id', $unitId);

        return $unit ?? throw DomainException::invalid('واحد خود را انتخاب کنید.', 'ads.unit', ['unit_id' => ['واحد خود را انتخاب کنید.']]);
    }

    private static function slot(int $space, int $place): string
    {
        return $space.':'.$place;
    }

    private function who(AdReservation $row): string
    {
        return self::unitLabel($row->unit);
    }

    public static function unitLabel(?Unit $unit): string
    {
        return $unit === null ? 'واحد' : 'واحد '.Jalali::digits($unit->unit_number);
    }

    private function rangeLabel(AdReservation $row): string
    {
        return $row->starts_on === null || $row->ends_on === null ? '' : 'از '.Jalali::date($row->starts_on->toDateString()).' تا '.Jalali::date($row->ends_on->toDateString());
    }

    private function announceOnline(AdOrder $order, AdReservation $row): void
    {
        if ($order->refund_state === AdOrder::REFUND_DUE) {
            $this->tellManagers($row, 'ad_refund', fn (string $unit, string $space): string => 'پول '.$unit.' برای '.$space.' پس از پایان مهلت رسید و جا پر بود؛ مبلغ را برگردانید');
            $this->tellUnit($row, 'ad_refund', fn (string $space): string => 'پرداخت شما برای '.$space.' پس از پایان مهلت رسید و جا پر شده بود؛ مدیر مبلغ را برمی‌گرداند');

            return;
        }
        $this->desk->log($row->complex, 'ad_space', $row->ad_space_id, $row->user, 'خرید از درگاه: '.$this->who($row), $this->rangeLabel($row));
        $this->tellManagers($row, 'ad_paid', fn (string $unit, string $space): string => $unit.' '.$space.' را از درگاه خرید');
    }

    /** @param  Closure(string, string): string  $title */
    private function tellManagers(AdReservation $row, string $event, Closure $title): void
    {
        $this->desk->notify($this->desk->managers($row->complex), new OperationNotification($row->complex_id, $event, $title($this->who($row), '«'.$this->spaceName($row).'»'), '/ad-spaces/'.$row->ad_space_id.'/units'));
    }

    /** @param  Closure(string): string  $title */
    private function tellUnit(AdReservation $row, string $event, Closure $title): void
    {
        if ($row->user !== null) {
            $this->desk->notify([$row->user], new OperationNotification($row->complex_id, $event, $title('«'.$this->spaceName($row).'»'), '/ad-spaces/history'));
        }
    }

    private function spaceName(AdReservation $row): string
    {
        return (string) AdSpace::withoutGlobalScopes()->whereKey($row->ad_space_id)->value('name');
    }
}
