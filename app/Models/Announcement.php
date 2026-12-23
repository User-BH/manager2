<?php

namespace App\Models;

use App\Enums\AnnouncementAudience;
use App\Enums\UserRole;
use App\Models\Concerns\BelongsToComplex;
use App\Services\Operations\ServiceSchedule;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * @property int $id
 * @property int $complex_id
 * @property string $title
 * @property string $body
 * @property AnnouncementAudience $audience
 * @property bool $is_pinned
 * @property bool $is_active
 * @property Carbon|null $published_at
 * @property Carbon|null $expires_on
 * @property string|null $attachment_path
 * @property string|null $attachment_name
 * @property Carbon|null $edited_at
 */
class Announcement extends Model
{
    use BelongsToComplex;
    use HasFactory;

    protected $fillable = [
        'complex_id', 'title', 'body', 'audience',
        'is_active', 'is_pinned', 'published_at', 'created_by', 'expires_on',
    ];

    protected function casts(): array
    {
        return [
            'audience' => AnnouncementAudience::class,
            'is_active' => 'boolean',
            'is_pinned' => 'boolean',
            'published_at' => 'datetime',
            'expires_on' => 'date',
            'edited_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasMany<AnnouncementRead, $this> */
    public function reads(): HasMany
    {
        return $this->hasMany(AnnouncementRead::class);
    }

    /**
     * اطلاعیه‌هایی که این کاربر حق دیدنشان را دارد.
     *
     * هم صفحه‌ی اطلاعیه‌ها و هم شمارنده‌ی زنگوله از همین قید استفاده می‌کنند
     * تا شماره‌ی روی زنگوله هرگز اطلاعیه‌ای را نشمارد که کاربر در فهرست
     * نمی‌بیند و در نتیجه هیچ‌وقت نمی‌تواند صفرش کند.
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->isAdmin()) {
            return $query;
        }

        // ۱۴/۸: انقضا و واحدهای مشخص هم در همین قید؛ مدیر برای پیگیری همه را می‌بیند
        // زیرکوئری، نه کوئریِ جدا: شمارنده‌ی زنگوله هر دقیقه از همین قید می‌گذرد
        $units = DB::table('unit_user')->where('user_id', $user->id)->where('is_current', true)->select('unit_id');

        return $query->where('is_active', true)
            ->where(fn (Builder $q) => $q->whereNull('expires_on')->orWhereDate('expires_on', '>=', ServiceSchedule::today()->toDateString()))
            ->where(fn (Builder $q) => $q->whereIn('audience', [
                AnnouncementAudience::All->value,
                $user->role === UserRole::Owner
                    ? AnnouncementAudience::Owners->value
                    : AnnouncementAudience::Tenants->value,
            ])->orWhere(fn (Builder $w) => $w->where('audience', AnnouncementAudience::Units->value)->whereHas('visibleUnits', fn (Builder $u) => $u->whereIn('units.id', $units)))
                ->orWhere(fn (Builder $w) => $w->where('audience', AnnouncementAudience::People->value)->whereHas('people', fn (Builder $p) => $p->where('users.id', $user->id))));
    }

    /** حذفِ نمایشی از زنگوله و تاریخچه‌ی اعلانِ همین حساب؛ خودِ اطلاعیه می‌ماند (۱۴/۸) */
    public function scopeNotHiddenFor(Builder $query, User $user): Builder
    {
        return $query->whereDoesntHave('reads', fn (Builder $q) => $q->where('user_id', $user->id)->whereNotNull('hidden_at'));
    }

    /** @return BelongsToMany<Unit, $this> */
    public function visibleUnits(): BelongsToMany
    {
        return $this->belongsToMany(Unit::class, 'announcement_units');
    }

    /** @return BelongsToMany<User, $this> */
    public function people(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'announcement_people');
    }
}
