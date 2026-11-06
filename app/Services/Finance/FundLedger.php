<?php

namespace App\Services\Finance;

use App\Enums\PaymentStatus;
use App\Models\Complex;
use App\Models\Expense;
use App\Models\FundEntry;
use App\Models\Income;
use App\Models\Payment;
use App\Models\Refund;
use App\Support\Jalali;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * دفترِ صندوقِ ساختمان (۱۴/۳؛ سندِ مدیر ۱۳ و ۱۵.۴) — یک تعریف برای داشبورد، صفحه‌ی صندوق، گزارش، PDF و دستیار.
 *
 * ورودی: پرداخت‌های موفقِ ساکنان، درآمدهای ابطال‌نشده؛ خروجی: هزینه‌های تأییدشده و ابطال‌نشده، بازپرداخت‌هایی که مدیر
 * برگردانده؛ به‌علاوه‌ی ردیف‌های دستیِ ثبت‌شده‌ی `fund_entries` (مانده‌ی افتتاحیه، برداشت، اصلاح، برگشت). هر مبلغ از منبعِ
 * خودش و فقط یک بار شمرده می‌شود؛ رسیدِ در انتظار، برداشتِ تأییدنشده و هزینه‌ی مدیرِ فرعیِ در صف هیچ اثری ندارند.
 *
 * مانده‌ی هر روز از جمعِ همه‌ی ردیف‌های تا پایانِ همان روز است، نه از مانده‌ی امروز منهای چیزی (۱۳.۳).
 */
final class FundLedger
{
    /** سقفِ ردیف در یک صورت‌حساب؛ بازه‌ی بلندتر یعنی بازه‌ی کوتاه‌تر */
    public const MAX_LINES = 2000;

    public function balanceAt(Complex $complex, ?CarbonImmutable $day = null): float
    {
        $until = ($day ?? CarbonImmutable::now())->endOfDay();

        return round($this->sum($complex, null, $until), 2);
    }

    /**
     * صورت‌حسابِ یک بازه: مانده‌ی آغاز، ردیف‌ها با مانده‌ی جاری، جمعِ ورودی و خروجی، مانده‌ی پایان.
     *
     * @return array{opening: float, closing: float, totalIn: float, totalOut: float, lines: list<array<string, mixed>>, truncated: bool}
     */
    /**
     * آخرین ورودی و خروجیِ نود روزِ اخیر، برای کارتِ نمای کلی (۱۴/۱۱).
     *
     * @return array{in: array<string, mixed>|null, out: array<string, mixed>|null}
     */
    public function latestMoves(Complex $complex): array
    {
        $today = CarbonImmutable::now();
        $lines = collect($this->lines($complex, $today->subDays(90)->startOfDay(), $today->endOfDay()))
            ->sortBy([['at', 'desc'], ['key', 'desc']]);

        return [
            'in' => $lines->firstWhere('direction', FundEntry::IN),
            'out' => $lines->firstWhere('direction', FundEntry::OUT),
        ];
    }

    public function statement(Complex $complex, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $from = $from->startOfDay();
        $to = $to->endOfDay();
        $opening = round($this->sum($complex, null, $from->subSecond()), 2);

        $lines = collect($this->lines($complex, $from, $to))
            ->sortBy([['at', 'asc'], ['key', 'asc']])->values();
        $truncated = $lines->count() > self::MAX_LINES;

        $running = $opening;
        $in = 0.0;
        $out = 0.0;
        $rows = [];
        foreach ($lines->take(self::MAX_LINES) as $line) {
            $signed = $line['direction'] === FundEntry::IN ? $line['amount'] : -$line['amount'];
            $running = round($running + $signed, 2);
            $line['direction'] === FundEntry::IN ? $in += $line['amount'] : $out += $line['amount'];
            $rows[] = [...$line, 'at' => Jalali::date($line['at']), 'balance' => $running];
        }

        return [
            'opening' => $opening,
            'closing' => round($this->sum($complex, null, $to), 2),
            'totalIn' => round($in, 2),
            'totalOut' => round($out, 2),
            'lines' => $rows,
            'truncated' => $truncated,
        ];
    }

