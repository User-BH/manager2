<?php

namespace App\Models;

use App\Models\Concerns\BelongsToComplex;
use App\Models\Concerns\NeverDeleted;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * یک هزینه یا درآمدِ خودِ واحدِ تجاری (۱۶/۹؛ سندِ «تجاری - واحد»، مالی ۴ و ۵). فقط صاحبش می‌بیندش: نه مدیر، نه لاگِ
 * مجتمع، نه بکاپِ مجتمع، و نه مالک یا مستأجرِ دیگرِ همان واحد. خواندن و نوشتن از `LedgerBook::ofMember`.
 *
 * @property int $id
 * @property int $complex_id
 * @property int $user_id
 * @property string $kind
 * @property string $title
 * @property string $amount
 * @property string $category
 * @property CarbonInterface $entry_date
 * @property string $period
 * @property string|null $description
 * @property CarbonInterface|null $voided_at
 * @property string|null $type_note نامِ دلخواهِ دسته، فقط برای «سایر»
 * @property string|null $group_id روزهای یک ثبت
 */
class UnitLedgerEntry extends Model
{
    use BelongsToComplex, NeverDeleted;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'entry_date' => 'date', 'revisions' => 'array', 'voided_at' => 'datetime'];
    }
}
