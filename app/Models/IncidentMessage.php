<?php

namespace App\Models;

use App\Models\Concerns\NeverDeleted;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * یک پیام در گفت‌وگوی حادثه یا شکایت (۱۶/۱۰). `member_id` عضوی است که گفت‌وگو با اوست؛ فقط او و مدیران می‌بینندش.
 *
 * @property int $id
 * @property int $incident_id
 * @property int|null $member_id
 * @property int|null $author_id
 * @property bool $by_manager
 * @property string|null $body
 * @property list<string>|null $tags
 * @property Carbon|null $created_at
 */
class IncidentMessage extends Model
{
    use NeverDeleted;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['by_manager' => 'boolean', 'tags' => 'array'];
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    /** @return BelongsTo<User, $this> */
    public function member(): BelongsTo
    {
        return $this->belongsTo(User::class, 'member_id');
    }
}
