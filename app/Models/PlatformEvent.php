<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * رویدادِ پلتفرم برای مرکزِ اعلانِ سوپر ادمین (۱۴/۹؛ سند ۳۱–۳۳). مقصدش فقط مسیرِ داخلی است و خودِ آن صفحه مجوز را می‌سنجد.
 *
 * @property int $id
 * @property string $type
 * @property string $severity
 * @property string $title
 * @property string|null $summary
 * @property string|null $url
 * @property string|null $subject_type
 * @property int|null $subject_id
 * @property string|null $request_id
 * @property string|null $dedupe_key
 * @property Carbon $occurred_at
 */
class PlatformEvent extends Model
{
    public const INFO = 'info';

    public const WARNING = 'warning';

    public const CRITICAL = 'critical';

    /** @var array<string, string> */
    public const TYPES = [
        'complex.created' => 'مجتمعِ تازه',
        'user.registered' => 'ثبت‌نامِ کاربر',
        'feedback.received' => 'بازخورد',
        'recovery.requested' => 'درخواستِ بازیابیِ حساب',
        'ticket.created' => 'تیکتِ تازه',
        'subscription.changed' => 'وضعیتِ اشتراک',
        'backup.failed' => 'شکستِ بکاپ',
        'export.failed' => 'شکستِ خروجی',
    ];

    public $timestamps = false;

    protected $fillable = ['type', 'severity', 'title', 'summary', 'url', 'subject_type', 'subject_id', 'request_id', 'dedupe_key', 'occurred_at'];

    protected function casts(): array
    {
        return ['occurred_at' => 'datetime'];
    }

    /** @return HasMany<PlatformEventRead, $this> */
    public function reads(): HasMany
    {
        return $this->hasMany(PlatformEventRead::class);
    }
}
