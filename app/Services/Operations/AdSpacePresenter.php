<?php

namespace App\Services\Operations;

use App\Models\AdBooking;
use App\Models\AdPayment;
use App\Models\AdReservation;
use App\Models\AdSpace;
use App\Models\Complex;
use App\Models\ComplexFile;
use App\Support\Jalali;
use Illuminate\Support\Collection;

/** شکلِ پاسخِ فضا، قرارداد و دریافتی در همه‌ی صفحه‌های «فضاهای تبلیغاتی» */
final class AdSpacePresenter
{
    /**
     * @param  Collection<int, AdBooking>  $live  قراردادهای جاری و بعدی، به ترتیبِ شروع
     * @param  Collection<int, \Illuminate\Database\Eloquent\Collection<int, ComplexFile>>  $files
     * @param  Collection<int, AdReservation>  $taken  رزروهایی که همین حالا جای واحدها را گرفته‌اند
     * @return array<string, mixed>
     */
    public static function space(AdSpace $space, Collection $live, Collection $files, Collection $taken): array
    {
        $status = AdSpaceDesk::status($space, $live->first());
        $own = $files->get($space->id, collect())->map(fn (ComplexFile $f) => ComplexFiles::present($f, '/api/v1/ad-spaces/files'))->values();
        $outlook = AdInventory::outlook($space->capacity, $live);
        $outside = AdInventory::outlook($space->outsidePlaces(), $live->whereNull('ad_reservation_id')->values());
        // جای واحدی که رسیدش منتظرِ تایید است قرارداد ندارد ولی خالی هم نیست
        $unitFree = max(0, $space->unit_places - $taken->where('place_no', '<=', $space->unit_places)->count());
        $outsideFree = $space->outsidePlaces() - $outside['usedToday'];
        $used = $space->capacity - $unitFree - $outsideFree;
        $freeFrom = $used < $space->capacity ? ServiceSchedule::today()->toDateString() : $outlook['freeFrom'];
        // همه‌ی جاها گرفته ولی قراردادی نیست که تاریخِ پایان داشته باشد (رسیدِ منتظرِ تایید)
        $freeFrom = $used >= $space->capacity && $freeFrom === ServiceSchedule::today()->toDateString() ? null : $freeFrom;

        return [
            'id' => $space->id,
            'name' => $space->name,
            'kind' => $space->kind,
            'kindLabel' => AdSpace::KINDS[$space->kind] ?? AdSpace::KINDS['other'],
            'code' => $space->code,
            'location' => $space->location,
            'floor' => $space->floor,
            'widthCm' => $space->width_cm,
            'heightCm' => $space->height_cm,
            'isLit' => $space->is_lit,
            'description' => $space->description,
            'capacity' => $space->capacity,
            'unitPlaces' => $space->unit_places,
            'priceRial' => $space->price_rial,
            'periodDays' => $space->period_days,
            'unitLimit' => $space->unit_limit,
            'dailyRial' => $space->daily_rial,
            'monthlyRial' => $space->monthly_rial,
            'isActive' => $space->is_active,
            'status' => $status,
            'statusLabel' => AdSpaceDesk::LABELS[$status][0],
            'statusColor' => AdSpaceDesk::LABELS[$status][1],
            'usedToday' => $used,
            'unitFree' => $unitFree,
            'outsideFree' => $outsideFree,
            'outsideFreeFromLabel' => $outside['freeFrom'] === null ? null : Jalali::date($outside['freeFrom']),
            'freeFrom' => $freeFrom,
            'freeFromLabel' => $freeFrom === null ? null : Jalali::date($freeFrom),
            'sold30' => $outlook['sold30'],
            'freeDays30' => $space->is_active ? $outlook['freeDays30'] : 0,
            'cover' => $own->firstWhere('kind', 'image')['url'] ?? null,
            'files' => $own,
            'booking' => $live->first() ? self::booking($live->first()) : null,
        ];
    }

