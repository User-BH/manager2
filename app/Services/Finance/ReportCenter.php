<?php

namespace App\Services\Finance;

use App\Enums\BillStatus;
use App\Enums\ExpenseCategory;
use App\Enums\ExpenseType;
use App\Enums\IncomeType;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Exceptions\DomainException;
use App\Models\Bill;
use App\Models\Complex;
use App\Models\Expense;
use App\Models\Income;
use App\Models\Payment;
use App\Support\Jalali;
use Carbon\CarbonImmutable;

/**
 * مرکزِ گزارش (۱۴/۳؛ سندِ مدیر ۱۷) — یک منبع برای جدولِ صفحه، PDF و Excel: هر سه همان ردیف‌ها، همان فیلترها و همان جمع‌ها
 * را نشان می‌دهند (۱۷.۳ و ۱۷.۴). فیلترها در سرور و همه با دامنه‌ی مجتمعِ فعال (مدل‌ها `BelongsToComplex` دارند).
 *
 * بازه حداکثر دو سال و ردیف حداکثر `MAX_ROWS` (۱۷.۴: «محدودیتِ حجم و بازه»)؛ بیش از آن «بریده» اعلام می‌شود، نه بی‌صدا.
 */
final class ReportCenter
{
    public const TYPES = [
        'expenses' => 'هزینه‌ها',
        'incomes' => 'درآمدها',
        'fund' => 'صندوقِ ساختمان',
        'payments' => 'پرداخت‌ها',
        'debts' => 'بدهی‌ها',
    ];

    public const MAX_ROWS = 5000;

    public const MAX_DAYS = 731;

    public function __construct(private readonly FundLedger $ledger) {}

    /**
     * @param  array{type: string, from: CarbonImmutable, to: CarbonImmutable, kind?: string|null}  $filters
     * @return array{type: string, title: string, columns: list<string>, rows: list<list<string|float|int|null>>, totals: array<string, float>, truncated: bool}
     */
    public function build(Complex $complex, array $filters): array
    {
        $from = $filters['from']->startOfDay();
        $to = $filters['to']->endOfDay();
        if ($from->gt($to) || $from->diffInDays($to) > self::MAX_DAYS) {
            throw DomainException::invalid('بازه‌ی گزارش نامعتبر یا بیش از دو سال است.', 'report.range', ['from' => ['بازه را کوتاه‌تر کنید.']]);
        }
        $kind = $filters['kind'] ?? null;

        $report = match ($filters['type']) {
            'expenses' => $this->expenses($from, $to, $kind),
            'incomes' => $this->incomes($from, $to, $kind),
            'fund' => $this->fund($complex, $from, $to),
            'payments' => $this->payments($from, $to),
            'debts' => $this->debts($to),
            default => throw DomainException::invalid('نوعِ گزارش نامعتبر است.', 'report.type'),
        };

        return ['type' => $filters['type'], 'title' => self::TYPES[$filters['type']], ...$report];
    }

    /** @return array{columns: list<string>, rows: list<list<mixed>>, totals: array<string, float>, truncated: bool} */
    private function expenses(CarbonImmutable $from, CarbonImmutable $to, ?string $kind): array
    {
        $rows = Expense::query()->whereBetween('spend_date', [$from, $to])
            ->when($kind, fn ($q) => $q->where('expense_type', $kind))
            ->orderBy('spend_date')->orderBy('id')->limit(self::MAX_ROWS + 1)->get();

        return $this->shape(['تاریخ', 'عنوان', 'نوع', 'دسته', 'مبلغ'], $rows->map(fn (Expense $e) => [
            $e->spend_date ? Jalali::date($e->spend_date) : null, $e->title,
            ExpenseType::tryFrom((string) $e->expense_type)?->label(), $e->getRawOriginal('category') === ExpenseCategory::Owner->value ? 'مالکانه' : 'مستأجرانه', (float) $e->amount,
        ])->all(), 4);
    }

