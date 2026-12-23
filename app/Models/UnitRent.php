<?php

namespace App\Models;

use App\Models\Concerns\BelongsToComplex;
use App\Models\Concerns\NeverDeleted;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * اجاره‌بهای تعیین‌شده‌ی یک واحد (۱۶/۹؛ «تعیین اجاره‌بها»). مبلغ همیشه ریال است. فقط `RentDesk` می‌نویسدش؛ هر تغییر در
 * `revisions` می‌ماند.
 *
 * @property int $id
 * @property int $complex_id
 * @property int $unit_id
 * @property int|null $amount_rial
 * @property CarbonInterface|null $starts_on
 * @property CarbonInterface|null $ends_on
 * @property string|null $note
 * @property list<array{at: string, by: string|null, text: string}>|null $revisions
 */
class UnitRent extends Model
{
    use BelongsToComplex, NeverDeleted;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['amount_rial' => 'integer', 'starts_on' => 'date', 'ends_on' => 'date', 'revisions' => 'array'];
    }
}
