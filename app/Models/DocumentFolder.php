<?php

namespace App\Models;

use App\Models\Concerns\BelongsToComplex;
use App\Models\Concerns\NeverDeleted;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * پوشه‌ی یک قفسه‌ی قرارداد (۱۶/۱۱). چه کسی به کدام قفسه می‌رسد فقط در `ContractShelves::open` است.
 *
 * @property int $id
 * @property int $complex_id
 * @property string $shelf
 * @property int $owner_id
 * @property int|null $parent_id
 * @property string $name
 * @property int|null $created_by
 * @property Carbon|null $removed_at
 */
class DocumentFolder extends Model
{
    use BelongsToComplex, NeverDeleted;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['removed_at' => 'datetime'];
    }
}
