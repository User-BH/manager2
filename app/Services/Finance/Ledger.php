<?php

namespace App\Services\Finance;

use App\Exceptions\DomainException;
use App\Models\User;
use App\Support\Audit;
use App\Support\Jalali;
use App\Support\SearchTerm;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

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
        // «۱۴۰۵» همه‌ی ماه‌های همان سال است («جزئیات ۴»، بندِ ۴)
        $end = match (true) {
            $period === null => Jalali::currentPeriod(),
            strlen($period) === 4 => $period.'-12',
            default => $period,
        };
        $rows = $this->filtered($book, $filters)->toBase()->selectRaw('COUNT(*) as n, COALESCE(SUM(amount), 0) as total')->first();

        return [
            'count' => (int) ($rows->n ?? 0),
            'total' => (float) ($rows->total ?? 0),
            // کارتِ این دو برداشته شد («جزئیات ۳» و «جزئیات ۴»)؛ کلیدها فقط برای تبی است که با نسخه‌ی قبلی باز مانده
            'previous' => null,
            'collected' => null,
            'types' => $this->byType($book, $this->filtered($book, $filters)),
            'months' => $this->byMonth($book, $this->filtered($book, ['period' => null] + $filters), Jalali::shiftPeriod($end, -11), $end),
        ];
    }

    /**
     * یک ثبت برای یک یا چند روز («جزئیات ۳»، بندِ ۸): هر روز یک ردیف است تا جمعِ هر ماه درست بماند.
     *
     * @param  array{title: string, type: string, type_note: string|null, description: string|null, days: array<string, int>}  $entry
     * @return Collection<int, Model>
     */
    public function add(LedgerBook $book, array $entry, User $by): Collection
    {
        return DB::transaction(function () use ($book, $entry, $by): Collection {
            $group = count($entry['days']) > 1 ? (string) Str::ulid() : null;

            return collect($entry['days'])->map(fn (int $amount, string $date): Model => $this->insert($book, $entry, $date, $amount, $group, $by))->values();
        }, attempts: 3);
    }

    /**
     * همه‌ی روزهای زنده‌ی ثبتی که این ردیف از آن است؛ ویرایش همه را با هم نشان می‌دهد.
     *
     * @return Collection<int, covariant Model>
     */
    public function siblings(LedgerBook $book, int $id, bool $lock = false): Collection
    {
        $row = $book->query()->findOrFail($id);
        $group = $row->getAttribute('group_id');

        return $book->query()->when($group === null, fn (Builder $q) => $q->whereKey($id), fn (Builder $q) => $q->where('group_id', $group))
            ->orderBy($book->dateColumn())->orderBy('id')->when($lock, fn (Builder $q) => $q->lockForUpdate())->get();
    }

    /**
     * ویرایشِ همان ثبت: روزی که مانده عوض می‌شود، روزِ تازه اضافه و روزِ برداشته‌شده با دلیل از جمع‌ها بیرون می‌رود. وقتی فقط
     * تاریخ عوض شده، همان ردیف جابه‌جا می‌شود تا سابقه‌اش بماند.
     *
     * @param  array{title: string, type: string, type_note: string|null, description: string|null, days: array<string, int>}  $entry
     */
    public function edit(LedgerBook $book, int $id, array $entry, User $by): Model
    {
        return DB::transaction(function () use ($book, $id, $entry, $by): Model {
            $rows = $this->siblings($book, $id, lock: true);
            $group = count($entry['days']) > 1 ? ($rows->first()?->getAttribute('group_id') ?? (string) Str::ulid()) : null;
            $free = $rows->keyBy(fn (Model $row): string => CarbonImmutable::parse($row->getAttribute($book->dateColumn()))->toDateString());
            $pairs = [];
            foreach (array_keys($entry['days']) as $date) {
                $pairs[$date] = $free->pull($date);
            }

            $saved = [];
            foreach ($entry['days'] as $date => $amount) {
                $row = $pairs[$date] ?? $free->shift();
                $saved[] = $row === null
                    ? $this->insert($book, $entry, $date, $amount, $group, $by)
                    : $this->rewrite($book, $row, $entry, $date, $amount, $group, $by);
            }
            foreach ($free as $row) {
                $this->void($book, $row, 'این روز در ویرایش برداشته شد', $by);
            }

            return collect($saved)->first(fn (Model $row): bool => $row->getKey() === $id) ?? $saved[0];
        }, attempts: 3);
    }

    public function remove(LedgerBook $book, int $id, string $reason, User $by): void
    {
        DB::transaction(function () use ($book, $id, $reason, $by): void {
            $this->void($book, $book->query()->lockForUpdate()->findOrFail($id), $reason, $by);
        }, attempts: 3);
    }

    private function void(LedgerBook $book, Model $row, string $reason, User $by): void
    {
        $row->forceFill([
            'voided_at' => now(), 'void_reason' => $reason,
            'revisions' => Revisions::append($row->getAttribute('revisions'), $by, ['حذف شد: '.$reason]),
            ...($book->member === null ? ['voided_by' => $by->id] : []),
        ])->save();
        $this->audit($book, $row, 'voided', 'حذف', ['reason' => $reason]);
    }

    /** @param  array{title: string, type: string, type_note: string|null, description: string|null}  $entry */
    private function insert(LedgerBook $book, array $entry, string $date, int $amount, ?string $group, User $by): Model
    {
        $row = $book->blank($by)->forceFill($this->values($book, $entry, $date, $amount, $group));
        $row->save();

        return $row;
    }

    /** @param  array{title: string, type: string, type_note: string|null, description: string|null}  $entry */
    private function rewrite(LedgerBook $book, Model $row, array $entry, string $date, int $amount, ?string $group, User $by): Model
    {
        $before = $this->readable($book, $row);
        $row->forceFill($this->values($book, $entry, $date, $amount, $group));
        $changes = Revisions::diff($before, $this->readable($book, $row));
        if ($changes !== []) {
            $row->forceFill(['revisions' => Revisions::append($row->getAttribute('revisions'), $by, $changes)]);
        }
        $row->save();
        if ($changes !== []) {
            $this->audit($book, $row, 'edited', 'ویرایش', ['changes' => $changes]);
        }

        return $row;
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
            'rangeLabel' => BillReport::rangeLabel($from, $to),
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
        $term = (string) ($filters['q'] ?? '');

        return $book->query($filters['removed'] ?? false)
            ->when($filters['period'] ?? null, fn (Builder $q, string $period) => strlen($period) === 4 ? $q->whereBetween('period', [$period.'-01', $period.'-12']) : $q->where('period', $period))
            ->when($filters['type'] ?? null, fn (Builder $q, string $type) => $q->where($book->typeColumn(), $type))
            ->when($term !== '', fn (Builder $q) => SearchTerm::loose($q, ['title', 'description', 'type_note'], $term));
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
     * @param  array{title: string, type: string, type_note: string|null, description: string|null}  $entry
     * @return array<string, mixed>
     */
    private function values(LedgerBook $book, array $entry, string $date, int $amount, ?string $group): array
    {
        return [
            'title' => $entry['title'],
            'amount' => $amount,
            $book->typeColumn() => $entry['type'],
            'type_note' => $entry['type'] === LedgerBook::OTHER ? $entry['type_note'] : null,
            $book->dateColumn() => $date,
            // ماهِ مالی همیشه از خودِ تاریخ است؛ دو سرچشمه نداریم
            'period' => Jalali::period($date),
            'description' => $entry['description'],
            'group_id' => $group,
        ];
    }

    /** @return array<string, string|null> */
    private function readable(LedgerBook $book, Model $row): array
    {
        $shown = $book->present($row);

        return ['نام' => $shown['title'], 'مبلغ' => Jalali::money($shown['amount']).' '.$book->complex->currencyLabel(), 'دسته' => $shown['typeLabel'], 'تاریخ' => $shown['date'], 'توضیحات' => $shown['description']];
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