    /** @return array<string, mixed> */
    public static function booking(AdBooking $booking): array
    {
        [$label, $color] = AdSpaceDesk::bookingStatus($booking);

        return [
            'id' => $booking->id,
            'brand' => $booking->brand,
            'contractNo' => $booking->contract_no,
            'contactName' => $booking->contact_name,
            'contactPhone' => $booking->contact_phone,
            'amountRial' => $booking->amount_rial,
            'startsOn' => $booking->starts_on->toDateString(),
            'endsOn' => $booking->ends_on->toDateString(),
            'startLabel' => Jalali::date($booking->starts_on->toDateString()),
            'endLabel' => Jalali::date($booking->ends_on->toDateString()),
            'days' => (int) $booking->starts_on->diffInDays($booking->ends_on) + 1,
            'showWeekdays' => $booking->show_weekdays,
            'showFrom' => $booking->show_from,
            'showTo' => $booking->show_to,
            'showDays' => self::showDays($booking),
            'showHours' => self::showHours($booking),
            'note' => $booking->note,
            'statusLabel' => $label,
            'statusColor' => $color,
            'canEdit' => $booking->cancelled_at === null && $booking->ad_reservation_id === null,
            'fromUnit' => $booking->ad_reservation_id !== null,
            'cancelReason' => $booking->cancel_reason,
            'cancelledAt' => $booking->cancelled_at === null ? null : Jalali::dateTime($booking->cancelled_at),
            'createdAt' => $booking->created_at === null ? null : Jalali::dateTime($booking->created_at),
            'isOver' => $booking->isOver(),
            'cardRemoved' => $booking->card_removed_at !== null,
        ];
    }

    /**
     * کارت‌های قرارداد با حساب و فایل‌هایشان؛ `payments` از پیش خوانده شده.
     *
     * @param  Collection<int, AdBooking>  $bookings
     * @return list<array<string, mixed>>
     */
    public static function contracts(Complex $complex, Collection $bookings): array
    {
        $files = ComplexFiles::of($complex, ComplexFile::AD_BOOKING, $bookings->pluck('id')->all());

        return $bookings->map(fn (AdBooking $b): array => self::contract($b) + [
            'files' => $files->get($b->id, collect())->map(fn (ComplexFile $f) => ComplexFiles::present($f, '/api/v1/ad-spaces/files'))->values(),
        ])->values()->all();
    }

    /**
     * قرارداد با حسابش: رسیده، مانده و ردیف‌های دریافتی (باطل‌شده هم با دلیلش می‌ماند). `payments` باید از پیش خوانده شده باشد.
     *
     * @return array<string, mixed>
     */
    public static function contract(AdBooking $booking): array
    {
        $paid = $booking->paidRial();

        return self::booking($booking) + [
            'paidRial' => $paid,
            'leftRial' => $booking->amount_rial === null || $booking->cancelled_at !== null ? null : max(0, $booking->amount_rial - $paid),
            'payments' => $booking->payments->map(fn (AdPayment $p): array => [
                'id' => $p->id,
                'amountRial' => $p->amount_rial,
                'date' => Jalali::date($p->paid_on->toDateString()),
                'note' => $p->note,
                'voidReason' => $p->voided_at === null ? null : (string) $p->void_reason,
            ])->values(),
        ];
    }

    /** «کل روزهای هفته» یا «شنبه، دوشنبه» ؛ ترتیبِ هفته از شنبه (۶) */
    private static function showDays(AdBooking $booking): string
    {
        $shown = $booking->show_weekdays;
        if ($shown === null || count($shown) === 7) {
            return 'کل روزهای هفته';
        }

        return implode('، ', array_map(fn (int $d): string => ServiceSchedule::WEEKDAYS[$d], array_values(array_filter([6, 0, 1, 2, 3, 4, 5], fn (int $d) => in_array($d, $shown, true)))));
    }

    private static function showHours(AdBooking $booking): string
    {
        return $booking->show_from === null ? 'تمام‌وقت' : 'ساعت '.Jalali::digits($booking->show_from.' تا '.$booking->show_to);
    }
}
