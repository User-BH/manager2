<?php

namespace App\Models;

use App\Models\Concerns\BelongsToComplex;
use App\Models\Concerns\NeverDeleted;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * امتیازِ ساکن به نگهبان (۱۶/۱۰) — همتای `ServiceRating`: یک ردیف برای هر حساب، نگهبان و ماهِ شمسی.
 *
 * @property int $id
 * @property int $complex_id
 * @property int $complex_guard_id
 * @property int|null $user_id
 * @property string $period
 * @property int $score
 * @property string|null $comment
 */
class GuardRating extends Model
{
    use BelongsToComplex, NeverDeleted;

    protected $fillable = ['complex_guard_id', 'user_id', 'period', 'score', 'comment'];

    protected function casts(): array
    {
        return ['score' => 'integer'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
