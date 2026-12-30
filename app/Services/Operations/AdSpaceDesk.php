<?php

namespace App\Services\Operations;

use App\Exceptions\DomainException;
use App\Models\AdBooking;
use App\Models\AdPayment;
use App\Models\AdReservation;
use App\Models\AdSpace;
use App\Models\Complex;
use App\Models\User;
use App\Support\Jalali;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * فضاهای تبلیغاتی (۱۶/۱۱): وضعیت از تاریخِ رزروها و به وقتِ تهران؛ قراردادِ بیش از ظرفیت زیرِ قفلِ همان فضا رد می‌شود.
 */
final class AdSpaceDesk
{
    /** سقفِ فضاهای یک مجتمع؛ فهرست بی صفحه‌بندی خوانده می‌شود */
    public const LIMIT = 200;

    /** سقفِ تصویر و فایلِ هر فضا و هر قرارداد («جزئیات ۶»، بندِ ۱) */
    public const FILES = 5;

    public const FREE = 'free';

    public const RESERVED = 'reserved';

    public const RUNNING = 'running';

    public const OUT = 'out';

    public const LABELS = [
        self::FREE => ['آزاد', 'emerald'],
        self::RUNNING => ['در حال نمایش', 'sky'],
        self::RESERVED => ['رزرو شده', 'amber'],
        self::OUT => ['غیرفعال', 'slate'],
    ];

    /**
     * رزروِ جاری یا نزدیک‌ترین رزروِ بعدی.
     *
     * @return Builder<AdBooking>
     */
    public static function live(Complex $complex): Builder
    {
        return AdBooking::query()->where('complex_id', $complex->id)->whereNull('cancelled_at')
            ->whereDate('ends_on', '>=', ServiceSchedule::today()->toDateString())->orderBy('starts_on')->orderBy('id');
    }

    public static function status(AdSpace $space, ?AdBooking $next): string
    {
        return match (true) {
            $next !== null && $next->starts_on->toDateString() <= ServiceSchedule::today()->toDateString() => self::RUNNING,
            $next !== null => self::RESERVED,
            $space->is_active => self::FREE,
            default => self::OUT,
        };
    }

    /** وضعیتِ خودِ رزرو @return array{0: string, 1: string} برچسب و رنگ */
    public static function bookingStatus(AdBooking $booking): array
    {
        $today = ServiceSchedule::today()->toDateString();

        return match (true) {
            $booking->cancelled_at !== null => ['لغو شده', 'rose'],
            $booking->ends_on->toDateString() < $today => ['پایان‌یافته', 'slate'],
            $booking->starts_on->toDateString() <= $today => self::LABELS[self::RUNNING],
            default => self::LABELS[self::RESERVED],
        };
    }

    /** @param  array<string, mixed>  $data */
    public function book(AdSpace $space, array $data, User $by, ?int $bookingId = null): AdBooking
    {
        return DB::transaction(function () use ($space, $data, $by, $bookingId): AdBooking {
            $locked = AdSpace::query()->whereKey($space->id)->whereNull('removed_at')->lockForUpdate()->firstOrFail();
            $booking = $bookingId === null ? new AdBooking : AdBooking::query()->where('ad_space_id', $locked->id)->whereNull('cancelled_at')->findOrFail($bookingId);
            self::ensureOutside($booking);
            if ($bookingId === null && ! $locked->is_active) {
                throw DomainException::conflict('این فضا غیرفعال است؛ اول آن را فعال کنید.', 'ads.inactive');
            }

            // «۶» ِ متنی هم همان شنبه است؛ سنجشِ روزها عددی است
            $booking->fill([...$data, 'show_weekdays' => isset($data['show_weekdays']) ? array_map('intval', $data['show_weekdays']) : null]);
            // مبلغ از تعرفه می‌آید؛ در ویرایش فقط وقتی بازه عوض شده باشد
            if (! $booking->exists || $booking->isDirty(['starts_on', 'ends_on']) || $booking->amount_rial === null) {
                $booking->amount_rial = AdTariff::amount($locked, $booking->starts_on->toDateString(), $booking->ends_on->toDateString());
            }
            if ($booking->amount_rial === null) {
                throw DomainException::conflict('قیمت این فضا نوشته نشده است؛ اول از «ویرایش» قیمت هر جا را بنویسید.', 'ads.no_price');
            }
            if ($booking->exists && $booking->amount_rial < $booking->load('payments')->paidRial()) {
                $message = 'مبلغ این بازه '.Jalali::money($booking->amount_rial).' ریال است و از پولی که برای قرارداد گرفته‌اید کمتر می‌شود.';
                throw DomainException::invalid($message, 'ads.paid', ['ends_on' => [$message]]);
            }
            $this->ensureRoom($locked, $booking);
            if (! $booking->exists) {
                $booking->forceFill(['complex_id' => $locked->complex_id, 'ad_space_id' => $locked->id, 'created_by' => $by->id]);
            }
            $booking->save();

            return $booking;
        }, attempts: 3);
    }

