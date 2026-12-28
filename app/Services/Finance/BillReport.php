<?php

namespace App\Services\Finance;

use App\Enums\BillStatus;
use App\Enums\PaymentStatus;
use App\Exceptions\DomainException;
use App\Models\Bill;
use App\Models\BillBatch;
use App\Models\Complex;
use App\Models\Payment;
use App\Models\User;
use App\Support\Jalali;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * گزارشِ قبوض (۱۶/۸؛ سندِ «مدیر»، مالی ۳ و «واحد»، گزارشات): برای تک‌تکِ قبض‌ها سهمِ هر واحد، وضعیت و زمانِ پرداخت، با
 * جمع‌ها و نمودارها. صفحه، PDF، Excel و چاپ همه همین خروجی را نشان می‌دهند.
 *
 * با `$resident` فقط صورت‌حساب‌های خودِ او (`Bill::billedTo`)؛ بی آن همه‌ی مجتمعِ فعال. قبضِ حذف‌شده در گزارش نیست.
 *
 * @phpstan-type Bar array{label: string, total: float, paid: float}
 */
final class BillReport
{
    public const MAX_ROWS = 5000;

    public const MAX_MONTHS = 24;

    public const COLUMNS = ['قبض', 'ماه', 'واحد', 'پرداخت‌کننده', 'سهم', 'جریمه', 'مبلغ', 'پرداخت‌شده', 'مانده', 'وضعیت', 'زمان پرداخت', 'نوع پرداخت'];

    /**
     * @param  array{from: string, to: string, state?: string|null, kind?: string|null}  $filters
     * @return array{title: string, rangeLabel: string, currency: string, totals: array<string, float|int>, statuses: list<array{key: string, label: string, count: int, amount: float}>, units: list<Bar>, months: list<Bar>, bills: list<Bar>, rows: list<array<string, mixed>>, truncated: bool}
     */
    public function build(Complex $complex, array $filters, ?User $resident = null): array
    {
        ['from' => $from, 'to' => $to] = $filters;
        $kind = $filters['kind'] ?? BillBatch::BILL;
        $query = fn (): Builder => $this->query($filters, $resident);

        $max = (int) config('app.bills_max_rows', self::MAX_ROWS);
        $bills = $query()->with(['unit', 'batch'])
            ->join('units', 'units.id', '=', 'bills.unit_id')->select('bills.*')
            ->orderByDesc('bills.period')->orderBy('bills.batch_id')->orderByRaw('units.unit_number + 0, length(units.unit_number), units.unit_number')->orderBy('bills.id')
            ->limit($max + 1)->get()->toBase();
        $truncated = $bills->count() > $max;
        $bills = $bills->take($max);

        // جمع‌ها از خودِ دیتابیس، تا بریده‌شدنِ ردیف‌ها عددِ کل را کم نکند
        $sums = $query()->toBase()->selectRaw('COUNT(*) as n, COALESCE(SUM(bills.total_amount), 0) as billed, COALESCE(SUM(bills.paid_amount), 0) as paid, COALESCE(SUM(bills.penalty_amount), 0) as penalty')->first();
        $statuses = $query()->toBase()->groupBy('bills.status')->selectRaw('bills.status as status, COUNT(*) as n, SUM(bills.total_amount) as amount')->get();

        $people = self::payers($bills);
        $payments = $this->lastPayments($bills->pluck('id'));

        return [
            'title' => match (true) {
                $resident !== null => 'صورت‌حساب‌ها',
                $kind === BillBatch::RENT => 'اجاره‌بها',
                default => 'قبوض و شارژ',
            },
            'rangeLabel' => self::rangeLabel($from, $to),
            'currency' => $complex->currencyLabel(),
            'totals' => [
                'count' => (int) ($sums->n ?? 0),
                'billed' => (float) ($sums->billed ?? 0),
                'paid' => (float) ($sums->paid ?? 0),
                'remaining' => round((float) ($sums->billed ?? 0) - (float) ($sums->paid ?? 0), 2),
                'penalty' => (float) ($sums->penalty ?? 0),
            ],
            'statuses' => $statuses->map(fn (object $s) => [
                'key' => (string) $s->status, 'label' => BillStatus::from($s->status)->label(), 'count' => (int) $s->n, 'amount' => (float) $s->amount,
            ])->sortByDesc('amount')->values()->all(),
            'units' => $this->bars($bills, fn (Bill $b) => 'واحد '.$b->unit?->unit_number),
            'months' => array_reverse($this->bars($bills, fn (Bill $b) => Jalali::periodLabel($b->period))),
            'bills' => $this->bars($bills, fn (Bill $b) => $b->name().' — '.Jalali::periodLabel($b->period)),
            'rows' => $bills->map(function (Bill $b) use ($people, $payments): array {
                $payment = $payments[$b->id] ?? null;

                return [
                    'id' => $b->id,
                    'name' => $b->name(),
                    'period' => Jalali::periodLabel($b->period),
                    'unit' => (string) $b->unit?->unit_number,
                    'payer' => $people[$b->owner_payer_id ?? $b->tenant_payer_id] ?? null,
                    'base' => (float) $b->total_amount - (float) $b->penalty_amount,
                    'penalty' => (float) $b->penalty_amount,
                    'total' => (float) $b->total_amount,
                    'paid' => (float) $b->paid_amount,
                    'remaining' => $b->remaining(),
                    'status' => $b->status->label(),
                    'paidAt' => $payment?->paid_at ? Jalali::dateTime($payment->paid_at) : null,
                    'method' => $payment?->method?->label(),
                ];
            })->values()->all(),
            'truncated' => $truncated,
        ];
    }

