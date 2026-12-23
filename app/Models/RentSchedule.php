<?php

namespace App\Models;

use App\Models\Concerns\BelongsToComplex;
use App\Models\Concerns\NeverDeleted;
use Illuminate\Database\Eloquent\Model;

/**
 * صدورِ خودکارِ اجاره‌بها (۱۶/۹): «فلان روز از هر ماه» برای همه یا چند واحد. یکی برای هر مجتمع؛ خاموش می‌شود، نه حذف.
 *
 * @property int $id
 * @property int $complex_id
 * @property bool $is_active
 * @property int $day
 * @property int $due_days
 * @property string $payer
 * @property bool $all_units
 * @property list<int>|null $unit_ids
 * @property string|null $penalty_type
 * @property string $penalty_value
 * @property string|null $last_period
 * @property array{issued: int, skipped: list<string>, at: string}|null $last_result
 */
class RentSchedule extends Model
{
    use BelongsToComplex, NeverDeleted;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean', 'day' => 'integer', 'due_days' => 'integer', 'all_units' => 'boolean',
            'unit_ids' => 'array', 'penalty_value' => 'decimal:2', 'last_result' => 'array',
        ];
    }
}
