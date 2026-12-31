<?php

namespace App\Models;

use App\Enums\UserRole;
use App\Services\Platform\PlatformAudience;
use App\Support\DemoData;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * اطلاعیه‌ی تیم ساکنا (۱۴/۸؛ «جزئیات ۷»، بندِ ۵). گیرنده‌اش **داشبورد** است، نه حساب: اطلاعیه‌ی مدیران فقط در داشبوردِ مدیر می‌آید و
 * کسی که دو مجتمع را مدیریت می‌کند آن را در هر دو می‌گیرد. در «اطلاعیه‌ها» و اعلانِ همان داشبورد دیده می‌شود. «دیده‌شده» از خواندنِ واقعی
 * است، نه تحویل.
 *
 * @property int $id
 * @property string $title
 * @property string $body
 * @property string $kind
 * @property string|null $kind_label نوعِ نوشته‌شده وقتی `kind` «سایر» است
 * @property bool $is_demo
 * @property string $audience
 * @property int|null $complex_id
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
    public const KINDS = [
        'general' => 'اطلاع‌رسانی', 'urgent' => 'فوری و مهم', 'update' => 'به‌روزرسانی ساکنا', 'feature' => 'امکان جدید', 'maintenance' => 'تعمیر و نگهداری',
        'outage' => 'اختلال سرویس', 'security' => 'امنیت حساب', 'billing' => 'پلن و پرداخت', 'offer' => 'تخفیف و پیشنهاد', 'training' => 'آموزش و راهنما',
        'rules' => 'قوانین و مقررات', 'event' => 'مناسبت و رویداد', 'survey' => 'نظرسنجی و بازخورد', self::OTHER => 'سایر',
    ];

    /** نوعی که سوپر ادمین خودش می‌نویسد (`kind_label`) */
    public const OTHER = 'other';

    protected $fillable = ['title', 'body', 'kind', 'kind_label', 'audience', 'complex_id', 'publish_at', 'expires_at'];

    protected function casts(): array
    {
        return ['is_demo' => 'boolean', 'publish_at' => 'datetime', 'expires_at' => 'datetime', 'edited_at' => 'datetime', 'cancelled_at' => 'datetime'];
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

    public function kindLabel(): string
    {
        return $this->kind === self::OTHER && filled($this->kind_label) ? (string) $this->kind_label : (self::KINDS[$this->kind] ?? $this->kind);
    }

    /** نامی که گیرنده می‌بیند: همیشه معلوم است که از تیم ساکناست */
    public function publicTitle(): string
    {
        return $this->title.' · از طرف تیم ساکنا';
    }

    /**
     * 🔴 مرزِ دیدن در خودِ کوئری: زنگوله، تاریخچه، «اطلاعیه‌ها» و خواندن همه از همین. سنجش با زمینه‌ی همین درخواست است (مجتمع و نقشِ
     * داشبوردِ باز)، نه با همه‌ی عضویت‌های حساب؛ وگرنه اطلاعیه‌ی مدیران در داشبوردِ واحدِ همان شخص هم می‌آمد.
     *
     * @param  Builder<PlatformAnnouncement>  $query
     * @return Builder<PlatformAnnouncement>
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        $complex = $user->complex_id;
        $manager = $user->role === UserRole::ComplexAdmin;

        return $query->where('status', self::PUBLISHED)
            // سوپر ادمین فرستنده است، نه گیرنده
            ->when($user->isSuperAdmin(), fn (Builder $q) => $q->whereRaw('0 = 1'))
            ->where('is_demo', DemoData::seenBy($user))
            ->where('publish_at', '<=', now())
            ->where(fn (Builder $q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->where(fn (Builder $q) => $q->where('audience', PlatformAudience::ALL)
                ->when($complex !== null, fn (Builder $w) => $w
                    ->orWhere('audience', $manager ? PlatformAudience::MANAGERS : PlatformAudience::RESIDENTS)
                    ->orWhere(fn (Builder $one) => $one->where('complex_id', $complex)
                        ->whereIn('audience', $manager ? [PlatformAudience::COMPLEX, PlatformAudience::MANAGER] : [PlatformAudience::COMPLEX]))));
    }

    /**
     * خوانده یا حذف‌شده در همین داشبورد
     *
     * @param  Builder<PlatformAnnouncement>  $query
     * @return Builder<PlatformAnnouncement>
     */
    public function scopeWithoutRead(Builder $query, User $user, bool $onlyHidden = false): Builder
    {
        return $query->whereDoesntHave('reads', fn ($q) => $q->where('user_id', $user->id)->where('complex_id', (int) $user->complex_id)
            ->where(fn ($r) => $onlyHidden ? $r->whereNotNull('hidden_at') : $r->whereNotNull('read_at')->orWhereNotNull('hidden_at')));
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