    /**
     * قبض‌های بازه و فیلترِ گزارش؛ «فاکتورِ همه‌ی واحدها» هم همین‌ها را می‌سازد تا با عددهای صفحه یکی باشد.
     *
     * @param  array{from: string, to: string, state?: string|null, kind?: string|null}  $filters
     * @return Builder<Bill>
     */
    public function query(array $filters, ?User $resident = null): Builder
    {
        ['from' => $from, 'to' => $to] = $filters;
        if ($from > $to || self::months($from, $to) > self::MAX_MONTHS) {
            throw DomainException::invalid('بازه‌ی گزارش نامعتبر یا بیش از دو سال است.', 'report.range', ['from' => ['بازه را کوتاه‌تر کنید.']]);
        }

        $kind = $filters['kind'] ?? BillBatch::BILL;

        return Bill::query()
            ->when($resident !== null, fn (Builder $q) => $q->billedTo($resident, includePast: true))
            ->where('bills.status', '!=', BillStatus::Void->value)
            ->whereBetween('bills.period', [$from, $to])
            // صورت‌حسابِ واحد اجاره و قبض را با هم دارد؛ گزارشِ مدیر جدا
            ->when($resident === null, fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->whereHas('batch', fn (Builder $b) => $b->where('kind', $kind))
                ->when($kind === BillBatch::BILL, fn (Builder $x) => $x->orWhereNull('bills.batch_id'))))
            ->when(($filters['state'] ?? null) === 'paid', fn (Builder $q) => $q->where('bills.status', BillStatus::Paid->value))
            ->when(($filters['state'] ?? null) === 'unpaid', fn (Builder $q) => $q->where('bills.status', '!=', BillStatus::Paid->value));
    }

    public static function rangeLabel(string $from, string $to): string
    {
        return $from === $to ? Jalali::periodLabel($from) : Jalali::periodLabel($from).' تا '.Jalali::periodLabel($to);
    }

    /**
     * همان ردیف‌ها به شکلِ جدولِ PDF و Excel، هم‌ترتیبِ `COLUMNS`.
     *
     * @param  array{rows: list<array<string, mixed>>}  $report
     * @return list<list<string|float|null>>
     */
    public static function table(array $report): array
    {
        return array_map(fn (array $r) => [
            $r['name'], $r['period'], $r['unit'], $r['payer'], $r['base'], $r['penalty'], $r['total'], $r['paid'], $r['remaining'], $r['status'], $r['paidAt'], $r['method'],
        ], $report['rows']);
    }

    /**
     * نامِ پرداخت‌کننده‌ها — شاید دیگر عضوِ مجتمع نباشند.
     *
     * @param  Collection<int, Bill>  $bills
     * @return Collection<int, string>
     */
    public static function payers(Collection $bills): Collection
    {
        return User::withoutGlobalScopes()->whereIn('id', $bills->map(fn (Bill $b) => $b->owner_payer_id ?? $b->tenant_payer_id)->filter()->unique())->pluck('name', 'id');
    }

    /** رنگِ هر وضعیت در نمودارِ فایل‌ها؛ همان معنای رنگ‌های صفحه */
    public const STATUS_COLORS = ['paid' => '#12936f', 'partial' => '#d97706', 'pending' => '#2563eb', 'unpaid' => '#dc2626'];

    /**
     * سهمِ هر وضعیت از مبلغِ کل، برای نمودارِ دایره‌ای.
     *
     * @param  array{statuses: list<array{key: string, label: string, count: int, amount: float}>, totals: array<string, float|int>}  $report
     * @return list<array{label: string, total: float, color: string, percent: int, count: int}>
     */
    public static function statusSlices(array $report): array
    {
        $sum = max(1, (float) $report['totals']['billed']);

        return array_map(fn (array $s): array => [
            'label' => $s['label'], 'total' => $s['amount'], 'color' => self::STATUS_COLORS[$s['key']] ?? '#64748b',
            'percent' => (int) round($s['amount'] / $sum * 100), 'count' => $s['count'],
        ], $report['statuses']);
    }

    public static function months(string $from, string $to): int
    {
        [$fy, $fm] = array_map('intval', explode('-', $from));
        [$ty, $tm] = array_map('intval', explode('-', $to));

        return ($ty * 12 + $tm) - ($fy * 12 + $fm) + 1;
    }

    /**
     * @param  Collection<int, Bill>  $bills
     * @param  callable(Bill): string  $label
     * @return list<Bar>
     */
    private function bars(Collection $bills, callable $label): array
    {
        return array_values($bills->groupBy($label)->map(fn (Collection $group, string $name) => [
            'label' => $name,
            'total' => round((float) $group->sum('total_amount'), 2),
            'paid' => round((float) $group->sum('paid_amount'), 2),
        ])->all());
    }

    /**
     * آخرین پرداختِ موفقِ هر قبض — «زمانِ پرداخت» و «نوعِ پرداخت» از همان.
     *
     * @param  Collection<int, int>  $billIds
     * @return array<int, Payment>
     */
    private function lastPayments(Collection $billIds): array
    {
        $payments = [];
        foreach ($billIds->chunk(500) as $chunk) {
            Payment::query()->where('payments.status', PaymentStatus::Success->value)
                ->join('payment_allocations', 'payment_allocations.payment_id', '=', 'payments.id')
                ->whereIn('payment_allocations.bill_id', $chunk)->orderBy('payments.id')
                ->get(['payments.*', 'payment_allocations.bill_id as allocated_bill_id'])
                ->each(function (Payment $p) use (&$payments): void {
                    $payments[(int) $p->getAttribute('allocated_bill_id')] = $p;
                });
        }

        return $payments;
    }
}