    /**
     * ظرفیتِ تازه نباید از قراردادهای جاری و بعدی کمتر شود
     *
     * @param  array<string, mixed>  $data
     */
    public function save(AdSpace $space, array $data): void
    {
        DB::transaction(function () use ($space, $data): void {
            $locked = AdSpace::query()->whereKey($space->id)->whereNull('removed_at')->lockForUpdate()->firstOrFail();
            $outside = $locked->outsidePlaces();
            $locked->fill($data);
            if ($locked->outsidePlaces() < $outside) {
                $live = $this->current($locked)->get();
                foreach ($live as $booking) {
                    $full = $locked->outsidePlaces() === 0 ? $booking->starts_on->toDateString() : AdInventory::overflow($booking, $live->except([$booking->id]), $locked->outsidePlaces());
                    if ($full !== null) {
                        $message = 'در '.Jalali::date($full).' بیشتر از این تعداد قرارداد با بیرون از مجتمع دارید؛ جای بیرونی کمتر نمی‌شود.';
                        throw DomainException::invalid($message, 'ads.capacity', ['capacity' => [$message]]);
                    }
                }
            }
            // جایی که همین حالا دستِ یک واحد است با ویرایش گم نمی‌شود
            $highest = (int) AdReservation::query()->where('ad_space_id', $locked->id)->occupying()->max('place_no');
            if ($locked->unit_places < $highest) {
                $message = 'جای شماره‌ی '.Jalali::digits((string) $highest).' دست یک واحد است؛ جاهای واحدها کمتر از این نمی‌شود.';
                throw DomainException::invalid($message, 'ads.unit_places', ['unit_places' => [$message]]);
            }
            $locked->save();
            $space->setRawAttributes($locked->getAttributes(), true);
        }, attempts: 3);
    }

    /** @param  array{amount_rial: int, paid_on: string, note?: string|null}  $data */
    public function receive(AdBooking $booking, array $data, User $by): AdPayment
    {
        return DB::transaction(function () use ($booking, $data, $by): AdPayment {
            $row = AdBooking::query()->whereKey($booking->id)->lockForUpdate()->firstOrFail()->load('payments');
            self::ensureOutside($row);
            $left = $row->amount_rial === null ? null : $row->amount_rial - $row->paidRial();
            if ($left !== null && $data['amount_rial'] > $left) {
                $message = $left > 0 ? 'مانده‌ی این قرارداد '.Jalali::money($left).' ریال است.' : 'این قرارداد کامل تسویه شده است.';
                throw DomainException::invalid($message, 'ads.overpaid', ['amount_rial' => [$message]]);
            }
            $payment = new AdPayment($data);
            $payment->forceFill(['complex_id' => $row->complex_id, 'ad_booking_id' => $row->id, 'created_by' => $by->id])->save();

            return $payment;
        }, attempts: 3);
    }

    /** دریافتیِ اشتباه باطل می‌شود و با دلیلش می‌ماند */
    public function void(AdPayment $payment, string $reason): void
    {
        DB::transaction(function () use ($payment, $reason): void {
            $row = AdPayment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();
            self::ensureOutside(AdBooking::query()->findOrFail($row->ad_booking_id));
            if ($row->voided_at !== null) {
                throw DomainException::conflict('این دریافتی قبلاً باطل شده است.', 'ads.voided');
            }
            $row->forceFill(['voided_at' => now(), 'void_reason' => $reason])->save();
        }, attempts: 3);
    }

    public function ensureLimit(int $total): void
    {
        if ($total > self::LIMIT) {
            throw DomainException::invalid('هر مجتمع حداکثر '.Jalali::digits((string) self::LIMIT).' فضای تبلیغاتی دارد.', 'ads.limit');
        }
    }

    /** @return Builder<AdBooking> */
    private function current(AdSpace $space): Builder
    {
        return AdBooking::query()->where('ad_space_id', $space->id)->whereNull('ad_reservation_id')->whereNull('cancelled_at')->whereDate('ends_on', '>=', ServiceSchedule::today()->toDateString())->orderBy('starts_on');
    }

