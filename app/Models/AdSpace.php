<?php

namespace App\Models;

use App\Models\Concerns\BelongsToComplex;
use App\Models\Concerns\NeverDeleted;
use App\Services\Operations\AdTariff;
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
 * @property int|null $daily_rial از قیمت حساب می‌شود (`AdTariff`)
 * @property string|null $description
 * @property int|null $monthly_rial از قیمت حساب می‌شود (`AdTariff`)
 * @property bool $is_active
 * @property int $unit_places
 * @property int|null $price_rial
 * @property int|null $period_days
 * @property int $unit_limit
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

    protected $fillable = ['name', 'kind', 'code', 'location', 'floor', 'width_cm', 'height_cm', 'is_lit', 'capacity', 'description', 'is_active', 'unit_places', 'price_rial', 'period_days', 'unit_limit'];

    protected $attributes = ['kind' => 'other', 'capacity' => 1, 'is_lit' => false, 'unit_places' => 0, 'unit_limit' => 1];

    /** روزانه و ماهانه همیشه از خودِ قیمت می‌آید و جدا نوشته نمی‌شود («جزئیات ۶»، بندِ ۱) */
    protected static function booted(): void
    {
        static::saving(function (self $space): void {
            $space->daily_rial = AdTariff::for($space, 1);
            $space->monthly_rial = AdTariff::for($space, AdTariff::MONTH);
        });
    }

    protected function casts(): array
    {
        return ['monthly_rial' => 'integer', 'daily_rial' => 'integer', 'capacity' => 'integer', 'width_cm' => 'integer', 'height_cm' => 'integer',
            'unit_places' => 'integer', 'price_rial' => 'integer', 'period_days' => 'integer', 'unit_limit' => 'integer', 'is_lit' => 'boolean', 'is_active' => 'boolean', 'removed_at' => 'datetime'];
    }

    /** جاهایی که مالِ شرکت‌ها و افرادِ بیرون است */
    public function outsidePlaces(): int
    {
        return max(0, $this->capacity - $this->unit_places);
    }

    /** کارتش برای واحدها می‌رود؟ */
    public function isForUnits(): bool
    {
        return $this->is_active && $this->removed_at === null && $this->unit_places > 0 && $this->price_rial !== null && $this->period_days !== null;
    }

    /** @return HasMany<AdReservation, $this> */
    public function reservations(): HasMany
    {
        return $this->hasMany(AdReservation::class);
    }

    /** @return HasMany<AdBooking, $this> */
    public function bookings(): HasMany
    {
        return $this->hasMany(AdBooking::class);
    }
}
