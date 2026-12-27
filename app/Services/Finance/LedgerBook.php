<?php

namespace App\Services\Finance;

use App\Enums\ExpenseType;
use App\Enums\Feature;
use App\Enums\IncomeType;
use App\Enums\ShopExpenseType;
use App\Enums\ShopIncomeType;
use App\Models\Complex;
use App\Models\Expense;
use App\Models\Income;
use App\Models\UnitLedgerEntry;
use App\Models\User;
use App\Support\Jalali;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * یک دفترِ هزینه یا درآمد و مرزِ آن (۱۶/۹): مالِ مجتمع (مدیر) یا مالِ خودِ یک واحد.
 *
 * هر خواندن و نوشتن از `query()` و `blank()` می‌گذرد، پس «مالِ چه کسی» یک بار و همین‌جا نوشته شده. دو دفتر جدولِ جدا دارند:
 * هزینه‌ی واحد به هیچ جمعِ مدیر نمی‌رسد و مدیر به آن دسترسی ندارد.
 */
final readonly class LedgerBook
{
    public const EXPENSES = 'expenses';

    public const INCOMES = 'incomes';

    /** تنها دسته‌ای که نامِ دلخواه می‌گیرد؛ در هر چهار فهرست همین کلید است */
    public const OTHER = 'other';

    private function __construct(public Complex $complex, public string $kind, public ?User $member) {}

    public static function ofComplex(Complex $complex, string $kind): self
    {
        return new self($complex, $kind, null);
    }

    public static function ofMember(Complex $complex, string $kind, User $member): self
    {
        return new self($complex, $kind, $member);
    }

    public function isExpenses(): bool
    {
        return $this->kind === self::EXPENSES;
    }

    public function feature(): Feature
    {
        return $this->isExpenses() ? Feature::Expenses : Feature::Incomes;
    }

    public function title(): string
    {
        return $this->isExpenses() ? 'هزینه‌ها' : 'درآمدها';
    }

    public function dateColumn(): string
    {
        return match (true) {
            $this->member !== null => 'entry_date',
            $this->isExpenses() => 'spend_date',
            default => 'received_date',
        };
    }

    public function typeColumn(): string
    {
        return match (true) {
            $this->member !== null => 'category',
            $this->isExpenses() => 'expense_type',
            default => 'income_type',
        };
    }

    /** @return array<string, string> کلید ← برچسبِ دسته */
    public function types(): array
    {
        $cases = match (true) {
            $this->member !== null => $this->isExpenses() ? ShopExpenseType::cases() : ShopIncomeType::cases(),
            $this->isExpenses() => ExpenseType::cases(),
            default => IncomeType::cases(),
        };

        $labels = [];
        foreach ($cases as $case) {
            $labels[$case->value] = $case->label();
        }

        return $labels;
    }

    /** @return Builder<covariant Model> ردیف‌های زنده، یا حذف‌شده‌ها که فقط سابقه‌اند */
    public function query(bool $removed = false): Builder
    {
        if ($this->member !== null) {
            return UnitLedgerEntry::query()->where('complex_id', $this->complex->id)
                ->where('user_id', $this->member->id)->where('kind', $this->kind)
                ->whereNull('voided_at', not: $removed);
        }

        $query = $this->isExpenses()
            ? ($removed ? Expense::withoutGlobalScope(Expense::APPROVAL_SCOPE) : Expense::query())
            : ($removed ? Income::withoutGlobalScope(Income::ACTIVE_SCOPE) : Income::query());

        return $query->where('complex_id', $this->complex->id)->when($removed, fn ($q) => $q->whereNotNull('voided_at'));
    }

    /** ردیفِ تازه با صاحبش؛ هیچ‌کدام از بدنه‌ی درخواست نمی‌آید */
    public function blank(User $by): Model
    {
        if ($this->member !== null) {
            return (new UnitLedgerEntry)->forceFill(['complex_id' => $this->complex->id, 'user_id' => $this->member->id, 'kind' => $this->kind]);
        }

        $owner = ['complex_id' => $this->complex->id, 'created_by' => $by->id];

        // «مالکانه/مستأجرانه» با تقسیمِ هزینه بازنشسته شد (۱۶/۸)؛ ستون هنوز اجباری است
        return $this->isExpenses() ? (new Expense)->forceFill([...$owner, 'category' => 'owner']) : (new Income)->forceFill($owner);
    }

    /** @return array<string, mixed> */
    public function present(Model $row): array
    {
        $date = $row->getAttribute($this->dateColumn());
        $type = (string) $row->getAttribute($this->typeColumn());

        return [
            'id' => $row->getKey(),
            'title' => $row->getAttribute('title'),
            'amount' => (float) $row->getAttribute('amount'),
            'type' => $type,
            // دسته‌ی دلخواهی که کاربر برای «سایر» نوشته
            'typeLabel' => ($type === self::OTHER ? $row->getAttribute('type_note') : null) ?? $this->types()[$type] ?? 'سایر',
            'typeNote' => $row->getAttribute('type_note'),
            'description' => $row->getAttribute('description'),
            'date' => $date !== null ? Jalali::date($date) : null,
            'dateIso' => $date?->toDateString(),
            'periodLabel' => Jalali::periodLabel((string) $row->getAttribute('period')),
            'revisions' => $row->getAttribute('revisions') ?? [],
            'removeReason' => $row->getAttribute('void_reason'),
        ];
    }
}
