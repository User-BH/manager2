<?php

namespace App\Models;

use App\Models\Concerns\BelongsToComplex;
use App\Models\Concerns\NeverDeleted;
use App\Services\Operations\ServiceSchedule;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * رزروِ یک فضای تبلیغاتی (۱۶/۱۱): قراردادِ یک برند با تماس، مبلغ (ریال)، بازه و روز و ساعتِ نمایش. همزمان‌ها از ظرفیتِ فضا نمی‌گذرند
 * (`AdSpaceDesk`).
 *
 * @property int $id
 * @property int $complex_id
 * @property int $ad_space_id
 * @property string $brand
 * @property string|null $contract_no
 * @property string|null $contact_name
 * @property string $contact_phone
 * @property int|null $amount_rial از تعرفه (`AdTariff`)، نه از فرم
 * @property CarbonInterface $starts_on
 * @property CarbonInterface $ends_on
 * @property list<int>|null $show_weekdays
 * @property string|null $show_from
 * @property string|null $show_to
 * @property string|null $note
 * @property int|null $ad_reservation_id رزروِ واحدی که این قرارداد از آن ساخته شده
 * @property int|null $created_by
 * @property Carbon|null $cancelled_at
 * @property string|null $cancel_reason
 * @property Carbon|null $card_removed_at کارتش از صفحه برداشته شده؛ در تاریخچه هست
 * @property Carbon|null $created_at
 * @property-read AdSpace|null $space
 */
class AdBooking extends Model
{
    use BelongsToComplex, NeverDeleted;

    protected $fillable = ['brand', 'contract_no', 'contact_name', 'contact_phone', 'starts_on', 'ends_on', 'show_weekdays', 'show_from', 'show_to', 'note'];

    protected function casts(): array
    {
        return ['amount_rial' => 'integer', 'starts_on' => 'date', 'ends_on' => 'date', 'show_weekdays' => 'array', 'cancelled_at' => 'datetime', 'card_removed_at' => 'datetime'];
    }

    /** @return BelongsTo<AdSpace, $this> */
    public function space(): BelongsTo
    {
        return $this->belongsTo(AdSpace::class, 'ad_space_id');
    }

    /** @return HasMany<AdPayment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(AdPayment::class)->orderByDesc('paid_on')->orderByDesc('id');
    }

    /** @param  Builder<AdBooking>  $query */
    #[Scope]
    protected function withPaid(Builder $query): void
    {
        $query->withSum(['payments as paid_sum' => fn ($q) => $q->whereNull('voided_at')], 'amount_rial');
    }

    /** لغو شده یا روزِ آخرش گذشته */
    public function isOver(): bool
    {
        return $this->cancelled_at !== null || $this->ends_on->toDateString() < ServiceSchedule::today()->toDateString();
    }

    /** دریافتی‌های باطل‌نشده */
    public function paidRial(): int
    {
        return $this->relationLoaded('payments') ? (int) $this->payments->whereNull('voided_at')->sum('amount_rial') : (int) $this->getAttribute('paid_sum');
    }
}
