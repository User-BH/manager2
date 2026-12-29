<?php

namespace App\Models;

use App\Models\Concerns\BelongsToComplex;
use App\Models\Concerns\NeverDeleted;
use App\Models\Concerns\RatedByMembers;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * کارتِ نگهبانی (۱۴/۶؛ سندِ مدیر ۱۹، سندِ واحد ۶۷): یک یا چند نگهبان که با هم سرِ کارند (`people`) و برنامه‌ی شیفتشان. غیرفعال می‌شود یا از فهرست می‌رود (`removed_at`، ۱۶/۱۰)؛ ردیف می‌ماند. نگهبان حسابِ کاربری نیست.
 *
 * @property int $id
 * @property int $complex_id
 * @property string $name
 * @property string|null $company
 * @property string|null $title
 * @property string|null $note
 * @property bool $is_active
 * @property Carbon|null $deactivated_at
 * @property Carbon|null $employed_from
 * @property Carbon|null $employed_to
 * @property string|null $shift_pattern
 * @property list<int>|null $shift_weekdays
 * @property Carbon|null $shift_start
 * @property int|null $shift_gap
 * @property string|null $shift_from
 * @property string|null $shift_to
 * @property Carbon|null $removed_at
 */
class ComplexGuard extends Model
{
    use BelongsToComplex, NeverDeleted, RatedByMembers;

    /** روزهای فردِ ماهِ شمسی، روزهای زوج، روزهای انتخابیِ هفته، و «از یک تاریخ، چند روز در میان» */
    public const PATTERNS = ['odd', 'even', 'weekdays', 'interval'];

    protected $fillable = [
        'name', 'company', 'title', 'note', 'created_by',
        'employed_from', 'employed_to', 'shift_pattern', 'shift_weekdays', 'shift_start', 'shift_gap', 'shift_from', 'shift_to',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean', 'deactivated_at' => 'datetime', 'removed_at' => 'datetime',
            'employed_from' => 'date', 'employed_to' => 'date', 'shift_start' => 'date', 'shift_weekdays' => 'array', 'shift_gap' => 'integer',
        ];
    }

    /** ردیفِ حذف‌شده از مسیر هم «نیست» */
    public function resolveRouteBindingQuery($query, $value, $field = null)
    {
        return parent::resolveRouteBindingQuery($query, $value, $field)->whereNull('removed_at');
    }

    /** @return HasMany<GuardPerson, $this> نگهبان‌های این کارت، به ترتیبِ نوشته‌شدن */
    public function people(): HasMany
    {
        return $this->hasMany(GuardPerson::class)->whereNull('removed_at')->orderBy('id');
    }

    /** @return HasMany<GuardRating, $this> */
    public function ratings(): HasMany
    {
        return $this->hasMany(GuardRating::class);
    }

    /** @return HasMany<GuardShift, $this> */
    public function shifts(): HasMany
    {
        return $this->hasMany(GuardShift::class);
    }
}
