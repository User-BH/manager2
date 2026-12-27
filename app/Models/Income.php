<?php

namespace App\Models;

use App\Models\Concerns\BelongsToComplex;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property string $income_type `App\Enums\IncomeType` (۱۴/۳)
 * @property Carbon|null $voided_at
 * @property int|null $voided_by
 * @property string|null $void_reason
 * @property string|null $type_note نامِ دلخواهِ دسته، فقط برای «سایر»
 * @property string|null $group_id روزهای یک ثبت
 */
class Income extends Model
{
    // ⚠️ مثلِ هزینه: حذف مشروع است، برگشت‌ناپذیری نه (R51)
    use BelongsToComplex, SoftDeletes;

    protected $fillable = [
        'complex_id', 'title', 'amount', 'source', 'income_type', 'period',
        'received_date', 'description', 'created_by',
    ];

    /** درآمدِ ابطال‌شده (۱۴/۳) در هیچ جمع و گزارشی نیست — پیش‌فرضِ هر خواندن؛ فقط ابطال و پشتیبان برش می‌دارند */
    public const ACTIVE_SCOPE = 'active';

    protected static function booted(): void
    {
        static::addGlobalScope(self::ACTIVE_SCOPE, fn ($query) => $query->whereNull('incomes.voided_at'));
    }

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'received_date' => 'date',
            'revisions' => 'array',
            'voided_at' => 'datetime',
        ];
    }
}
