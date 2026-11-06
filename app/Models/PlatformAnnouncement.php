<?php

namespace App\Models;

use App\Enums\UserRole;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * اطلاعیه‌ی رسمیِ تیم ساکنا (۱۴/۸؛ سندِ سوپر ادمین ۲۷–۳۰). مالِ حساب است، نه یک مجتمع، پس در اعلانِ همه‌ی داشبوردها می‌آید. دریافتش
 * دسترسیِ تازه نمی‌دهد: پیوندش فقط مسیرِ داخلی است و خودِ مقصد مجوز را می‌سنجد. «دیده‌شده» از خواندنِ واقعی است، نه تحویل.
 *
 * @property int $id
 * @property string $title
 * @property string $body
 * @property string $kind
 * @property string $audience
 * @property int|null $complex_id
 * @property string|null $link
 * @property string $status
 * @property Carbon|null $publish_at
 * @property Carbon|null $expires_at
 * @property Carbon|null $edited_at
 * @property Carbon|null $cancelled_at
 * @property string|null $cancel_reason
 * @property int|null $created_by
 * @property Carbon|null $created_at
 */
class PlatformAnnouncement extends Model
{
    public const DRAFT = 'draft';

    public const PUBLISHED = 'published';

    public const CANCELLED = 'cancelled';

    /** @var array<string, string> */
    public const KINDS = ['general' => 'اطلاع‌رسانی', 'update' => 'به‌روزرسانی', 'maintenance' => 'تعمیر و نگهداری', 'security' => 'امنیت', 'billing' => 'پلن و پرداخت'];

    protected $fillable = ['title', 'body', 'kind', 'audience', 'complex_id', 'link', 'publish_at', 'expires_at'];

    protected function casts(): array
    {
        return ['publish_at' => 'datetime', 'expires_at' => 'datetime', 'edited_at' => 'datetime', 'cancelled_at' => 'datetime'];
    }

    public function statusLabel(): string
    {
        return match (true) {
            $this->status === self::CANCELLED => 'لغوشده',
            $this->status === self::DRAFT => 'پیش‌نویس',
            $this->expires_at !== null && $this->expires_at->isPast() => 'منقضی',
            $this->publish_at !== null && $this->publish_at->isFuture() => 'زمان‌بندی‌شده',
            default => 'منتشرشده',
        };
    }

    /**
     * 🔴 مرزِ دیدن در خودِ کوئری: زنگوله، تاریخچه و خواندن همه از همین.
     *
     * @param  Builder<PlatformAnnouncement>  $query
     * @return Builder<PlatformAnnouncement>
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        // زیرکوئری، نه کوئریِ جدا: این مسیر هر دقیقه زده می‌شود و بودجه‌ی کوئری دارد
        $memberships = fn () => DB::table('complex_memberships')->where('user_id', $user->id)->where('status', ComplexMembership::ACTIVE);

        return $query->where('status', self::PUBLISHED)
            ->where('publish_at', '<=', now())
            ->where(fn (Builder $q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->where(fn (Builder $q) => $q->where('audience', 'all')
                ->orWhere(fn (Builder $w) => $w->where('audience', 'managers')->whereExists($memberships()->where('role', UserRole::ComplexAdmin->value)))
                ->orWhere(fn (Builder $w) => $w->where('audience', 'residents')->whereExists($memberships()->whereIn('role', [UserRole::Owner->value, UserRole::Tenant->value])))
                ->orWhere(fn (Builder $w) => $w->where('audience', 'complex')->whereIn('complex_id', $memberships()->select('complex_id'))));
    }

    /** @return HasMany<PlatformAnnouncementRead, $this> */
    public function reads(): HasMany
    {
        return $this->hasMany(PlatformAnnouncementRead::class);
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<Complex, $this> */
    public function complex(): BelongsTo
    {
        return $this->belongsTo(Complex::class);
    }
}
