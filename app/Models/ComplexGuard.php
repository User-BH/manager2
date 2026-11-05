<?php

namespace App\Models;

use App\Models\Concerns\BelongsToComplex;
use App\Models\Concerns\NeverDeleted;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * نگهبانِ مجتمع (۱۴/۶؛ سندِ مدیر ۱۹، سندِ واحد ۶۷). غیرفعال می‌شود، نه حذف. نگهبان حسابِ کاربری نیست.
 *
 * @property int $id
 * @property int $complex_id
 * @property string $name
 * @property string|null $phone
 * @property bool $show_phone
 * @property string|null $company
 * @property string|null $title
 * @property string|null $note
 * @property bool $is_active
 * @property Carbon|null $deactivated_at
 */
class ComplexGuard extends Model
{
    use BelongsToComplex, NeverDeleted;

    protected $fillable = ['name', 'phone', 'show_phone', 'company', 'title', 'note', 'created_by'];

    protected function casts(): array
    {
        return ['show_phone' => 'boolean', 'is_active' => 'boolean', 'deactivated_at' => 'datetime'];
    }

    /** @return HasMany<GuardShift, $this> */
    public function shifts(): HasMany
    {
        return $this->hasMany(GuardShift::class);
    }
}
