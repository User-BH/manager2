<?php

namespace App\Models;

use App\Models\Concerns\NeverDeleted;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * یک فایلِ پیامِ تیکت («جزئیات ۳»، بندِ ۵). مسیرِ دیسک هیچ‌وقت به پاسخ نمی‌رود؛ هر که پیام را می‌بیند فایلش را هم می‌بیند.
 *
 * @property int $id
 * @property int $support_ticket_message_id
 * @property string $path
 * @property string $name
 * @property int $size بایت
 * @property Carbon|null $created_at
 */
class SupportTicketFile extends Model
{
    use NeverDeleted;

    public const UPDATED_AT = null;

    protected $fillable = ['path', 'name', 'size'];

    protected $hidden = ['path'];

    /** @return BelongsTo<SupportTicketMessage, $this> */
    public function message(): BelongsTo
    {
        return $this->belongsTo(SupportTicketMessage::class, 'support_ticket_message_id');
    }
}
