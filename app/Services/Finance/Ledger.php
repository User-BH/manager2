<?php

namespace App\Services\Finance;

use App\Enums\PaymentStatus;
use App\Exceptions\DomainException;
use App\Models\Payment;
use App\Models\User;
use App\Support\Audit;
use App\Support\Jalali;
use App\Support\SearchTerm;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * هزینه‌ها و درآمدها (۱۶/۹؛ «تجاری - مدیر»، مالی ۴ و ۵ و «تجاری - واحد»، مالی ۴ و ۵) — یک رفتار برای دفترِ مجتمع و دفترِ
 * واحد: ثبت، ویرایش با تاریخچه، حذف با دلیل (ردیف می‌ماند و از جمع‌ها بیرون می‌رود)، جستجو و جمع‌های نمودار و گزارش.
 */
final class Ledger
{
    public const MAX_ROWS = 5000;

    private const PER_PAGE = 25;

    /**
     * @param  array{period?: string|null, q?: string|null, type?: string|null, removed?: bool}  $filters
     * @return LengthAwarePaginator<int, covariant Model>
     */
    public function page(LedgerBook $book, array $filters): LengthAwarePaginator
    {
        return $this->filtered($book, $filters)->orderByDesc($book->dateColumn())->orderByDesc('id')->paginate(self::PER_PAGE);
    }

    /**
     * جمع‌ها و نمودارها: دسته‌ها برای همین فیلتر، ماه‌ها برای دوازده ماهِ منتهی به ماهِ انتخاب‌شده.
     *
     * @param  array{period?: string|null, q?: string|null, type?: string|null}  $filters
     * @return array<string, mixed>
     */
    public function summary(LedgerBook $book, array $filters): array
    {
        $period = $filters['period'] ?? null;
        $end = $period ?? Jalali::currentPeriod();
        $rows = $this->filtered($book, $filters)->toBase()->selectRaw('COUNT(*) as n, COALESCE(SUM(amount), 0) as total')->first();
        $previous = $period === null ? null : (float) $this->filtered($book, ['period' => Jalali::shiftPeriod($period, -1)] + $filters)->sum('amount');

        return [
            'count' => (int) ($rows->n ?? 0),
            'total' => (float) ($rows->total ?? 0),
            'previous' => $previous,
            // عددِ «درآمد» ِ داشبورد این دریافتی‌ها را هم دارد؛ جدا گفته می‌شود تا دو عدد با هم بخوانند
            'collected' => $book->member === null && ! $book->isExpenses() && $period !== null
                ? (float) Payment::query()->where('complex_id', $book->complex->id)->where('period', $period)->where('status', PaymentStatus::Success)->sum('amount')
                : null,
            'types' => $this->byType($book, $this->filtered($book, $filters)),
            'months' => $this->byMonth($book, $this->filtered($book, ['period' => null] + $filters), Jalali::shiftPeriod($end, -11), $end),
        ];
    }

    /** @param  array{title: string, amount: int|float|string, type: string, date: string, description?: string|null}  $data */
    public function add(LedgerBook $book, array $data, User $by): Model
    {
        $row = $book->blank($by)->forceFill($this->values($book, $data));
        $row->save();

        return $row;
    }

    /** @param  array{title: string, amount: int|float|string, type: string, date: string, description?: string|null}  $data */
    public function edit(LedgerBook $book, int $id, array $data, User $by): Model
    {
        return DB::transaction(function () use ($book, $id, $data, $by): Model {
            $row = $book->query()->lockForUpdate()->findOrFail($id);
            $before = $this->readable($book, $row);
            $row->forceFill($this->values($book, $data));
            $changes = Revisions::diff($before, $this->readable($book, $row));
            if ($changes === []) {
                return $row;
            }

            $row->forceFill(['revisions' => Revisions::append($row->getAttribute('revisions'), $by, $changes)])->save();
            $this->audit($book, $row, 'edited', 'ویرایشِ', ['changes' => $changes]);

            return $row;
        }, attempts: 3);
    }

    public function remove(LedgerBook $book, int $id, string $reason, User $by): void
    {
        DB::transaction(function () use ($book, $id, $reason, $by): void {
            $row = $book->query()->lockForUpdate()->findOrFail($id);
            $row->forceFill([
                'voided_at' => now(), 'void_reason' => $reason,
                'revisions' => Revisions::append($row->getAttribute('revisions'), $by, ['حذف شد: '.$reason]),
                ...($book->member === null ? ['voided_by' => $by->id] : []),
            ])->save();
            $this->audit($book, $row, 'voided', 'حذفِ', ['reason' => $reason]);
        }, attempts: 3);
    }

