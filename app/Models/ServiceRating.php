<?php

namespace App\Models;

use App\Models\Concerns\BelongsToComplex;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * امتیازِ یک حساب به یک سرویس در یک دوره‌ی شمسی (۱۴/۶؛ سندِ واحد ۶۴).
 *
 * @property int $id
 * @property int $complex_id
 * @property int $periodic_service_id
 * @property int|null $user_id
 * @property string $period
 * @property int $score
 * @property string|null $comment
 */
class ServiceRating extends Model
{
    use BelongsToComplex;

    protected $fillable = ['periodic_service_id', 'user_id', 'period', 'score', 'comment'];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
