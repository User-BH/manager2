<?php

namespace App\Models;

use App\Enums\BillStatus;
use App\Enums\BillType;
use App\Enums\SplitMethod;
use App\Models\Concerns\BelongsToComplex;
use App\Models\Concerns\NeverDeleted;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * قبضی که مدیر صادر می‌کند (۱۶/۸؛ سندِ «مدیر»، مالی ۱): نوع، مبلغِ کل، روشِ تقسیم، مهلت، جریمه و پرداخت‌کننده. سهمِ هر
 * واحد یک ردیفِ `Bill` است.
 *
 * فقط `BillIssuer` می‌نویسدش. حذفِ مدیر یعنی ابطالِ همه‌ی سهم‌ها با سابقه، نه پاک‌شدنِ ردیف (`NeverDeleted`).
 *
 * @property int $id
 * @property int $complex_id
 * @property string $kind
 * @property BillType $type
 * @property string|null $title
 * @property string|null $description
 * @property string $period
 * @property string $total_amount
 * @property SplitMethod $split_method
 * @property array<string, mixed>|null $split_config
 * @property bool $all_units
 * @property string $payer
 * @property CarbonInterface $due_date
 * @property string|null $penalty_type
 * @property string $penalty_value
 * @property CarbonInterface $issued_at
 * @property int|null $created_by
 * @property CarbonInterface|null $voided_at
 * @property int|null $voided_by
 * @property string|null $void_reason
 */
class BillBatch extends Model
{
    use BelongsToComplex, NeverDeleted;

    public const BILL = 'bill';

    public const RENT = 'rent';

    public const OWNER = 'owner';

    public const TENANT = 'tenant';

    /** مالک، و اگر واحد مالک نداشت مستأجر («جزئیات ۲»، بندِ ۱۴). روی خودِ سهم (`bills.payer`) همیشه مالک یا مستأجر می‌نشیند. */
    public const OWNER_FIRST = 'owner_first';

    public const TENANT_FIRST = 'tenant_first';

    /** @var array<string, string> */
    public const PAYERS = [
        self::TENANT => 'مستأجر',
        self::OWNER => 'مالک',
        self::OWNER_FIRST => 'مالک؛ اگر واحد مالک نداشت، مستأجر',
        self::TENANT_FIRST => 'مستأجر؛ اگر واحد مستأجر نداشت، مالک',
    ];

    /** @var array<string, string> */
    public const PENALTIES = [
        'fixed' => 'مبلغ ثابت',
        'percent' => 'درصدی از مانده',
        'percent_per_day' => 'درصد روزانه',
    ];

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'type' => BillType::class,
            'total_amount' => 'decimal:2',
            'split_method' => SplitMethod::class,
            'split_config' => 'array',
            'all_units' => 'boolean',
            'due_date' => 'date',
            'penalty_value' => 'decimal:2',
            'issued_at' => 'datetime',
            'voided_at' => 'datetime',
        ];
    }

    /** نامی که روی کارت و صورت‌حساب دیده می‌شود: نامِ نوشته‌شده، وگرنه نوعِ قبض */
    public function name(): string
    {
        return $this->title !== null && $this->title !== '' ? $this->title : $this->type->label();
    }

    public static function payerLabel(string $payer): string
    {
        return self::PAYERS[$payer] ?? self::PAYERS[self::TENANT];
    }

    /** @return list<array{value: string, label: string}> */
    public static function payerOptions(): array
    {
        return array_map(fn (string $value, string $label) => compact('value', 'label'), array_keys(self::PAYERS), array_values(self::PAYERS));
    }

    /** @return list<array{value: string, label: string}> گزینه‌های فرم */
    public static function penaltyOptions(): array
    {
        return array_map(fn (string $value, string $label) => compact('value', 'label'), array_keys(self::PENALTIES), array_values(self::PENALTIES));
    }

    public function penaltyLabel(string $currency): ?string
    {
        $value = rtrim(rtrim(number_format((float) $this->penalty_value, 2), '0'), '.');

        return match ($this->penalty_type) {
            'fixed' => $value.' '.$currency.' بعد از پایان مهلت',
            'percent' => $value.' درصد مانده بعد از پایان مهلت',
            'percent_per_day' => $value.' درصد مانده برای هر روز دیرکرد',
            default => null,
        };
    }

    public function isVoid(): bool
    {
        return $this->voided_at !== null;
    }

    /** @return HasMany<Bill, $this> */
    public function bills(): HasMany
    {
        return $this->hasMany(Bill::class, 'batch_id');
    }

    /**
     * سهم‌هایی که حذف نشده‌اند.
     *
     * @return HasMany<Bill, $this>
     */
    public function activeBills(): HasMany
    {
        return $this->bills()->where('status', '!=', BillStatus::Void->value);
    }

    /** @return HasMany<BillFile, $this> */
    public function files(): HasMany
    {
        return $this->hasMany(BillFile::class, 'batch_id')->orderBy('id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<User, $this> */
    public function remover(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }
}
