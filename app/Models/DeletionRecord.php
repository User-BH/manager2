<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * یک ردیف از «حذف شده‌ها» («جزئیات ۸»، بندِ ۱)؛ فقط `App\Services\Account\DeletionHistory` می‌نویسد و هیچ راهی برای ویرایشش نیست.
 *
 * @property int $id
 * @property string $kind
 * @property int $subject_id
 * @property string $name
 * @property string|null $phone
 * @property array<string, mixed>|null $details
 * @property string|null $reason
 * @property int|null $deleted_by
 * @property string|null $deleted_by_name
 * @property bool $is_demo
 * @property Carbon $deleted_at
 */
class DeletionRecord extends Model
{
    public const USER = 'user';

    public const COMPLEX = 'complex';

    public $timestamps = false;

    protected $fillable = ['kind', 'subject_id', 'name', 'phone', 'details', 'reason', 'deleted_by', 'deleted_by_name', 'is_demo', 'deleted_at'];

    protected function casts(): array
    {
        return ['details' => 'array', 'is_demo' => 'boolean', 'deleted_at' => 'datetime'];
    }
}