    private function ensureRoom(AdSpace $space, AdBooking $booking): void
    {
        // جاهای واحدها جداست و از راهِ رزروِ خودشان پر می‌شود
        if ($space->outsidePlaces() === 0) {
            $message = 'همه‌ی جاهای این فضا برای واحدهای مجتمع است؛ برای قرارداد با بیرون، از «ویرایش» جا کنار بگذارید.';
            throw DomainException::invalid($message, 'ads.taken', ['starts_on' => [$message]]);
        }
        $others = AdBooking::query()->where('ad_space_id', $space->id)->whereNull('ad_reservation_id')->whereNull('cancelled_at')->whereKeyNot($booking->id ?? 0)
            ->whereDate('starts_on', '<=', $booking->ends_on->toDateString())->whereDate('ends_on', '>=', $booking->starts_on->toDateString())->orderBy('starts_on')->get();
        $full = AdInventory::overflow($booking, $others, $space->outsidePlaces());
        if ($full === null) {
            return;
        }
        $clash = $others->first(fn (AdBooking $b) => AdInventory::showsOn($b, $full));
        $message = $space->outsidePlaces() === 1 && $clash !== null
            ? 'این فضا از '.Jalali::date($clash->starts_on->toDateString()).' تا '.Jalali::date($clash->ends_on->toDateString()).' برای «'.$clash->brand.'» رزرو است.'
            : 'ظرفیت این فضا در '.Jalali::date($full).' پر است ('.Jalali::digits((string) $space->outsidePlaces()).' تبلیغ همزمان).';
        throw DomainException::invalid($message, 'ads.taken', ['starts_on' => [$message]]);
    }

    /** لغوِ پیش از پایان؛ ردیف و دلیلش در تاریخچه می‌ماند */
    public function cancel(AdBooking $booking, string $reason): void
    {
        DB::transaction(function () use ($booking, $reason): void {
            $row = AdBooking::query()->whereKey($booking->id)->lockForUpdate()->firstOrFail();
            self::ensureOutside($row);
            if ($row->cancelled_at !== null || $row->ends_on->toDateString() < ServiceSchedule::today()->toDateString()) {
                throw DomainException::conflict('این قرارداد دیگر برقرار نیست.', 'ads.closed');
            }
            $row->forceFill(['cancelled_at' => now(), 'cancel_reason' => $reason])->save();
        }, attempts: 3);
    }

    /** برداشتنِ کارتِ قراردادِ تمام‌شده از صفحه؛ خودِ قرارداد و دریافتی‌هایش در تاریخچه می‌ماند («جزئیات ۶»، بندِ ۱) */
    public function removeCard(AdBooking $booking): void
    {
        self::ensureOutside($booking);
        if (! $booking->isOver()) {
            throw DomainException::conflict('این قرارداد هنوز برقرار است؛ اول آن را لغو کنید.', 'ads.running');
        }
        $booking->forceFill(['card_removed_at' => $booking->card_removed_at ?? now()])->save();
    }

    /** حذفِ فضا و لغوِ قراردادها و رزروهای جاری و بعدی‌اش؛ واحدهایی که پولشان رسیده خبردار می‌شوند @return int شمارِ لغوشده‌ها */
    public function remove(AdSpace $space, AdReservations $reservations, User $by): int
    {
        [$count, $cancelled] = DB::transaction(function () use ($space, $reservations, $by): array {
            $row = AdSpace::query()->whereKey($space->id)->whereNull('removed_at')->lockForUpdate()->firstOrFail();
            $row->forceFill(['removed_at' => now()])->save();
            $cancelled = $reservations->cancelAll($row, $by, 'حذف فضا');

            return [count($cancelled) + AdBooking::query()->where('ad_space_id', $row->id)->whereNull('cancelled_at')
                ->whereDate('ends_on', '>=', ServiceSchedule::today()->toDateString())->update(['cancelled_at' => now(), 'cancel_reason' => 'حذف فضا']), $cancelled];
        }, attempts: 3);
        $reservations->tellCancelled($cancelled, 'حذف فضا');

        return $count;
    }

    /** قراردادی که از رزروِ یک واحد آمده فقط با همان رزرو عوض یا لغو می‌شود، وگرنه این دو از هم جدا می‌افتند */
    public static function ensureOutside(AdBooking $booking): void
    {
        if ($booking->ad_reservation_id !== null) {
            throw DomainException::conflict('این قرارداد از رزرو یک واحد ساخته شده است؛ از کارت همان رزرو مدیریتش کنید.', 'ads.unit_booking');
        }
    }
}
