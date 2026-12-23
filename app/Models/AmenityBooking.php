<?php

namespace App\Models;

use App\Models\Concerns\BelongsToComplex;
use App\Models\Concerns\NeverDeleted;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * رزروِ یک نوبت (۱۶/۱۰). لغو می‌شود، نه حذف؛ `seat_key` ِ رزروِ زنده یکتاست و لغو آزادش می‌کند.
 *
 * @property int $id
 * @property int $complex_id
 * @property int $amenity_id
 * @property int $user_id
 * @property int|null $unit_id
 * @property Carbon $starts_at
 * @property Carbon $ends_at
 * @property string $status
 * @property string|null $seat_key
 * @property int|null $cancelled_by
 * @property string|null $cancel_reason
 * @property Carbon|null $cancelled_at
 */
class AmenityBooking extends Model
{
    use BelongsToComplex, NeverDeleted;

    public const BOOKED = 'booked';

    public const CANCELLED = 'cancelled';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'cancelled_at' => 'datetime'];
    }

    /** @return BelongsTo<Amenity, $this> */
    public function amenity(): BelongsTo
    {
        return $this->belongsTo(Amenity::class);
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
