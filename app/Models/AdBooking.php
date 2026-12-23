<?php

namespace App\Models;

use App\Models\Concerns\BelongsToComplex;
use App\Models\Concerns\NeverDeleted;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * رزروِ یک فضای تبلیغاتی (۱۶/۱۱): برند، تماس، مبلغ (ریال) و بازه. دو رزروِ زنده روی هم نمی‌افتند (`AdSpaceDesk`).
 *
 * @property int $id
 * @property int $complex_id
 * @property int $ad_space_id
 * @property string $brand
 * @property string|null $contact_name
 * @property string $contact_phone
 * @property int|null $amount_rial
 * @property CarbonInterface $starts_on
 * @property CarbonInterface $ends_on
 * @property string|null $note
 * @property int|null $created_by
 * @property Carbon|null $cancelled_at
 * @property string|null $cancel_reason
 * @property-read AdSpace|null $space
 */
class AdBooking extends Model
{
    use BelongsToComplex, NeverDeleted;

    protected $fillable = ['brand', 'contact_name', 'contact_phone', 'amount_rial', 'starts_on', 'ends_on', 'note'];

    protected function casts(): array
    {
        return ['amount_rial' => 'integer', 'starts_on' => 'date', 'ends_on' => 'date', 'cancelled_at' => 'datetime'];
    }

    /** @return BelongsTo<AdSpace, $this> */
    public function space(): BelongsTo
    {
        return $this->belongsTo(AdSpace::class, 'ad_space_id');
    }
}
