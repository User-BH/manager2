<?php

namespace App\Models;

use App\Support\Iban;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * حسابِ تسویه‌ی مجتمع برای تسهیمِ وجوه با درگاهِ سامان (۲۰۲۶-۱۰-۳۱).
 *
 * پرداختِ اینترنتیِ قبض از ترمینالِ سکو می‌رود و سهمِ مجتمع مستقیم به همین شبا ریخته می‌شود. تا `active` نشده، درگاهِ
 * قبض بسته است و ساکنان کارت‌به‌کارت و «بارگذاریِ رسید» دارند. هر تغییرِ شبا یا صاحبِ حساب حساب را دوباره به
 * `pending` می‌برد — مقصدِ پول بی بررسیِ دوباره عوض نمی‌شود.
 *
 * فقط ستون‌های ورودیِ مدیر `fillable` اند؛ وضعیت و بررسی را فقط `SettlementAccounts` می‌نویسد.
 *
 * @property int $id
 * @property int $complex_id
 * @property string $iban
 * @property string $holder_name
 * @property string $status
 * @property int|null $submitted_by
 * @property Carbon|null $submitted_at
 * @property int|null $reviewed_by
 * @property Carbon|null $reviewed_at
 * @property string|null $review_note
 */
class SettlementAccount extends Model
{
    public const PENDING = 'pending';

    public const ACTIVE = 'active';

    public const REJECTED = 'rejected';

    public const SUSPENDED = 'suspended';

    public const STATUSES = [self::PENDING, self::ACTIVE, self::REJECTED, self::SUSPENDED];

    protected $fillable = ['iban', 'holder_name'];

    protected function casts(): array
    {
        return [
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Complex, $this> */
    public function complex(): BelongsTo
    {
        return $this->belongsTo(Complex::class);
    }

    /** @return BelongsTo<User, $this> */
    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    /** @return BelongsTo<User, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function isActive(): bool
    {
        return $this->status === self::ACTIVE;
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::ACTIVE => 'تأییدشده — پرداختِ اینترنتی فعال',
            self::REJECTED => 'رد شده',
            self::SUSPENDED => 'معلق',
            default => 'در انتظارِ بررسی',
        };
    }

    public function maskedIban(): string
    {
        return Iban::masked($this->iban);
    }
}
