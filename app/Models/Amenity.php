<?php

namespace App\Models;

use App\Enums\AmenityKind;
use App\Models\Concerns\BelongsToComplex;
use App\Models\Concerns\NeverDeleted;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * مشاعِ قابلِ رزرو (۱۶/۱۰). برنامه و محدودیت‌ها را `AmenityDesk` می‌خواند؛ حذف `removed_at` است و رزروهای گذشته می‌مانند.
 *
 * @property int $id
 * @property int $complex_id
 * @property string $name
 * @property AmenityKind $kind
 * @property string|null $description
 * @property string|null $location
 * @property array<int|string, array{from: string, to: string}> $schedule
 * @property int $slot_minutes
 * @property int $gap_minutes
 * @property int $capacity
 * @property int $slots_per_day
 * @property int|null $limit_days
 * @property int|null $limit_period
 * @property int $advance_days
 * @property int $cancel_hours
 * @property string|null $external_url
 * @property bool $is_active
 * @property Carbon|null $removed_at
 */
class Amenity extends Model
{
    use BelongsToComplex, NeverDeleted;

    protected $fillable = [
        'name', 'kind', 'description', 'location', 'schedule', 'slot_minutes', 'gap_minutes', 'capacity', 'slots_per_day',
        'limit_days', 'limit_period', 'advance_days', 'cancel_hours', 'external_url', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'kind' => AmenityKind::class, 'schedule' => 'array', 'is_active' => 'boolean', 'removed_at' => 'datetime',
            'slot_minutes' => 'integer', 'gap_minutes' => 'integer', 'capacity' => 'integer', 'slots_per_day' => 'integer',
            'limit_days' => 'integer', 'limit_period' => 'integer', 'advance_days' => 'integer', 'cancel_hours' => 'integer',
        ];
    }

    /** @return HasMany<AmenityBooking, $this> */
    public function bookings(): HasMany
    {
        return $this->hasMany(AmenityBooking::class);
    }
}
