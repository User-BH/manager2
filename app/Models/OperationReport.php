<?php

namespace App\Models;

use App\Enums\ReportStatus;
use App\Models\Concerns\BelongsToComplex;
use App\Models\Concerns\NeverDeleted;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * گزارشِ مشکلِ ساکن درباره‌ی یک سرویس یا نگهبانی (۱۴/۶؛ سندِ واحد ۶۴ و ۷۰، سندِ مدیر ۱۹.۴).
 *
 * @property int $id
 * @property int $complex_id
 * @property int|null $user_id
 * @property int|null $unit_id
 * @property string $subject_type
 * @property int|null $periodic_service_id
 * @property int|null $complex_guard_id
 * @property string $topic
 * @property string $body
 * @property Carbon $occurred_on
 * @property string|null $attachment_path
 * @property string|null $attachment_name
 * @property ReportStatus $status
 * @property string|null $response
 * @property int|null $handled_by
 * @property Carbon|null $handled_at
 * @property Carbon|null $created_at
 */
class OperationReport extends Model
{
    use BelongsToComplex, NeverDeleted;

    public const SERVICE = 'service';

    public const GUARD = 'guard';

    protected $fillable = ['user_id', 'unit_id', 'subject_type', 'periodic_service_id', 'complex_guard_id', 'topic', 'body', 'occurred_on', 'attachment_path', 'attachment_name'];

    protected function casts(): array
    {
        return ['status' => ReportStatus::class, 'occurred_on' => 'date', 'handled_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /** @return BelongsTo<PeriodicService, $this> */
    public function service(): BelongsTo
    {
        return $this->belongsTo(PeriodicService::class, 'periodic_service_id');
    }

    /** @return BelongsTo<ComplexGuard, $this> */
    public function guardMember(): BelongsTo
    {
        return $this->belongsTo(ComplexGuard::class, 'complex_guard_id');
    }
}
