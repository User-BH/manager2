<?php

namespace App\Services\Operations;

use App\Models\AdBooking;
use App\Models\AdPayment;
use App\Models\AdSpace;
use App\Models\ComplexFile;
use App\Support\Jalali;
use Illuminate\Support\Collection;

/** شکلِ پاسخِ فضا، قرارداد و دریافتی در همه‌ی صفحه‌های «فضاهای تبلیغاتی» */
final class AdSpacePresenter
{
    /**
     * @param  Collection<int, AdBooking>  $live  قراردادهای جاری و بعدی، به ترتیبِ شروع
     * @param  Collection<int, \Illuminate\Database\Eloquent\Collection<int, ComplexFile>>  $files
     * @return array<string, mixed>
     */
    public static function space(AdSpace $space, Collection $live, Collection $files): array
    {
        $status = AdSpaceDesk::status($space, $live->first());
        $own = $files->get($space->id, collect())->map(fn (ComplexFile $f) => ComplexFiles::present($f, '/api/v1/ad-spaces/files'))->values();
        $outlook = AdInventory::outlook($space, $live);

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
            'usedToday' => $outlook['usedToday'],
            'freeFrom' => $outlook['freeFrom'],
            'freeFromLabel' => $outlook['freeFrom'] === null ? null : Jalali::date($outlook['freeFrom']),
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
            'showLabel' => self::showLabel($booking),
            'note' => $booking->note,
            'statusLabel' => $label,
            'statusColor' => $color,
            'canEdit' => $booking->cancelled_at === null && $booking->ad_reservation_id === null,
            'fromUnit' => $booking->ad_reservation_id !== null,
            'cancelReason' => $booking->cancel_reason,
        ];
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

    /** «شنبه، دوشنبه؛ ۰۸:۰۰ تا ۲۰:۰۰» — نمایشِ تمام‌وقت چیزی نمی‌گوید */
    private static function showLabel(AdBooking $booking): ?string
    {
        // ترتیبِ هفته از شنبه (۶)
        $days = $booking->show_weekdays === null ? null
            : implode('، ', array_map(fn (int $d): string => ServiceSchedule::WEEKDAYS[$d], array_values(array_filter([6, 0, 1, 2, 3, 4, 5], fn (int $d) => in_array($d, $booking->show_weekdays, true)))));
        $hours = $booking->show_from === null ? null : Jalali::digits($booking->show_from.' تا '.$booking->show_to);

        return implode('؛ ', array_filter([$days, $hours])) ?: null;
    }
}
