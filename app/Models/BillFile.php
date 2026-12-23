<?php

namespace App\Models;

use App\Models\Concerns\BelongsToComplex;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * تصویر یا PDF ِ قبض (۱۶/۸؛ سندِ «مدیر»: «آپلودِ تصاویرِ قبض») — خصوصی؛ فقط از مسیرِ کنترل‌شده سرو می‌شود.
 *
 * @property int $id
 * @property int $complex_id
 * @property int $batch_id
 * @property string $path
 * @property string $name
 * @property Carbon|null $created_at
 */
class BillFile extends Model
{
    use BelongsToComplex;

    public const UPDATED_AT = null;

    protected $guarded = ['*'];
}
