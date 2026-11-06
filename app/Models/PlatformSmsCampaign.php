<?php

namespace App\Models;

use App\Models\Concerns\NeverDeleted;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * کمپینِ پیامکِ عمومیِ پلتفرم (۱۴/۸؛ سندِ سوپر ادمین ۳۴–۳۷، د-۸). موفق و ناموفق فقط از پاسخِ واقعیِ درایور؛ هزینه نگه داشته نمی‌شود چون
 * درایورها داده‌ی معتبری از آن نمی‌دهند.
 *
 * @property int $id
 * @property string $message
 * @property string $audience
 * @property int|null $complex_id
 * @property string $status
 * @property Carbon $scheduled_at
 * @property Carbon|null $started_at
 * @property Carbon|null $finished_at
 * @property int $recipients
 * @property int $attempts
 * @property int $delivered
 * @property int $failed
 * @property string|null $error_summary
 * @property string|null $cancel_reason
 * @property string|null $client_key
 * @property int|null $created_by
 * @property Carbon|null $created_at
 */
class PlatformSmsCampaign extends Model
{
    use NeverDeleted;

    public const SCHEDULED = 'scheduled';

    public const SENDING = 'sending';

    public const FINISHED = 'finished';

    public const STOPPED = 'stopped';

    public const CANCELLED = 'cancelled';

    protected $fillable = ['message', 'audience', 'complex_id', 'scheduled_at', 'client_key', 'created_by'];

    protected function casts(): array
    {
        return ['scheduled_at' => 'datetime', 'started_at' => 'datetime', 'finished_at' => 'datetime', 'recipients' => 'integer', 'attempts' => 'integer', 'delivered' => 'integer', 'failed' => 'integer'];
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::SENDING => 'در حال ارسال',
            self::FINISHED => 'پایان‌یافته',
            self::STOPPED => 'متوقف با خطای پی‌درپی',
            self::CANCELLED => 'لغوشده',
            default => 'زمان‌بندی‌شده',
        };
    }

    /** @return HasMany<PlatformSmsRecipient, $this> */
    public function recipientRows(): HasMany
    {
        return $this->hasMany(PlatformSmsRecipient::class);
    }

    /** @return BelongsTo<User, $this> */
    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<Complex, $this> */
    public function complex(): BelongsTo
    {
        return $this->belongsTo(Complex::class);
    }
}
