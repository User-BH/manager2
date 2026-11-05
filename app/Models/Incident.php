<?php

namespace App\Models;

use App\Enums\IncidentCategory;
use App\Enums\IncidentSeverity;
use App\Enums\IncidentStatus;
use App\Models\Concerns\BelongsToComplex;
use App\Models\Concerns\NeverDeleted;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * خسارت یا حادثه (۱۴/۶؛ سندِ مدیر ۲۰، سندِ واحد ۷۱–۷۷). مرزِ دیدن در `IncidentDesk::visible` است و هزینه نمی‌سازد.
 *
 * @property int $id
 * @property int $complex_id
 * @property int|null $reporter_id
 * @property int|null $unit_id
 * @property string $title
 * @property IncidentCategory $category
 * @property string $description
 * @property Carbon $occurred_on
 * @property string|null $location
 * @property IncidentSeverity $severity
 * @property IncidentStatus $status
 * @property string $visibility
 * @property int|null $assignee_id
 * @property string|null $admin_note
 * @property int|null $expense_id
 * @property Carbon|null $resolved_at
 * @property Carbon|null $created_at
 */
class Incident extends Model
{
    use BelongsToComplex, NeverDeleted;

    public const ALL = 'all';

    public const UNITS = 'units';

    public const MANAGERS = 'managers';

    public const VISIBILITIES = [self::MANAGERS, self::UNITS, self::ALL];

    protected $fillable = ['reporter_id', 'unit_id', 'title', 'category', 'description', 'occurred_on', 'location', 'severity'];

    protected function casts(): array
    {
        return [
            'category' => IncidentCategory::class,
            'severity' => IncidentSeverity::class,
            'status' => IncidentStatus::class,
            'occurred_on' => 'date',
            'resolved_at' => 'datetime',
        ];
    }

    public function number(): string
    {
        return 'H-'.str_pad((string) $this->id, 4, '0', STR_PAD_LEFT);
    }

    public static function visibilityLabel(string $visibility): string
    {
        return match ($visibility) {
            self::ALL => 'همه‌ی اعضا',
            self::UNITS => 'واحدهای مشخص',
            default => 'فقط مدیران و ثبت‌کننده',
        };
    }

    /** @return BelongsTo<User, $this> */
    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_id');
    }

    /** @return BelongsTo<User, $this> */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /** @return BelongsTo<Expense, $this> */
    public function expense(): BelongsTo
    {
        return $this->belongsTo(Expense::class);
    }

    /** @return BelongsToMany<Unit, $this> */
    public function visibleUnits(): BelongsToMany
    {
        return $this->belongsToMany(Unit::class, 'incident_units');
    }

    /** @return HasMany<IncidentAttachment, $this> */
    public function attachments(): HasMany
    {
        return $this->hasMany(IncidentAttachment::class);
    }
}
