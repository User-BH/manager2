<?php

namespace App\Models;

use App\Models\Concerns\BelongsToComplex;
use App\Models\Concerns\NeverDeleted;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * یک خط از تاریخچه‌ی عملیات (۱۴/۶؛ سندِ مدیر ۱۸.۲، ۱۹.۲ و ۲۰.۵، سندِ واحد ۷۷). `is_public`: ساکن هم می‌بیند.
 *
 * @property int $id
 * @property int $complex_id
 * @property string $subject_type
 * @property int $subject_id
 * @property int|null $actor_id
 * @property string $summary
 * @property string|null $note
 * @property bool $is_public
 * @property Carbon|null $created_at
 */
class OperationEvent extends Model
{
    use BelongsToComplex, NeverDeleted;

    protected $fillable = ['subject_type', 'subject_id', 'actor_id', 'summary', 'note', 'is_public'];

    protected function casts(): array
    {
        return ['is_public' => 'boolean'];
    }

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
