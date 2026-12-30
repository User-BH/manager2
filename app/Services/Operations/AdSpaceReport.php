<?php

namespace App\Services\Operations;

use App\Models\AdBooking;
use App\Models\AdPayment;
use App\Models\AdSpace;
use App\Models\Complex;
use App\Support\Jalali;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * گزارشِ درآمد و عملکردِ فضاهای تبلیغاتی در یک سالِ شمسی («جزئیات ۳»، بندِ ۱۹).
 *
 * «سهمِ قرارداد»: مبلغِ قرارداد به نسبتِ روزهایی که درونِ دوره افتاده؛ قراردادِ لغوشده تا روزِ لغوش حساب می‌شود. «دریافتی» پولِ
 * رسیده در همان دوره است. «اشغال» فقط روزهای گذشته‌ی دوره را می‌شمارد تا ماهِ نیامده آن را پایین نیاورد.
 */
final class AdSpaceReport
{
    /** @return array<string, mixed> */
    public function year(Complex $complex, int $year): array
    {
        $months = array_map(fn (int $m): string => sprintf('%04d-%02d', $year, $m), range(1, 12));
        $ranges = array_map(fn (string $p): array => $this->days($p), $months);
        [$from, $to] = [$ranges[0][0], $ranges[11][1]];

        $spaces = AdSpace::query()->where('complex_id', $complex->id)->orderBy('name')->orderBy('id')->get()->keyBy('id');
        $bookings = AdBooking::query()->where('complex_id', $complex->id)->whereDate('starts_on', '<=', $to)->whereDate('ends_on', '>=', $from)->get()
            ->filter(fn (AdBooking $b) => AdInventory::lastDay($b) >= max($from, $b->starts_on->toDateString()))->values();
        $payments = AdPayment::query()->where('complex_id', $complex->id)->whereNull('voided_at')
            ->whereDate('paid_on', '>=', $from)->whereDate('paid_on', '<=', $to)->with('booking')->get();

        // فضای حذف‌شده فقط وقتی می‌آید که در این سال درآمد یا نمایش داشته
        $seen = $bookings->pluck('ad_space_id')->concat($payments->map(fn (AdPayment $p) => $p->booking?->ad_space_id))->unique();
        $rows = $spaces->filter(fn (AdSpace $s) => $s->removed_at === null || $seen->contains($s->id))
            ->map(fn (AdSpace $s) => $this->space($s, $bookings->where('ad_space_id', $s->id)->values(), $payments->filter(fn (AdPayment $p) => $p->booking?->ad_space_id === $s->id), $from, $to))
            ->sortByDesc('contractedRial')->values();
        $elapsed = (int) $rows->sum('openDays');

        return [
            'year' => $year,
            'totals' => [
                'contractedRial' => (int) $rows->sum('contractedRial'),
                'receivedRial' => (int) $rows->sum('receivedRial'),
                'owedRial' => $this->owed($complex),
                'contracts' => $bookings->count(),
                'occupancy' => $elapsed > 0 ? (int) round($rows->sum('soldDays') * 100 / $elapsed) : null,
                'missedRial' => (int) $rows->sum('missedRial'),
            ],
            'months' => array_map(fn (string $period, array $range): array => [
                'period' => $period,
                'label' => Jalali::periodLabel($period),
                'contractedRial' => (int) $bookings->sum(fn (AdBooking $b) => $this->share($b, $range[0], $range[1])),
                'receivedRial' => (int) $payments->filter(fn (AdPayment $p) => $p->paid_on->toDateString() >= $range[0] && $p->paid_on->toDateString() <= $range[1])->sum('amount_rial'),
            ], $months, $ranges),
            'spaces' => $rows->all(),
            'kinds' => $rows->groupBy('kindLabel')->map(fn (Collection $g, string $label): array => ['label' => $label, 'total' => (int) $g->sum('contractedRial')])
                ->filter(fn (array $k) => $k['total'] > 0)->sortByDesc('total')->values()->all(),
            'brands' => $bookings->groupBy('brand')->map(fn (Collection $g, string $brand): array => [
                'brand' => $brand, 'contracts' => $g->count(), 'contractedRial' => (int) $g->sum(fn (AdBooking $b) => $this->share($b, $from, $to)),
            ])->sortByDesc('contractedRial')->take(10)->values()->all(),
        ];
    }

