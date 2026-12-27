<?php

namespace App\Models;

use App\Models\Concerns\BelongsToComplex;
use App\Models\Concerns\NeverDeleted;
use Illuminate\Database\Eloquent\Model;

/**
 * یک نگهبان در کارتِ نگهبانی («جزئیات ۳»، بندِ ۱۸): همه‌ی نفراتِ یک کارت در همان روزها و همان ساعت‌ها با هم سرِ کارند. از کارت
 * برداشته می‌شود (`removed_at`)، نه حذف.
 *
 * @property int $id
 * @property int $complex_id
 * @property int $complex_guard_id
 * @property string $name
 * @property string|null $phone
 * @property bool $show_phone
 * @property string|null $photo_path
 */
class GuardPerson extends Model
{
    use BelongsToComplex, NeverDeleted;

    protected $table = 'guard_people';

    protected $fillable = ['name', 'phone', 'show_phone'];

    /** نفرِ برداشته‌شده، یا نفرِ کارتِ حذف‌شده، از مسیر هم «نیست» */
    public function resolveRouteBindingQuery($query, $value, $field = null)
    {
        return parent::resolveRouteBindingQuery($query, $value, $field)->whereNull('removed_at')
            ->whereIn('complex_guard_id', ComplexGuard::query()->whereNull('removed_at')->select('id'));
    }

    protected function casts(): array
    {
        return ['show_phone' => 'boolean', 'removed_at' => 'datetime'];
    }
}
