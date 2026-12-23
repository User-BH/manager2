<?php

namespace App\Models;

use App\Models\Concerns\BelongsToComplex;
use App\Models\Concerns\NeverDeleted;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * فایلِ یک رکوردِ مجتمع (۱۶/۱۰). چه کسی می‌بیند را کنترلرِ همان بخش می‌گوید؛ این مدل نشانیِ عمومی ندارد.
 *
 * @property int $id
 * @property int $complex_id
 * @property string $owner_type
 * @property int $owner_id
 * @property string $kind
 * @property string $path
 * @property string $name
 * @property int $size
 * @property string|null $description
 * @property int|null $uploaded_by
 * @property Carbon|null $removed_at
 * @property Carbon|null $created_at
 */
class ComplexFile extends Model
{
    use BelongsToComplex, NeverDeleted;

    public const RULE = 'rule';

    public const AMENITY = 'amenity';

    protected $guarded = ['*'];

    // مسیرِ دیسک هیچ‌وقت به پاسخ نمی‌رود
    protected $hidden = ['path'];

    protected function casts(): array
    {
        return ['size' => 'integer', 'removed_at' => 'datetime'];
    }
}
