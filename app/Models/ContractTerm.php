<?php

namespace App\Models;

use App\Models\Concerns\BelongsToComplex;
use App\Models\Concerns\NeverDeleted;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * مبالغِ قراردادِ یک نفر با مدیر برای یک واحد (۱۶/۱۱)، همیشه ریال. فقط `ContractDesk` می‌نویسدش؛ هر تغییر در `revisions` می‌ماند.
 *
 * @property int $id
 * @property int $complex_id
 * @property int $user_id
 * @property int|null $unit_id
 * @property int|null $rent_rial
 * @property int|null $increase_rial
 * @property list<array{label: string, amount: int}>|null $extras
 * @property CarbonInterface|null $starts_on
 * @property CarbonInterface|null $ends_on
 * @property string|null $note
 * @property list<array{at: string, by: string|null, text: string}>|null $revisions
 * @property-read User|null $user
 * @property-read Unit|null $unit
 */
class ContractTerm extends Model
{
    use BelongsToComplex, NeverDeleted;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['rent_rial' => 'integer', 'increase_rial' => 'integer', 'extras' => 'array', 'starts_on' => 'date', 'ends_on' => 'date', 'revisions' => 'array'];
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
}
