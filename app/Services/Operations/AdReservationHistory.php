<?php

namespace App\Services\Operations;

use App\Models\AdOrder;
use App\Models\AdReservation;
use App\Models\AdSpace;
use App\Models\Complex;
use App\Models\User;
use App\Support\Information\UnitNumber;
use App\Support\Jalali;
use App\Support\SearchTerm;
use Illuminate\Database\Eloquent\Builder;

/** «تاریخچه» ِ رزرو و خریدِ جای تبلیغ؛ چیزی از آن پاک نمی‌شود و فضای حذف‌شده هم در آن می‌ماند («جزئیات ۴»، بندِ ۱۰) */
final class AdReservationHistory
{
    private const PER_PAGE = 20;

    /**
     * @param  array{q?: string|null, space?: int|null, status?: string|null, method?: string|null, period?: string|null}  $filters
     * @param  User|null  $owner  خودِ واحد؛ تهی یعنی مدیر و همه‌ی واحدها
     * @return array<string, mixed>
     */
    public function page(Complex $complex, array $filters, string $filesBase, ?User $owner = null): array
    {
        $scope = fn (): Builder => AdReservation::query()->where('complex_id', $complex->id)->when($owner, fn (Builder $q, User $u) => $q->where('user_id', $u->id));
        $query = $this->filtered($scope(), $filters);
        $paid = AdOrder::query()->whereIn('ad_reservation_id', (clone $query)->select('id'))->where('status', AdOrder::SUCCESS)
            ->when($filters['method'] ?? null, fn (Builder $q, string $m) => $q->where('method', $m));
        $page = $query->with(['space', 'unit', 'user', 'orders'])->orderByDesc('id')->paginate(self::PER_PAGE);

        return [
            'data' => AdReservationPresenter::list($complex, $page->getCollection(), $filesBase),
            'meta' => ['currentPage' => $page->currentPage(), 'lastPage' => $page->lastPage(), 'total' => $page->total()],
            'summary' => [
                'paidRial' => (int) (clone $paid)->where(fn (Builder $q) => $q->whereNull('refund_state')->orWhere('refund_state', AdOrder::REFUND_DUE))->sum('amount_rial'),
                'refundDueRial' => (int) (clone $paid)->where('refund_state', AdOrder::REFUND_DUE)->sum('amount_rial'),
            ],
            'spaces' => AdSpace::query()->where('complex_id', $complex->id)->whereIn('id', $scope()->select('ad_space_id'))->orderBy('name')->get(['id', 'name', 'removed_at'])
                ->map(fn (AdSpace $s): array => ['value' => $s->id, 'label' => $s->name.($s->removed_at === null ? '' : ' (حذف‌شده)')])->values(),
        ];
    }

    /**
     * @param  Builder<AdReservation>  $query
     * @param  array{q?: string|null, space?: int|null, status?: string|null, method?: string|null, period?: string|null}  $filters
     * @return Builder<AdReservation>
     */
    private function filtered(Builder $query, array $filters): Builder
    {
        $today = ServiceSchedule::today()->toDateString();
        match ($filters['status'] ?? null) {
            'active' => $query->where('status', AdReservation::CONFIRMED)->whereDate('ends_on', '>=', $today),
            'ended' => $query->where('status', AdReservation::CONFIRMED)->whereDate('ends_on', '<', $today),
            'waiting' => $query->occupying()->whereIn('status', [AdReservation::HELD, AdReservation::CHECKING, AdReservation::REVIEW]),
            'closed' => $query->whereIn('status', [AdReservation::REJECTED, AdReservation::CANCELLED]),
            'released' => $query->where(fn (Builder $q) => $q->where('status', AdReservation::RELEASED)
                ->orWhere(fn (Builder $q) => $q->where('status', AdReservation::HELD)->where('held_until', '<=', now()))),
            'refund' => $query->whereHas('orders', fn (Builder $q) => $q->whereNotNull('refund_state')),
            // انتخابی که بی هیچ پرداختی رها شد رزرو یا خرید نیست؛ در «رهاشده‌ها» دیده می‌شود
            default => $query->where(fn (Builder $q) => $q->whereNot('status', AdReservation::RELEASED)->orWhereHas('orders')),
        };

        return $query
            ->when($filters['space'] ?? null, fn (Builder $q, int $id) => $q->where('ad_space_id', $id))
            ->when($filters['method'] ?? null, fn (Builder $q, string $method) => $q->whereHas('orders', fn (Builder $o) => $o->where('method', $method)))
            ->when($filters['period'] ?? null, function (Builder $q, string $period): void {
                [$from] = Jalali::periodRange(strlen($period) === 4 ? $period.'-01' : $period);
                [, $to] = Jalali::periodRange(strlen($period) === 4 ? $period.'-12' : $period);
                $q->whereBetween('created_at', [$from, $to]);
            })
            ->when(trim((string) ($filters['q'] ?? '')), function (Builder $q, string $term): void {
                $parsed = SearchTerm::parse($term);
                $q->where(function (Builder $group) use ($term, $parsed): void {
                    if ($parsed->unit !== null) {
                        $group->whereHas('unit', fn (Builder $u) => $u->whereRaw(SearchTerm::unitSql('unit_number').' = ?', [UnitNumber::key($parsed->unit)]));
                    }
                    // «واحد ۴» یعنی همان واحد، نه هر متنی که ۴ دارد
                    if ($parsed->exactUnit) {
                        return;
                    }
                    $group->orWhere(fn (Builder $any) => SearchTerm::loose($group, ['title', 'note', 'space' => ['name', 'code', 'location'], 'user' => ['name', 'phone'], 'orders' => ['tracking_code', 'description']], $term));
                });
            });
    }
}
