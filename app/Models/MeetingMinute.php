<?php

namespace App\Models;

use App\Models\Concerns\BelongsToComplex;
use App\Models\Concerns\NeverDeleted;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * صورت‌جلسه (۱۴/۷؛ سندِ مدیر ۲۱، سندِ واحد ۷۸–۸۳). متن در نسخه است. مرزِ دیدن در `DocumentDesk::visibleMinutes`.
 *
 * @property int $id
 * @property int $complex_id
 * @property string $title
 * @property Carbon $held_on
 * @property string $status
 * @property string $visibility
 * @property int|null $message_poll_id
 * @property int $current_version
 * @property Carbon|null $published_at
 * @property Carbon|null $archived_at
 * @property int|null $created_by
 * @property Carbon|null $created_at
 */
class MeetingMinute extends Model
{
    use BelongsToComplex, NeverDeleted;

    public const DRAFT = 'draft';

    public const PUBLISHED = 'published';

    public const ARCHIVED = 'archived';

    public const MANAGERS = 'managers';

    public const UNITS = 'units';

    public const ALL = 'all';

    public const VISIBILITIES = [self::MANAGERS, self::UNITS, self::ALL];

    protected $fillable = ['title', 'held_on'];

    protected function casts(): array
    {
        return ['held_on' => 'date', 'published_at' => 'datetime', 'archived_at' => 'datetime', 'current_version' => 'integer'];
    }

    public static function statusLabel(string $status): string
    {
        return match ($status) {
            self::PUBLISHED => 'منتشرشده',
            self::ARCHIVED => 'بایگانی',
            default => 'پیش‌نویس',
        };
    }

    public static function statusColor(string $status): string
    {
        return match ($status) {
            self::PUBLISHED => 'emerald',
            self::ARCHIVED => 'slate',
            default => 'amber',
        };
    }

    public static function visibilityLabel(string $visibility): string
    {
        return match ($visibility) {
            self::ALL => 'همه‌ی اعضا',
            self::UNITS => 'واحدهای مشخص',
            default => 'فقط مدیران و تأییدکنندگان',
        };
    }

    /** @return HasMany<MeetingMinuteVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(MeetingMinuteVersion::class)->orderBy('number');
    }

    /** @return HasMany<MeetingMinuteSigner, $this> */
    public function signers(): HasMany
    {
        return $this->hasMany(MeetingMinuteSigner::class);
    }

    /** @return BelongsToMany<Unit, $this> */
    public function visibleUnits(): BelongsToMany
    {
        return $this->belongsToMany(Unit::class, 'meeting_minute_units');
    }

    /** @return BelongsTo<MessagePoll, $this> */
    public function poll(): BelongsTo
    {
        return $this->belongsTo(MessagePoll::class, 'message_poll_id');
    }
}
