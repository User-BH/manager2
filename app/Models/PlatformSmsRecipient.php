<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * گیرنده‌ی یک کمپین؛ پیش از ارسال ساخته می‌شود. وضعیتِ `unknown` یعنی کارگر وسطِ ارسال افتاده و پیامک دوباره نمی‌رود.
 *
 * @property int $id
 * @property int $platform_sms_campaign_id
 * @property int|null $user_id
 * @property string $status
 * @property Carbon|null $sent_at
 */
class PlatformSmsRecipient extends Model
{
    public const PENDING = 'pending';

    public const SENDING = 'sending';

    public const DELIVERED = 'delivered';

    public const FAILED = 'failed';

    public const UNKNOWN = 'unknown';

    public $timestamps = false;

    protected $fillable = ['platform_sms_campaign_id', 'user_id', 'status', 'sent_at'];

    protected function casts(): array
    {
        return ['sent_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
