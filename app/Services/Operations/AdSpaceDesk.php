<?php

namespace App\Services\Operations;

use App\Exceptions\DomainException;
use App\Models\AdBooking;
use App\Models\AdSpace;
use App\Models\Complex;
use App\Models\User;
use App\Support\Jalali;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * فضاهای تبلیغاتی (۱۶/۱۱): وضعیت از تاریخِ رزروها و به وقتِ تهران؛ رزروِ روی‌هم زیرِ قفلِ همان فضا رد می‌شود.
 */
final class AdSpaceDesk
{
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
            if ($bookingId === null && ! $locked->is_active) {
                throw DomainException::conflict('این فضا غیرفعال است؛ اول آن را فعال کنید.', 'ads.inactive');
            }

            $clash = AdBooking::query()->where('ad_space_id', $locked->id)->whereNull('cancelled_at')->whereKeyNot($bookingId ?? 0)
                ->whereDate('starts_on', '<=', $data['ends_on'])->whereDate('ends_on', '>=', $data['starts_on'])->orderBy('starts_on')->first();
            if ($clash !== null) {
                $message = 'این فضا از '.Jalali::date($clash->starts_on->toDateString()).' تا '.Jalali::date($clash->ends_on->toDateString()).' برای «'.$clash->brand.'» رزرو است.';
                throw DomainException::invalid($message, 'ads.taken', ['starts_on' => [$message]]);
            }

            $booking->fill($data);
            if (! $booking->exists) {
                $booking->forceFill(['complex_id' => $locked->complex_id, 'ad_space_id' => $locked->id, 'created_by' => $by->id]);
            }
            $booking->save();

            return $booking;
        }, attempts: 3);
    }

    /** لغوِ پیش از پایان؛ ردیف و دلیلش در تاریخچه می‌ماند */
    public function cancel(AdBooking $booking, string $reason): void
    {
        DB::transaction(function () use ($booking, $reason): void {
            $row = AdBooking::query()->whereKey($booking->id)->lockForUpdate()->firstOrFail();
            if ($row->cancelled_at !== null || $row->ends_on->toDateString() < ServiceSchedule::today()->toDateString()) {
                throw DomainException::conflict('این رزرو دیگر برقرار نیست.', 'ads.closed');
            }
            $row->forceFill(['cancelled_at' => now(), 'cancel_reason' => $reason])->save();
        }, attempts: 3);
    }

    /** حذفِ فضا و لغوِ رزروهای جاری و بعدی‌اش @return int شمارِ لغوشده‌ها */
    public function remove(AdSpace $space): int
    {
        return DB::transaction(function () use ($space): int {
            $row = AdSpace::query()->whereKey($space->id)->whereNull('removed_at')->lockForUpdate()->firstOrFail();
            $row->forceFill(['removed_at' => now()])->save();

            return AdBooking::query()->where('ad_space_id', $row->id)->whereNull('cancelled_at')
                ->whereDate('ends_on', '>=', ServiceSchedule::today()->toDateString())->update(['cancelled_at' => now(), 'cancel_reason' => 'حذفِ فضا']);
        }, attempts: 3);
    }
}
