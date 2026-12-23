<?php

namespace App\Models;

use App\Models\Concerns\BelongsToComplex;
use App\Models\Concerns\NeverDeleted;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * فضای تبلیغاتیِ مجتمعِ تجاری (۱۶/۱۱). وضعیتش از رزروها حساب می‌شود (`AdSpaceDesk::status`)؛ حذف `removed_at` است.
 *
 * @property int $id
 * @property int $complex_id
 * @property string $name
 * @property string|null $location
 * @property string|null $description
 * @property int|null $monthly_rial
 * @property bool $is_active
 * @property int|null $created_by
 * @property Carbon|null $removed_at
 */
class AdSpace extends Model
{
    use BelongsToComplex, NeverDeleted;

    protected $fillable = ['name', 'location', 'description', 'monthly_rial', 'is_active'];

    protected function casts(): array
    {
        return ['monthly_rial' => 'integer', 'is_active' => 'boolean', 'removed_at' => 'datetime'];
    }

    /** @return HasMany<AdBooking, $this> */
    public function bookings(): HasMany
    {
        return $this->hasMany(AdBooking::class);
    }
}
