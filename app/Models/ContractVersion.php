<?php

namespace App\Models;

use App\Models\Concerns\NeverDeleted;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * نسخه‌ی فایلِ قرارداد (مدیر ۲۲.۵، واحد ۸۸). نسخه‌ی قبلی می‌ماند و جایگزینی ردیفِ تازه است.
 *
 * @property int $id
 * @property int $contract_id
 * @property int $number
 * @property string|null $file_path
 * @property string|null $file_name
 * @property string|null $change_note
 * @property int|null $created_by
 * @property Carbon|null $created_at
 */
class ContractVersion extends Model
{
    use NeverDeleted;

    protected $fillable = ['contract_id', 'number', 'file_path', 'file_name', 'change_note', 'created_by'];

    protected function casts(): array
    {
        return ['number' => 'integer'];
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
