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
 * @property string $kind
 * @property string|null $code
 * @property string|null $location
 * @property string|null $floor
 * @property int|null $width_cm
 * @property int|null $height_cm
 * @property bool $is_lit
 * @property int $capacity
 * @property int|null $daily_rial
 * @property string|null $description
 * @property int|null $monthly_rial
 * @property bool $is_active
 * @property int|null $created_by
 * @property Carbon|null $removed_at
 * @property Carbon|null $created_at
 */
class AdSpace extends Model
{
    use BelongsToComplex, NeverDeleted;

    /** جاهایی که در یک مجتمعِ تجاری معمولاً تبلیغ می‌گیرند؛ همین فهرست برای «شناسایی فضاها» هم هست */
    public const KINDS = [
        'billboard' => 'بیلبورد', 'facade' => 'نمای بیرونی', 'entrance' => 'ورودی و لابی', 'elevator' => 'آسانسور', 'escalator' => 'پله‌برقی',
        'corridor' => 'راهرو', 'screen' => 'نمایشگر دیجیتال', 'stand' => 'استند و غرفه', 'parking' => 'پارکینگ', 'other' => 'سایر',
    ];

    protected $fillable = ['name', 'kind', 'code', 'location', 'floor', 'width_cm', 'height_cm', 'is_lit', 'capacity', 'description', 'daily_rial', 'monthly_rial', 'is_active'];

    protected $attributes = ['kind' => 'other', 'capacity' => 1, 'is_lit' => false];

    protected function casts(): array
    {
        return ['monthly_rial' => 'integer', 'daily_rial' => 'integer', 'capacity' => 'integer', 'width_cm' => 'integer', 'height_cm' => 'integer',
            'is_lit' => 'boolean', 'is_active' => 'boolean', 'removed_at' => 'datetime'];
    }

    /** @return HasMany<AdBooking, $this> */
    public function bookings(): HasMany
    {
        return $this->hasMany(AdBooking::class);
    }
}
