<?php

namespace App\Models;

use App\Enums\ServiceCategory;
use App\Models\Concerns\BelongsToComplex;
use App\Models\Concerns\NeverDeleted;
use App\Models\Concerns\RatedByMembers;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * سرویسِ دوره‌ای و برنامه‌اش (۱۴/۶؛ سندِ مدیر ۱۸، سندِ واحد ۵۹–۶۵). نمونه‌ها از `ServiceSchedule` محاسبه می‌شوند.
 *
 * @property int $id
 * @property int $complex_id
 * @property string $title
 * @property ServiceCategory $category
 * @property string|null $category_other
 * @property string|null $description
 * @property string|null $provider_company
 * @property string|null $contact_name
 * @property string|null $contact_phone
 * @property string|null $location
 * @property string $repeat
 * @property list<int>|null $weekdays
 * @property int|null $every_days
 * @property list<string>|null $dates
 * @property Carbon $start_date
 * @property Carbon|null $end_date
 * @property string $start_time
 * @property int|null $duration_minutes
 * @property string $status
 * @property Carbon|null $ended_at
 * @property string|null $admin_note
 * @property string|null $estimated_cost
 * @property Carbon|null $contract_ends_on
 * @property string|null $link
 * @property bool $visible_to_units
 * @property bool $show_phone
 * @property bool $show_link
 * @property bool $show_company
 * @property bool $show_cost
 * @property string|null $attachment_path
 * @property string|null $attachment_name
 */
class PeriodicService extends Model
{
    use BelongsToComplex, NeverDeleted, RatedByMembers;

    public const ACTIVE = 'active';

    public const PAUSED = 'paused';

    public const ENDED = 'ended';

    /** حذف‌شده با مدیر (۱۶/۱۰): هیچ‌جا نیست، ولی سابقه و امتیازهایش می‌ماند */
    public const REMOVED = 'removed';

    public const ONCE = 'once';

    public const WEEKLY = 'weekly';

    public const EVERY_DAYS = 'every_days';

    public const MONTHLY = 'monthly';

    /** روزهایی که مدیر یکی‌یکی انتخاب کرده */
    public const DATES = 'dates';

    public const REPEATS = [self::ONCE, self::WEEKLY, self::EVERY_DAYS, self::MONTHLY, self::DATES];

    public const MAX_DATES = 60;

    protected $fillable = [
        'title', 'category', 'category_other', 'description', 'provider_company', 'contact_name', 'contact_phone', 'location', 'repeat', 'weekdays',
        'every_days', 'dates', 'start_date', 'end_date', 'start_time', 'duration_minutes', 'admin_note', 'estimated_cost', 'contract_ends_on', 'created_by',
        'link', 'visible_to_units', 'show_phone', 'show_link', 'show_company', 'show_cost',
    ];

    protected function casts(): array
    {
        return [
            'category' => ServiceCategory::class,
            'weekdays' => 'array',
            'dates' => 'array',
            'start_date' => 'date',
            'end_date' => 'date',
            'contract_ends_on' => 'date',
            'ended_at' => 'datetime',
            'visible_to_units' => 'boolean',
            'show_phone' => 'boolean',
            'show_link' => 'boolean',
            'show_company' => 'boolean',
            'show_cost' => 'boolean',
        ];
    }

    /** ردیفِ حذف‌شده از مسیر هم «نیست» */
    public function resolveRouteBindingQuery($query, $value, $field = null)
    {
        return parent::resolveRouteBindingQuery($query, $value, $field)->where('status', '!=', self::REMOVED);
    }

    /** «سایر» با نوعی که مدیر نوشته */
    public function categoryLabel(): string
    {
        return $this->category === ServiceCategory::Other && $this->category_other ? $this->category_other : $this->category->label();
    }

    /** @return HasMany<ServiceRating, $this> */
    public function ratings(): HasMany
    {
        return $this->hasMany(ServiceRating::class);
    }
}
