<?php

namespace App\Models;

use App\Models\Concerns\BelongsToComplex;
use App\Models\Concerns\NeverDeleted;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * شیفتِ نگهبانی (۱۴/۶؛ سندِ مدیر ۱۹.۲، سندِ واحد ۶۸). لغو می‌شود، نه حذف؛ `live_key` جلوی شیفتِ زنده‌ی تکراری را می‌گیرد.
 *
 * @property int $id
 * @property int $complex_id
 * @property int $complex_guard_id
 * @property Carbon $starts_at
 * @property Carbon $ends_at
 * @property string|null $post
 * @property string|null $note
 * @property string $status
 * @property string|null $cancel_reason
 * @property Carbon|null $cancelled_at
 * @property string|null $live_key
 */
class GuardShift extends Model
{
    use BelongsToComplex, NeverDeleted;

    public const SCHEDULED = 'scheduled';

    public const CANCELLED = 'cancelled';

    protected $fillable = ['complex_guard_id', 'starts_at', 'ends_at', 'post', 'note', 'created_by'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'cancelled_at' => 'datetime'];
    }

    public static function liveKey(int $guardId, Carbon|\DateTimeInterface $start): string
    {
        return $guardId.':'.$start->format('YmdHi');
    }

    /** @return BelongsTo<ComplexGuard, $this> */
    public function guardMember(): BelongsTo
    {
        return $this->belongsTo(ComplexGuard::class, 'complex_guard_id');
    }
}