    /** @return array{columns: list<string>, rows: list<list<mixed>>, totals: array<string, float>, truncated: bool} */
    private function incomes(CarbonImmutable $from, CarbonImmutable $to, ?string $kind): array
    {
        $rows = Income::query()->whereBetween('received_date', [$from, $to])
            ->when($kind, fn ($q) => $q->where('income_type', $kind))
            ->orderBy('received_date')->orderBy('id')->limit(self::MAX_ROWS + 1)->get();

        return $this->shape(['تاریخ', 'عنوان', 'نوع', 'منبع', 'مبلغ'], $rows->map(fn (Income $i) => [
            $i->received_date ? Jalali::date($i->received_date) : null, $i->title,
            IncomeType::tryFrom((string) $i->income_type)?->label(), $i->source, (float) $i->amount,
        ])->all(), 4);
    }

    /** @return array{columns: list<string>, rows: list<list<mixed>>, totals: array<string, float>, truncated: bool} */
    private function fund(Complex $complex, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $statement = $this->ledger->statement($complex, $from, $to);

        return [
            'columns' => ['تاریخ', 'شرح', 'ورودی', 'خروجی', 'مانده'],
            'rows' => array_map(fn (array $l) => [
                $l['at'], $l['label'], $l['direction'] === 'in' ? $l['amount'] : null, $l['direction'] === 'out' ? $l['amount'] : null, $l['balance'],
            ], $statement['lines']),
            'totals' => ['opening' => $statement['opening'], 'in' => $statement['totalIn'], 'out' => $statement['totalOut'], 'closing' => $statement['closing']],
            'truncated' => $statement['truncated'],
        ];
    }

    /** @return array{columns: list<string>, rows: list<list<mixed>>, totals: array<string, float>, truncated: bool} */
    private function payments(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $rows = Payment::query()->with('unit:id,unit_number')->where('status', PaymentStatus::Success->value)
            ->whereBetween('paid_at', [$from, $to])->orderBy('paid_at')->orderBy('id')->limit(self::MAX_ROWS + 1)->get();

        return $this->shape(['تاریخ', 'واحد', 'دوره', 'روش', 'کدِ پیگیری', 'مبلغ'], $rows->map(fn (Payment $p) => [
            $p->paid_at ? Jalali::date($p->paid_at) : null, $p->unit?->unit_number, $p->period ? Jalali::periodLabel($p->period) : null,
            PaymentMethod::tryFrom((string) $p->getRawOriginal('method'))?->label(), $p->tracking_code, (float) $p->amount,
        ])->all(), 5);
    }

    /** @return array{columns: list<string>, rows: list<list<mixed>>, totals: array<string, float>, truncated: bool} */
    private function debts(CarbonImmutable $asOf): array
    {
        $rows = Bill::query()->with('unit:id,unit_number')->whereIn('status', [BillStatus::Unpaid->value, BillStatus::Partial->value])
            ->orderBy('due_date')->orderBy('id')->limit(self::MAX_ROWS + 1)->get();

        return $this->shape(['واحد', 'دوره', 'سررسید', 'روزِ تأخیر', 'مسئولِ پرداخت', 'مانده'], $rows->map(fn (Bill $b) => [
            $b->unit?->unit_number, Jalali::periodLabel($b->period), $b->due_date ? Jalali::date($b->due_date) : null,
            $b->due_date && $b->due_date->lt($asOf) ? (int) $b->due_date->diffInDays($asOf) : 0,
            $b->responsibleLabel(), $b->remaining(),
        ])->all(), 5);
    }

    /**
     * @param  list<string>  $columns
     * @param  list<list<mixed>>  $rows
     * @return array{columns: list<string>, rows: list<list<mixed>>, totals: array<string, float>, truncated: bool}
     */
    private function shape(array $columns, array $rows, int $amountColumn): array
    {
        $truncated = count($rows) > self::MAX_ROWS;
        $rows = array_slice($rows, 0, self::MAX_ROWS);

        return [
            'columns' => $columns,
            'rows' => $rows,
            'totals' => ['total' => round(array_sum(array_map(fn (array $r) => (float) ($r[$amountColumn] ?? 0), $rows)), 2), 'count' => (float) count($rows)],
            'truncated' => $truncated,
        ];
    }
}
