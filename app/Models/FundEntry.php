<?php

namespace App\Models;

use App\Models\Concerns\BelongsToComplex;
use App\Models\Concerns\NeverDeleted;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * ردیفِ دستیِ دفترِ صندوق (۱۴/۳؛ سندِ مدیر ۱۳) — فقط آنچه منبعِ دیگری ندارد: مانده‌ی افتتاحیه، برداشت، اصلاح و برگشت.
 * پرداخت، درآمد، هزینه و بازپرداخت از جدول‌های خودشان در `FundLedger` می‌آیند. هرگز پاک نمی‌شود؛ اشتباه با «برگشت».
 *
 * @property int $id
 * @property int $complex_id
 * @property string $kind
 * @property string $direction
 * @property string $amount
 * @property Carbon $occurred_on
 * @property string $reason
 * @property string|null $reference
 * @property string $status
 * @property string|null $opening_key
 * @property int|null $reverses_id
 * @property int|null $requested_by
 * @property int|null $decided_by
 * @property Carbon|null $decided_at
 * @property string|null $decision_note
 * @property Carbon|null $created_at
 */
class FundEntry extends Model
{
    use BelongsToComplex, NeverDeleted;

    public const OPENING = 'opening';

    public const WITHDRAWAL = 'withdrawal';

    public const ADJUSTMENT = 'adjustment';

    public const REVERSAL = 'reversal';

    public const IN = 'in';

    public const OUT = 'out';

    public const POSTED = 'posted';

    public const PENDING = 'pending';

    public const REJECTED = 'rejected';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'occurred_on' => 'date', 'decided_at' => 'datetime'];
    }

    public function kindLabel(): string
    {
        return match ($this->kind) {
            self::OPENING => 'مانده‌ی افتتاحیه',
            self::WITHDRAWAL => 'برداشت از صندوق',
            self::ADJUSTMENT => 'اصلاحِ دستی',
            self::REVERSAL => 'برگشت',
            default => $this->kind,
        };
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::PENDING => 'در انتظارِ تأیید',
            self::REJECTED => 'ردشده',
            default => 'ثبت‌شده',
        };
    }

    /** @return BelongsTo<User, $this> */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }
}