    /** جمعِ علامت‌دارِ همه‌ی منابع در بازه (null یعنی بی کرانه) */
    private function sum(Complex $complex, ?CarbonImmutable $from, CarbonImmutable $to): float
    {
        $id = $complex->id;
        $range = fn ($query, string $column) => $query
            ->when($from !== null, fn ($q) => $q->where(DB::raw($column), '>=', $from))
            ->where(DB::raw($column), '<=', $to);

        $total = fn ($query) => $query->selectRaw('COALESCE(SUM(amount), 0)');

        // یک کوئری با پنج زیرکوئری — مانده در داشبورد هم خوانده می‌شود و بودجه‌ی کوئری‌اش ثابت است
        $row = DB::query()
            ->selectSub($total($range(Payment::withoutGlobalScopes()->where('complex_id', $id)->where('status', PaymentStatus::Success->value), 'COALESCE(paid_at, created_at)')), 'payments')
            ->selectSub($total($range(Income::withoutGlobalScopes()->where('complex_id', $id)->whereNull('voided_at'), 'COALESCE(received_date, created_at)')), 'incomes')
            ->selectSub($total($range(Expense::withoutGlobalScopes()->where('complex_id', $id)->where('approval_status', Expense::APPROVED)->whereNull('voided_at')->whereNull('deleted_at'), 'COALESCE(spend_date, created_at)')), 'expenses')
            ->selectSub($total($range(Refund::withoutGlobalScopes()->where('complex_id', $id)->where('status', Refund::PAID), 'paid_at')), 'refunds')
            ->selectSub($range(FundEntry::withoutGlobalScopes()->where('complex_id', $id)->where('status', FundEntry::POSTED), 'occurred_on')
                ->selectRaw("COALESCE(SUM(CASE WHEN direction = 'in' THEN amount ELSE -amount END), 0)"), 'entries')
            ->first();

        return (float) $row->payments + (float) $row->incomes - (float) $row->expenses - (float) $row->refunds + (float) $row->entries;
    }

    /** @return list<array{key: string, at: CarbonImmutable, direction: string, amount: float, kind: string, label: string, reference: string|null}> */
    private function lines(Complex $complex, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $id = $complex->id;
        $rows = [];
        $push = function (string $key, mixed $at, string $direction, mixed $amount, string $kind, string $label, ?string $reference = null) use (&$rows): void {
            $rows[] = [
                'key' => $key, 'at' => CarbonImmutable::parse($at), 'direction' => $direction,
                'amount' => round((float) $amount, 2), 'kind' => $kind, 'label' => $label, 'reference' => $reference,
            ];
        };
        $between = fn ($query, string $column) => $query->whereBetween(DB::raw($column), [$from, $to]);

        $between(Payment::withoutGlobalScopes()->with('unit:id,unit_number')->where('complex_id', $id)->where('status', PaymentStatus::Success->value), 'COALESCE(paid_at, created_at)')
            ->limit(self::MAX_LINES + 1)->get()
            ->each(fn (Payment $p) => $push('p'.$p->id, $p->paid_at ?? $p->created_at, FundEntry::IN, $p->amount, 'payment', 'پرداختِ واحد '.($p->unit->unit_number ?? '—'), $p->tracking_code));
        $between(Income::withoutGlobalScopes()->where('complex_id', $id)->whereNull('voided_at'), 'COALESCE(received_date, created_at)')
            ->limit(self::MAX_LINES + 1)->get()
            ->each(fn (Income $i) => $push('i'.$i->id, $i->received_date ?? $i->created_at, FundEntry::IN, $i->amount, 'income', 'درآمد: '.$i->title));
        $between(Expense::withoutGlobalScopes()->where('complex_id', $id)->where('approval_status', Expense::APPROVED)->whereNull('voided_at')->whereNull('deleted_at'), 'COALESCE(spend_date, created_at)')
            ->limit(self::MAX_LINES + 1)->get()
            ->each(fn (Expense $e) => $push('e'.$e->id, $e->spend_date ?? $e->created_at, FundEntry::OUT, $e->amount, 'expense', 'هزینه: '.$e->title));
        $between(Refund::withoutGlobalScopes()->where('complex_id', $id)->where('status', Refund::PAID), 'paid_at')
            ->limit(self::MAX_LINES + 1)->get()
            ->each(fn (Refund $r) => $push('r'.$r->id, $r->paid_at, FundEntry::OUT, $r->amount, 'refund', 'بازپرداخت', $r->paid_reference));
        $between(FundEntry::withoutGlobalScopes()->where('complex_id', $id)->where('status', FundEntry::POSTED), 'occurred_on')
            ->limit(self::MAX_LINES + 1)->get()
            ->each(fn (FundEntry $f) => $push('f'.$f->id, $f->occurred_on, $f->direction, $f->amount, $f->kind, $f->kindLabel().': '.$f->reason, $f->reference));

        return $rows;
    }
}
