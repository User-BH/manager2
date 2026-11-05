<?php

namespace App\Models;

use App\Enums\ContractCategory;
use App\Models\Concerns\BelongsToComplex;
use App\Models\Concerns\NeverDeleted;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * قرارداد (۱۴/۷؛ سندِ مدیر ۲۲، سندِ واحد ۸۴–۸۸). مرزِ دیدن در `DocumentDesk::visibleContracts`؛ قراردادِ خصوصی فقط برای طرفین.
 *
 * @property int $id
 * @property int $complex_id
 * @property int|null $unit_id
 * @property string $title
 * @property ContractCategory $category
 * @property string|null $counterparty
 * @property Carbon $starts_on
 * @property Carbon|null $ends_on
 * @property string|float|null $amount
 * @property string|null $payment_period
 * @property string|null $escalation_terms
 * @property string|null $renewal_terms
 * @property int|null $alert_days
 * @property string|null $admin_note
 * @property string $status
 * @property string $visibility
 * @property bool $is_private
 * @property int $current_version
 * @property int|null $created_by
 * @property Carbon|null $created_at
 */
class Contract extends Model
{
    use BelongsToComplex, NeverDeleted;

    public const ACTIVE = 'active';

    public const ENDED = 'ended';

    public const CANCELLED = 'cancelled';

    public const RESTRICTED = 'restricted';

    public const SUMMARY = 'summary';

    public const FULL = 'full';

    public const VISIBILITIES = [self::RESTRICTED, self::SUMMARY, self::FULL];

    protected $fillable = ['unit_id', 'title', 'category', 'counterparty', 'starts_on', 'ends_on', 'amount', 'payment_period', 'escalation_terms', 'renewal_terms', 'alert_days', 'admin_note'];

    protected function casts(): array
    {
        return [
            'category' => ContractCategory::class,
            'starts_on' => 'date',
            'ends_on' => 'date',
            'alert_days' => 'integer',
            'is_private' => 'boolean',
            'current_version' => 'integer',
        ];
    }

    public static function statusLabel(string $status): string
    {
        return match ($status) {
            self::ENDED => 'پایان‌یافته',
            self::CANCELLED => 'لغوشده',
            default => 'فعال',
        };
    }

    public static function statusColor(string $status): string
    {
        return match ($status) {
            self::ENDED => 'slate',
            self::CANCELLED => 'rose',
            default => 'emerald',
        };
    }

    public static function visibilityLabel(string $visibility): string
    {
        return match ($visibility) {
            self::FULL => 'همه‌ی اعضا با فایل و مبلغ',
            self::SUMMARY => 'همه‌ی اعضا، فقط خلاصه',
            default => 'فقط مدیران و طرفین',
        };
    }

    /** @return HasMany<ContractVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(ContractVersion::class)->orderBy('number');
    }

    /** @return HasMany<ContractParty, $this> */
    public function parties(): HasMany
    {
        return $this->hasMany(ContractParty::class);
    }

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }
}