    /**
     * گزارشِ چند ماه: صفحه، PDF و Excel همه همین را نشان می‌دهند.
     *
     * @return array<string, mixed>
     */
    public function report(LedgerBook $book, string $from, string $to): array
    {
        if ($from > $to || BillReport::months($from, $to) > BillReport::MAX_MONTHS) {
            throw DomainException::invalid('بازه‌ی گزارش نامعتبر یا بیش از دو سال است.', 'report.range', ['from' => ['بازه را کوتاه‌تر کنید.']]);
        }

        $query = fn (): Builder => $book->query()->whereBetween('period', [$from, $to]);
        $max = (int) config('app.bills_max_rows', self::MAX_ROWS);
        $rows = $query()->orderByDesc($book->dateColumn())->orderByDesc('id')->limit($max + 1)->get();
        $total = (float) $query()->sum('amount');

        return [
            'title' => $book->title(),
            'rangeLabel' => $from === $to ? Jalali::periodLabel($from) : Jalali::periodLabel($from).' تا '.Jalali::periodLabel($to),
            'currency' => $book->complex->currencyLabel(),
            'count' => $query()->count(),
            'total' => $total,
            'average' => round($total / BillReport::months($from, $to)),
            'types' => $this->byType($book, $query()),
            'months' => $this->byMonth($book, $query(), $from, $to),
            'rows' => array_values($rows->take($max)->map(fn (Model $row): array => $book->present($row))->all()),
            'truncated' => $rows->count() > $max,
        ];
    }

    /**
     * @param  array{period?: string|null, q?: string|null, type?: string|null, removed?: bool}  $filters
     * @return Builder<covariant Model>
     */
    private function filtered(LedgerBook $book, array $filters): Builder
    {
        $term = SearchTerm::normalize((string) ($filters['q'] ?? ''));

        return $book->query($filters['removed'] ?? false)
            ->when($filters['period'] ?? null, fn (Builder $q, string $period) => $q->where('period', $period))
            ->when($filters['type'] ?? null, fn (Builder $q, string $type) => $q->where($book->typeColumn(), $type))
            ->when($term !== '', fn (Builder $q) => $q->where(fn (Builder $w) => $w->where('title', 'like', "%{$term}%")->orWhere('description', 'like', "%{$term}%")));
    }

    /**
     * @param  Builder<covariant Model>  $query
     * @return list<array{key: string, label: string, total: float, count: int}> بیشترین اول
     */
    private function byType(LedgerBook $book, Builder $query): array
    {
        $column = $book->typeColumn();
        $labels = $book->types();

        return array_values($query->toBase()->groupBy($column)->selectRaw("{$column} as type, SUM(amount) as total, COUNT(*) as n")->get()
            ->map(fn (object $r): array => ['key' => (string) $r->type, 'label' => $labels[(string) $r->type] ?? 'سایر', 'total' => (float) $r->total, 'count' => (int) $r->n])
            ->sortByDesc('total')->all());
    }

    /**
     * @param  Builder<covariant Model>  $query
     * @return list<array{period: string, label: string, total: float}> ماهِ بی‌ردیف هم با صفر می‌آید
     */
    private function byMonth(LedgerBook $book, Builder $query, string $from, string $to): array
    {
        $totals = $query->toBase()->whereBetween('period', [$from, $to])->groupBy('period')->selectRaw('period, SUM(amount) as total')->pluck('total', 'period');
        $months = [];
        for ($period = $from; $period <= $to; $period = Jalali::shiftPeriod($period, 1)) {
            $months[] = ['period' => $period, 'label' => Jalali::periodLabel($period), 'total' => (float) ($totals[$period] ?? 0)];
        }

        return $months;
    }

    /**
     * @param  array{title: string, amount: int|float|string, type: string, date: string, description?: string|null}  $data
     * @return array<string, mixed>
     */
    private function values(LedgerBook $book, array $data): array
    {
        $date = CarbonImmutable::parse($data['date'], Jalali::zone());

        return [
            'title' => $data['title'],
            'amount' => (int) $data['amount'],
            $book->typeColumn() => $data['type'],
            $book->dateColumn() => $date->toDateString(),
            // ماهِ مالی همیشه از خودِ تاریخ است؛ دو سرچشمه نداریم
            'period' => Jalali::period($date->toDateString()),
            'description' => $data['description'] ?? null,
        ];
    }

    /** @return array<string, string|null> */
    private function readable(LedgerBook $book, Model $row): array
    {
        $shown = $book->present($row);

        return ['نام' => $shown['title'], 'مبلغ' => Jalali::money($shown['amount']), 'دسته' => $shown['typeLabel'], 'تاریخ' => $shown['date'], 'توضیحات' => $shown['description']];
    }

    /**
     * فقط دفترِ مجتمع: لاگِ مجتمع را مدیر می‌بیند و هزینه‌ی واحد به آن مربوط نیست.
     *
     * @param  array<string, mixed>  $properties
     */
    private function audit(LedgerBook $book, Model $row, string $action, string $verb, array $properties): void
    {
        if ($book->member === null) {
            [$slug, $label] = $book->isExpenses() ? ['expense', 'هزینه'] : ['income', 'درآمد'];
            Audit::log("{$slug}.{$action}", "{$verb} {$label}", $row, ['amount' => (float) $row->getAttribute('amount')] + $properties);
        }
    }
}
