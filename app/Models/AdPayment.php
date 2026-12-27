<?php

namespace App\Models;

use App\Models\Concerns\BelongsToComplex;
use App\Models\Concerns\NeverDeleted;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * دریافتیِ یک قراردادِ تبلیغ («جزئیات ۳»، بندِ ۱۹). اشتباه با دلیل باطل می‌شود، نه پاک. جدا از دفترِ هزینه و درآمدِ مجتمع است.
 *
 * @property int $id
 * @property int $complex_id
 * @property int $ad_booking_id
 * @property int $amount_rial
 * @property CarbonInterface $paid_on
 * @property string|null $note
 * @property int|null $created_by
 * @property Carbon|null $voided_at
 * @property string|null $void_reason
 */
class AdPayment extends Model
{
    use BelongsToComplex, NeverDeleted;

    protected $fillable = ['amount_rial', 'paid_on', 'note'];

    protected function casts(): array
    {
        return ['amount_rial' => 'integer', 'paid_on' => 'date', 'voided_at' => 'datetime'];
    }

    /** @return BelongsTo<AdBooking, $this> */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(AdBooking::class, 'ad_booking_id');
    }
}
