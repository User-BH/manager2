<?php

namespace App\Models;

use App\Models\Concerns\BelongsToComplex;
use App\Models\Concerns\NeverDeleted;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;

/**
 * تاریخچه‌ی تغییراتِ قبض (۱۴/۲؛ سندِ مدیر ۱۱ و ۱۱.۱۱) — هر صدور، تغییرِ مبلغ در صدورِ دوباره، پیوست و ابطال یک ردیف؛
 * هرگز پاک یا ویرایش نمی‌شود. قبض بی‌ردپا بازنویسی نمی‌شود.
 *
 * @property int $id
 * @property int $complex_id
 * @property int $bill_id
 * @property string $type
 * @property string|null $old_total
 * @property string|null $new_total
 * @property int|null $user_id
 * @property string|null $note
 * @property Carbon|null $created_at
 */
class BillEvent extends Model
{
    use BelongsToComplex, NeverDeleted;

    public const ISSUED = 'issued';

    public const REISSUED = 'reissued';

    public const ATTACHED = 'attached';

    /** ویرایشِ قبض با مدیر (۱۶/۸) */
    public const EDITED = 'edited';

    public const PENALIZED = 'penalized';

    public const VOIDED = 'voided';

    public const UPDATED_AT = null;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['old_total' => 'decimal:2', 'new_total' => 'decimal:2', 'created_at' => 'datetime'];
    }

    public static function record(Bill $bill, string $type, ?float $old = null, ?float $new = null, ?string $note = null): self
    {
        $event = (new self)->forceFill([
            'complex_id' => $bill->complex_id,
            'bill_id' => $bill->id,
            'type' => $type,
            'old_total' => $old,
            'new_total' => $new,
            'user_id' => Auth::id(),
            'note' => $note,
        ]);
        $event->save();

        return $event;
    }

    public function label(): string
    {
        return match ($this->type) {
            self::ISSUED => 'صدور',
            self::REISSUED => 'صدورِ دوباره با مبلغِ تازه',
            self::ATTACHED => 'پیوستِ سند',
            self::VOIDED => 'حذفِ قبض',
            self::EDITED => 'ویرایش',
            self::PENALIZED => 'جریمه‌ی دیرکرد',
            default => $this->type,
        };
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
