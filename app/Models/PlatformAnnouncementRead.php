<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * خواندن یا حذفِ نمایشیِ اطلاعیه‌ی پلتفرم برای یک حساب.
 *
 * @property int $id
 * @property int $platform_announcement_id
 * @property int $user_id
 * @property Carbon|null $read_at
 * @property Carbon|null $hidden_at
 */
class PlatformAnnouncementRead extends Model
{
    public $timestamps = false;

    protected $fillable = ['platform_announcement_id', 'user_id', 'read_at', 'hidden_at'];

    protected function casts(): array
    {
        return ['read_at' => 'datetime', 'hidden_at' => 'datetime'];
    }
}
