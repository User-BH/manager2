<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * خروجیِ کاملِ پلتفرم (۱۴/۹؛ سند ۶۰–۶۲). Export است، نه Backup: برای بازیابی ساخته نشده و رمز، توکن و کلید در آن نیست.
 *
 * @property int $id
 * @property string $status
 * @property string|null $path
 * @property int|null $size
 * @property string|null $checksum
 * @property array<string, mixed>|null $manifest
 * @property string|null $error
 * @property int|null $created_by
 * @property Carbon|null $started_at
 * @property Carbon|null $finished_at
 * @property Carbon|null $expires_at
 * @property Carbon|null $created_at
 */
class PlatformExport extends Model
{
    public const PENDING = 'pending';

    public const RUNNING = 'running';

    public const COMPLETED = 'completed';

    public const FAILED = 'failed';

    public const EXPIRED = 'expired';

    public const KEEP_DAYS = 7;

    protected $fillable = ['created_by'];

    protected function casts(): array
    {
        return ['manifest' => 'array', 'started_at' => 'datetime', 'finished_at' => 'datetime', 'expires_at' => 'datetime', 'size' => 'integer'];
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
