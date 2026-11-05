<?php

namespace App\Models;

use App\Models\Concerns\NeverDeleted;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * یک نسخه از متنِ صورت‌جلسه (مدیر ۲۱.۳). پس از انتشار تغییر نمی‌کند؛ تأییدها به همین نسخه چسبیده‌اند.
 *
 * @property int $id
 * @property int $meeting_minute_id
 * @property int $number
 * @property string $title
 * @property Carbon $held_on
 * @property string|null $location
 * @property string|null $attendees
 * @property string|null $agenda
 * @property string|null $summary
 * @property string $body
 * @property string|null $decisions
 * @property string|null $change_note
 * @property string|null $file_path
 * @property string|null $file_name
 * @property int|null $created_by
 * @property Carbon|null $created_at
 */
class MeetingMinuteVersion extends Model
{
    use NeverDeleted;

    protected $fillable = ['meeting_minute_id', 'number', 'title', 'held_on', 'location', 'attendees', 'agenda', 'summary', 'body', 'decisions', 'change_note', 'file_path', 'file_name', 'created_by'];

    protected function casts(): array
    {
        return ['held_on' => 'date', 'number' => 'integer'];
    }

    /** @return HasMany<MeetingMinuteConfirmation, $this> */
    public function confirmations(): HasMany
    {
        return $this->hasMany(MeetingMinuteConfirmation::class);
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
