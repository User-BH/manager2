<?php

namespace App\Services\Operations;

use App\Models\AdOrder;
use App\Models\AdReservation;
use App\Models\AdSpace;
use App\Models\Complex;
use App\Models\ComplexFile;
use App\Models\User;
use App\Support\Jalali;
use Illuminate\Support\Collection;

/** شکلِ رزرو، پرداخت و جاهای یک فضا برای مدیر و واحد («جزئیات ۴»، بندِ ۱۰) */
final class AdReservationPresenter
{
    /** @var array<string, array{0: string, 1: string}> */
    public const LABELS = [
        AdReservation::HELD => ['در حال پرداخت', 'amber'],
        AdReservation::CHECKING => ['در حال بررسی بانک', 'amber'],
        AdReservation::REVIEW => ['منتظر تایید رسید', 'sky'],
        AdReservation::CONFIRMED => ['خریداری شده', 'emerald'],
        AdReservation::RELEASED => ['رها شده', 'slate'],
        AdReservation::REJECTED => ['رسید رد شده', 'rose'],
        AdReservation::CANCELLED => ['لغو شده', 'rose'],
    ];

    /**
     * @param  Collection<int, \Illuminate\Database\Eloquent\Collection<int, ComplexFile>>  $receipts  فایل‌های رسید به کلیدِ سفارش
     * @return array<string, mixed>
     */
    public static function reservation(AdReservation $row, Collection $receipts, string $filesBase): array
    {
        [$label, $color] = match (true) {
            $row->hasExpired() => self::LABELS[AdReservation::RELEASED],
            $row->hasEnded() => ['پایان‌یافته', 'slate'],
            default => self::LABELS[$row->status],
        };

        return [
            'id' => $row->id,
            'spaceId' => $row->ad_space_id,
            'spaceName' => $row->space?->name,
            'spaceRemoved' => $row->space?->removed_at !== null,
            'placeNo' => $row->place_no,
            'unitLabel' => AdReservations::unitLabel($row->unit),
            'person' => $row->user?->name,
            'phone' => $row->user?->phone,
            'status' => $row->hasExpired() ? AdReservation::RELEASED : $row->status,
            'statusLabel' => $label,
            'statusColor' => $color,
            'isLive' => $row->occupies(),
            'amountRial' => $row->amount_rial,
            'days' => $row->days,
            'title' => $row->title,
            'note' => $row->note,
            'startLabel' => $row->starts_on === null ? null : Jalali::date($row->starts_on->toDateString()),
            'endLabel' => $row->ends_on === null ? null : Jalali::date($row->ends_on->toDateString()),
            'closeReason' => $row->close_reason,
            'confirmedAt' => $row->confirmed_at === null ? null : Jalali::dateTime($row->confirmed_at),
            // پولِ برنگشته را نمی‌شود از چشم انداخت
            'canRemove' => ! $row->occupies() && $row->card_removed_at === null && ! $row->orders->contains('refund_state', AdOrder::REFUND_DUE),
            'cardRemoved' => $row->card_removed_at !== null,
            'createdAt' => $row->created_at === null ? null : Jalali::dateTime($row->created_at),
            'orders' => $row->orders->map(fn (AdOrder $o): array => self::order($o, $receipts, $filesBase))->values(),
        ];
    }

    /**
     * @param  Collection<int, \Illuminate\Database\Eloquent\Collection<int, ComplexFile>>  $receipts
     * @return array<string, mixed>
     */
    private static function order(AdOrder $order, Collection $receipts, string $filesBase): array
    {
        [$label, $color] = match ($order->status) {
            AdOrder::SUCCESS => ['پرداخت شد', 'emerald'],
            AdOrder::FAILED => ['ناموفق', 'rose'],
            AdOrder::REJECTED => ['رد شد', 'rose'],
            default => $order->method === AdOrder::RECEIPT ? ['منتظر تایید', 'sky'] : ['نیمه‌تمام', 'slate'],
        };

        return [
            'id' => $order->public_id,
            'method' => $order->method,
            'methodLabel' => $order->method === AdOrder::ONLINE ? 'درگاه پرداخت' : 'کارت‌به‌کارت',
            'status' => $order->status,
            'statusLabel' => $label,
            'statusColor' => $color,
            'amountRial' => $order->amount_rial,
            'trackingCode' => $order->tracking_code,
            'paidOn' => $order->paid_on === null ? null : Jalali::date($order->paid_on->toDateString()),
            'description' => $order->description,
            'reviewNote' => $order->review_note,
            'refund' => $order->refund_state,
            'refundedAt' => $order->refunded_at === null ? null : Jalali::dateTime($order->refunded_at),
            'refundNote' => $order->refund_note,
            'createdAt' => $order->created_at === null ? null : Jalali::dateTime($order->created_at),
            'files' => $receipts->get($order->id, collect())->map(fn (ComplexFile $f): array => ComplexFiles::present($f, $filesBase))->values(),
        ];
    }

    /**
     * @param  iterable<AdReservation>  $rows
     * @return list<array<string, mixed>>
     */
    public static function list(Complex $complex, iterable $rows, string $filesBase): array
    {
        $rows = collect($rows);
        $receipts = ComplexFiles::of($complex, ComplexFile::AD_RECEIPT, $rows->flatMap(fn (AdReservation $r) => $r->orders->modelKeys())->values()->all());

        return $rows->map(fn (AdReservation $r): array => self::reservation($r, $receipts, $filesBase))->values()->all();
    }

    /**
     * جاهای واحدها با وضعیتِ همین لحظه: `free`، `busy` (کسی انتخاب کرده و دارد می‌پردازد)، `taken`، `mine`.
     *
     * @param  Collection<int, AdReservation>  $live
     * @return list<array{no: int, state: string, untilLabel: string|null}>
     */
    public static function places(AdSpace $space, Collection $live, ?User $viewer = null): array
    {
        $byPlace = $live->keyBy('place_no');

        return array_map(function (int $no) use ($byPlace, $viewer): array {
            $row = $byPlace->get($no);

            return [
                'no' => $no,
                'state' => match (true) {
                    $row === null => 'free',
                    $viewer !== null && $row->user_id === $viewer->id => 'mine',
                    $row->status === AdReservation::HELD => 'busy',
                    default => 'taken',
                },
                'untilLabel' => $row?->ends_on === null ? null : Jalali::date($row->ends_on->toDateString()),
            ];
        }, $space->unit_places > 0 ? range(1, $space->unit_places) : []);
    }
}
