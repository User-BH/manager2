<?php

namespace App\Models;

use App\Models\Concerns\BelongsToComplex;
use App\Models\Concerns\NeverDeleted;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * بازپرداختِ معوق — پولی که مجتمع به پرداخت‌کننده بدهکار است (۲۰۲۶-۱۰-۳۱، جایگزینِ کیف پول).
 *
 * مازادِ یک پرداخت که روی هیچ قبضِ بازی ننشست، بازگشتِ کاهشِ قبضِ پرداخت‌شده، یا مانده‌ی کیف هنگامِ برداشتنش. مدیر
 * مبلغ را به کارتِ پرداخت‌کننده برمی‌گرداند و «بازپرداخت شد» را با مرجع ثبت می‌کند. سابقه‌ی مالی است: حذف نمی‌شود،
 * و هیچ ستونی `fillable` نیست — فقط `RefundLedger` می‌نویسد.
 *
 * @property int $id
 * @property int $complex_id
 * @property int|null $unit_id
 * @property int|null $user_id
 * @property int|null $bill_id
 * @property int|null $payment_id
 * @property string $amount
 * @property string $reason
 * @property string $status
 * @property string|null $note
 * @property Carbon|null $paid_at
 * @property int|null $paid_by
 * @property string|null $paid_reference
 * @property Carbon|null $created_at
 */
class Refund extends Model
{
    use BelongsToComplex, NeverDeleted;

    public const PENDING = 'pending';

    public const PAID = 'paid';

    /** مازادِ پرداختی که روی هیچ قبضِ بازی ننشست */
    public const REASON_SURPLUS = 'surplus';

    /** کاهشِ مبلغِ قبضی که پرداخت شده بود */
    public const REASON_BILL_REDUCTION = 'bill_reduction';

    /** مانده‌ی کیفِ پول هنگامِ برداشتنش */
    public const REASON_WALLET = 'wallet';

    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'paid_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /** @return BelongsTo<Bill, $this> */
    public function bill(): BelongsTo
    {
        return $this->belongsTo(Bill::class);
    }

    /** @return BelongsTo<User, $this> */
    public function payer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'paid_by');
    }

    public function reasonLabel(): string
    {
        return match ($this->reason) {
            self::REASON_SURPLUS => 'مازادِ پرداخت',
            self::REASON_BILL_REDUCTION => 'کاهشِ مبلغِ قبضِ پرداخت‌شده',
            self::REASON_WALLET => 'مانده‌ی کیفِ پولِ قبلی',
            default => 'بازپرداخت',
        };
    }
}
