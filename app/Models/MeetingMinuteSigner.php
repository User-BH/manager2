<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * کسی که مدیر برای تأییدِ صورت‌جلسه تعیین کرده (واحد ۸۱: «چه کسی مجاز است»).
 *
 * @property int $id
 * @property int $meeting_minute_id
 * @property int|null $user_id
 * @property string $name
 */
class MeetingMinuteSigner extends Model
{
    protected $fillable = ['meeting_minute_id', 'user_id', 'name'];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
