<?php

namespace App\Models;

use App\Models\Concerns\NeverDeleted;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * یک پیام در گفت‌وگوی تیکت (۱۴/۴): پاسخ، یادداشتِ داخلی یا رویداد.
 *
 * @property int $id
 * @property int $support_ticket_id
 * @property int|null $author_id
 * @property string $kind
 * @property string $visibility
 * @property bool $from_staff
 * @property string|null $body
 * @property array<string, string>|null $meta
 * @property string|null $attachment_path تک‌تصویرِ پیام‌های پیش از «جزئیات ۳»؛ تازه‌ها در `files`
 * @property string|null $attachment_name
 * @property Carbon|null $created_at
 */
class SupportTicketMessage extends Model
{
    use NeverDeleted;

    public const REPLY = 'reply';

    public const NOTE = 'note';

    public const EVENT = 'event';

    public const PUBLIC = 'public';

    public const INTERNAL = 'internal';

    protected $fillable = ['support_ticket_id', 'author_id', 'kind', 'visibility', 'from_staff', 'body', 'meta', 'attachment_path', 'attachment_name'];

    protected function casts(): array
    {
        return ['from_staff' => 'boolean', 'meta' => 'array'];
    }

    /** @return HasMany<SupportTicketFile, $this> */
    public function files(): HasMany
    {
        return $this->hasMany(SupportTicketFile::class)->orderBy('id');
    }

    /** @return BelongsTo<SupportTicket, $this> */
    public function ticket(): BelongsTo
    {
        return $this->belongsTo(SupportTicket::class, 'support_ticket_id');
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }
}
