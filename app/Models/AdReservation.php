<?php

namespace App\Models;

use App\Models\Concerns\BelongsToComplex;
use App\Models\Concerns\NeverDeleted;
use App\Services\Operations\ServiceSchedule;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * یک جای تبلیغ برای یک واحد («جزئیات ۴»، بندِ ۱۰). فقط `AdReservations` می‌نویسدش، همیشه زیرِ قفلِ همان فضا.
 *
 * @property int $id
 * @property int $complex_id
 * @property int $ad_space_id
 * @property int $unit_id
 * @property int|null $user_id
 * @property int $place_no
 * @property string $status
 * @property string|null $slot
 * @property int $amount_rial
 * @property int $days
 * @property string|null $title
 * @property string|null $note
 * @property Carbon|null $held_until
 * @property Carbon|null $confirmed_at
 * @property CarbonInterface|null $starts_on
 * @property CarbonInterface|null $ends_on
 * @property string|null $close_reason
 * @property Carbon|null $card_removed_at کارتش از صفحه‌ی مدیر برداشته شده؛ در تاریخچه هست
 * @property Carbon|null $created_at
 * @property-read AdSpace|null $space
 * @property-read Unit|null $unit
 * @property-read User|null $user
 */
class AdReservation extends Model
{
    use BelongsToComplex, NeverDeleted;

    /** انتخاب شده و تا `held_until` منتظرِ پرداخت است */
    public const HELD = 'held';

    /** از بانک برگشته و نتیجه معلوم نیست؛ جا نگه داشته می‌شود تا `payments:reconcile` بپرسد */
    public const CHECKING = 'checking';

    /** رسید فرستاده شده و منتظرِ مدیر است */
    public const REVIEW = 'review';

    public const CONFIRMED = 'confirmed';

    /** بی پرداخت رها شد یا مهلتش گذشت */
    public const RELEASED = 'released';

    public const REJECTED = 'rejected';

    public const CANCELLED = 'cancelled';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['place_no' => 'integer', 'amount_rial' => 'integer', 'days' => 'integer', 'held_until' => 'datetime', 'confirmed_at' => 'datetime', 'starts_on' => 'date', 'ends_on' => 'date', 'card_removed_at' => 'datetime'];
    }

    /** @return BelongsTo<AdSpace, $this> */
    public function space(): BelongsTo
    {
        return $this->belongsTo(AdSpace::class, 'ad_space_id');
    }

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<AdOrder, $this> */
    public function orders(): HasMany
    {
        return $this->hasMany(AdOrder::class)->orderByDesc('id');
    }

    /** مهلتِ پرداخت گذشته، حتی اگر هنوز کسی ردیف را آزاد نکرده باشد */
    public function hasExpired(): bool
    {
        return $this->status === self::HELD && ($this->held_until === null || $this->held_until->isPast());
    }

    /** نمایشش تمام شده */
    public function hasEnded(): bool
    {
        return $this->status === self::CONFIRMED && $this->ends_on !== null && $this->ends_on->toDateString() < ServiceSchedule::today()->toDateString();
    }

    /** جا همین حالا گرفته است؟ */
    public function occupies(): bool
    {
        return $this->slot !== null && ! $this->hasExpired() && ! $this->hasEnded();
    }

    /**
     * رزروهایی که همین حالا جا گرفته‌اند.
     *
     * @param  Builder<AdReservation>  $query
     */
    public function scopeOccupying(Builder $query): void
    {
        $query->whereNotNull('slot')
            ->where(fn (Builder $q) => $q->where('status', '!=', self::HELD)->orWhere('held_until', '>', now()))
            ->where(fn (Builder $q) => $q->where('status', '!=', self::CONFIRMED)->orWhereDate('ends_on', '>=', ServiceSchedule::today()->toDateString()));
    }
}
