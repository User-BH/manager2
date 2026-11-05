<?php

namespace App\Models;

use App\Models\Concerns\NeverDeleted;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * تأییدِ داخلیِ یک نسخه با کدِ پیامکی (تصمیمِ د-۷) — امضای الکترونیکیِ قانونی نیست. لغو نمی‌شود؛ اصلاح یعنی نسخه‌ی تازه.
 *
 * @property int $id
 * @property int $meeting_minute_version_id
 * @property int|null $user_id
 * @property string $name
 * @property string|null $ip_address
 * @property Carbon $confirmed_at
 */
class MeetingMinuteConfirmation extends Model
{
    use NeverDeleted;

    protected $fillable = ['meeting_minute_version_id', 'user_id', 'name', 'ip_address', 'confirmed_at'];

    protected function casts(): array
    {
        return ['confirmed_at' => 'datetime'];
    }
}
