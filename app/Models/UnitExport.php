<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * بسته‌ی خروجیِ اطلاعاتِ واحد (۱۴/۱۱؛ سندِ واحد ۱۱۴–۱۱۶). مالِ یک حساب در یک مجتمع؛ هر خواندن از `ownedBy` می‌گذرد.
 *
 * @property int $id
 * @property int $user_id
 * @property int $complex_id
 * @property string $status
 * @property string|null $path
 * @property int|null $size
 * @property string|null $checksum
 * @property array<string, mixed>|null $manifest
 * @property Carbon|null $finished_at
 * @property Carbon|null $expires_at
 * @property Carbon|null $created_at
 */
class UnitExport extends Model
{
    public const PENDING = 'pending';

    public const RUNNING = 'running';

    public const COMPLETED = 'completed';

    public const FAILED = 'failed';

    public const EXPIRED = 'expired';

    public const KEEP_DAYS = 7;

    /** خروجی‌ای که این‌قدر در صف یا در حال ساخت مانده دیگر زنده نیست و نباید کاربر را پشتِ در نگه دارد */
    public const STALE_MINUTES = 60;

    protected $fillable = ['user_id', 'complex_id'];

    protected function casts(): array
    {
        return ['manifest' => 'array', 'finished_at' => 'datetime', 'expires_at' => 'datetime', 'size' => 'integer'];
    }

    /** @param Builder<UnitExport> $query */
    public function scopeOwnedBy(Builder $query, User $user, int $complexId): void
    {
        $query->where('user_id', $user->id)->where('complex_id', $complexId);
    }

    /**
     * کارِ صف اگر با مرگِ worker تمام نشود، `failed` هم صدا زده نمی‌شود و ردیف برای همیشه «در صف» می‌ماند.
     *
     * @param  Builder<UnitExport>  $query
     */
    public function scopeFailStale(Builder $query): void
    {
        $query->whereIn('status', [self::PENDING, self::RUNNING])->where('created_at', '<', now()->subMinutes(self::STALE_MINUTES))
            ->update(['status' => self::FAILED, 'finished_at' => now()]);
    }

    public function downloadable(): bool
    {
        return $this->status === self::COMPLETED && $this->path !== null && $this->expires_at !== null && $this->expires_at->isFuture();
    }
}