    /** مانده‌ی همه‌ی قراردادهای لغونشده، بی توجه به سال */
    public function owed(Complex $complex): int
    {
        return (int) AdBooking::query()->where('complex_id', $complex->id)->whereNull('cancelled_at')->whereNotNull('amount_rial')->withPaid()->get()
            ->sum(fn (AdBooking $b) => max(0, $b->amount_rial - $b->paidRial()));
    }

    /**
     * @param  Collection<int, AdBooking>  $bookings
     * @param  Collection<int, AdPayment>  $payments
     * @return array<string, mixed>
     */
    private function space(AdSpace $space, Collection $bookings, Collection $payments, string $from, string $to): array
    {
        $today = ServiceSchedule::today()->toDateString();
        // پیش از ثبتِ فضا چیزی برای فروش نبوده، مگر قراردادی که از قبلش وارد شده
        $open = min($space->created_at?->copy()->setTimezone(Jalali::zone())->toDateString() ?? $from, (string) ($bookings->min(fn (AdBooking $b) => $b->starts_on->toDateString()) ?? '9999-12-31'));
        $closed = $space->removed_at?->copy()->setTimezone(Jalali::zone())->toDateString() ?? $to;
        $sold = $days = 0;
        for ($day = CarbonImmutable::parse(max($from, $open)); $day->toDateString() <= min($to, $closed, $today); $day = $day->addDay()) {
            $days++;
            $sold += min($space->capacity, AdInventory::used($bookings, $day->toDateString()));
        }
        $openDays = $days * $space->capacity;
        $rate = AdTariff::for($space, 1);

        return [
            'id' => $space->id,
            'name' => $space->name,
            'kindLabel' => AdSpace::KINDS[$space->kind] ?? AdSpace::KINDS['other'],
            'removed' => $space->removed_at !== null,
            'contracts' => $bookings->count(),
            'openDays' => $openDays,
            'soldDays' => $sold,
            'occupancy' => $openDays > 0 ? (int) round($sold * 100 / $openDays) : null,
            'contractedRial' => (int) $bookings->sum(fn (AdBooking $b) => $this->share($b, $from, $to)),
            'receivedRial' => (int) $payments->sum('amount_rial'),
            'missedRial' => $rate === null ? 0 : ($openDays - $sold) * $rate,
        ];
    }

    /** سهمِ یک بازه از مبلغِ قرارداد، به نسبتِ روزها */
    private function share(AdBooking $booking, string $from, string $to): int
    {
        $start = max($from, $booking->starts_on->toDateString());
        $end = min($to, AdInventory::lastDay($booking));
        // پولِ رزروِ لغوشده‌ی واحد کامل برمی‌گردد و درآمد نیست
        if ($booking->amount_rial === null || $end < $start || ($booking->ad_reservation_id !== null && $booking->cancelled_at !== null)) {
            return 0;
        }
        $days = fn (string $a, string $b): int => (int) CarbonImmutable::parse($a)->diffInDays(CarbonImmutable::parse($b)) + 1;
        $all = $days($booking->starts_on->toDateString(), $booking->ends_on->toDateString());
        // تا هر مرز گرد می‌شود، نه خودِ ماه: جمعِ ماه‌ها دقیقاً مبلغِ قرارداد می‌ماند
        $until = fn (int $passed): int => (int) round($booking->amount_rial * $passed / $all);
        $before = $start === $booking->starts_on->toDateString() ? 0 : $days($booking->starts_on->toDateString(), $start) - 1;

        return $until($before + $days($start, $end)) - $until($before);
    }

    /** @return array{0: string, 1: string} روزِ اول و آخرِ ماهِ شمسی به میلادی */
    private function days(string $period): array
    {
        return array_map(fn ($at): string => $at->copy()->setTimezone(Jalali::zone())->toDateString(), Jalali::periodRange($period));
    }
}
