<?php

namespace App\Models;

use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Enums\TicketTopic;
use App\Models\Concerns\NeverDeleted;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * تیکتِ پشتیبانی (۱۴/۴؛ سندِ اولیه ۱۱، سندِ سوپر ادمین ۶۴–۶۹).
 *
 * مالِ **حساب** است، نه مجتمع: دامنه‌ی مجتمع (`ComplexScope`) ندارد و دسترسیِ کاربر فقط از `user_id` است
 * (`scopeOwnedBy`). حذف نمی‌شود؛ بستن یک وضعیت است.
 *
 * @property int $id
 * @property int|null $user_id
 * @property int|null $complex_id
 * @property string $title
 * @property TicketTopic $topic
 * @property TicketStatus $status
 * @property TicketPriority $priority
 * @property int|null $assignee_id
 * @property Carbon|null $last_activity_at
 * @property Carbon|null $last_staff_reply_at
 * @property Carbon|null $owner_read_at
 * @property Carbon|null $staff_read_at
 * @property Carbon|null $closed_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class SupportTicket extends Model
{
    use NeverDeleted;

    /** سقفِ متنِ هر پیام — همان در فرم و در سرور (۱۱.۲) */
    public const BODY_MAX = 1000;

    /** پاسخ و یادداشتِ تیم می‌تواند مفصل‌تر باشد */
    public const STAFF_BODY_MAX = 3000;

    public const TITLE_MAX = 80;

    protected $fillable = ['user_id', 'complex_id', 'title', 'topic', 'status', 'priority', 'last_activity_at'];

    protected function casts(): array
    {
        return [
            'topic' => TicketTopic::class,
            'status' => TicketStatus::class,
            'priority' => TicketPriority::class,
            'last_activity_at' => 'datetime',
            'last_staff_reply_at' => 'datetime',
            'owner_read_at' => 'datetime',
            'staff_read_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    /** شماره‌ی نمایشی، مثلِ `T-00042` */
    public function number(): string
    {
        return 'T-'.str_pad((string) $this->id, 5, '0', STR_PAD_LEFT);
    }

    /** پیامِ مالک که هنوز هیچ‌کس از تیم بازش نکرده — نشانِ «تازه» در صف («جزئیات ۳»، بندِ ۵) */
    public function isUnseenByStaff(): bool
    {
        return in_array($this->status, [TicketStatus::New, TicketStatus::InProgress], true)
            && ($this->staff_read_at === null || ($this->last_activity_at !== null && $this->staff_read_at->lt($this->last_activity_at)));
    }

    /** پاسخِ تیمی که مالک هنوز ندیده (۱۱.۷) */
    public function hasUnreadReply(): bool
    {
        return $this->last_staff_reply_at !== null
            && ($this->owner_read_at === null || $this->owner_read_at->lt($this->last_staff_reply_at));
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeOwnedBy(Builder $query, User $user): Builder
    {
        return $query->where('user_id', $user->id);
    }

    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    /** @return BelongsTo<Complex, $this> */
    public function complex(): BelongsTo
    {
        return $this->belongsTo(Complex::class);
    }

    /** @return HasMany<SupportTicketMessage, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(SupportTicketMessage::class)->orderBy('id');
    }

    /**
     * پیام‌هایی که مالک می‌بیند — یادداشتِ داخلی و رویدادِ داخلی در خودِ کوئری بیرون می‌مانند (۶۶).
     *
     * @return HasMany<SupportTicketMessage, $this>
     */
    public function publicMessages(): HasMany
    {
        return $this->messages()->where('visibility', SupportTicketMessage::PUBLIC);
    }

    /**
     * آخرین پیامِ متنیِ عمومی (۱۵/۶؛ سندِ داشبوردِ اولیه ۱۳.۳): خلاصه‌ی فهرستِ «تیکت‌های من». یادداشتِ داخلی و رویدادِ وضعیت
     * نیست، پس از این راه چیزی از گفت‌وگوی داخلیِ تیم به مالک نمی‌رسد.
     *
     * @return HasOne<SupportTicketMessage, $this>
     */
    public function latestPublicReply(): HasOne
    {
        return $this->hasOne(SupportTicketMessage::class)->ofMany(['id' => 'max'], fn ($q) => $q
            ->where('visibility', SupportTicketMessage::PUBLIC)->where('kind', SupportTicketMessage::REPLY));
    }
}
