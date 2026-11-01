<?php

namespace App\Models;

use App\Models\Concerns\BelongsToComplex;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * درخواستِ انتقالِ مدیریتِ اصلی (مرحلهٔ ۱۴/۱؛ تصمیمِ پ۵): هر دو طرف با کدِ پیامکیِ شماره‌ی خودشان تأیید می‌کنند و
 * پس از تأییدِ دوم جابه‌جاییِ نقش‌ها در یک تراکنش انجام می‌شود (`ManagerTransferService`).
 *
 * `pending_key` (شناسه‌ی مجتمع تا وقتی باز است) یکتاست: دو انتقالِ باز برای یک مجتمع در دیتابیس ممکن نیست.
 *
 * @property int $id
 * @property int $complex_id
 * @property int|null $from_user_id
 * @property int|null $to_user_id
 * @property string $status
 * @property string|null $pending_key
 * @property Carbon|null $from_confirmed_at
 * @property Carbon|null $to_confirmed_at
 * @property string|null $previous_role
 * @property Carbon $expires_at
 * @property Carbon|null $completed_at
 */
class ManagerTransfer extends Model
{
    use BelongsToComplex;

    public const PENDING = 'pending';

    public const COMPLETED = 'completed';

    public const CANCELED = 'canceled';

    public const EXPIRED = 'expired';

    /** مدیرِ اصلیِ قبلی پس از انتقال — به انتخابِ اصلیِ تازه */
    public const BECOMES_SUB_MANAGER = 'sub_manager';

    public const BECOMES_RESIDENT = 'resident';

    /** مهلتِ هر دو تأیید */
    public const TTL_MINUTES = 30;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'from_confirmed_at' => 'datetime',
            'to_confirmed_at' => 'datetime',
            'expires_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function from(): BelongsTo
    {
        return $this->belongsTo(User::class, 'from_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function to(): BelongsTo
    {
        return $this->belongsTo(User::class, 'to_user_id');
    }

    public function isOpen(): bool
    {
        return $this->status === self::PENDING && $this->expires_at->isFuture();
    }
}
