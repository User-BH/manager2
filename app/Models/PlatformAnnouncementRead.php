<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * خواندن یا حذفِ نمایشیِ اطلاعیه‌ی پلتفرم برای یک داشبوردِ یک حساب («جزئیات ۷»، بندِ ۵).
 *
 * @property int $id
 * @property int $platform_announcement_id
 * @property int $user_id
 * @property int $complex_id داشبوردی که در آن خوانده شد؛ صفر یعنی داشبوردِ اولیه
 * @property Carbon|null $read_at
 * @property Carbon|null $hidden_at
 */
class PlatformAnnouncementRead extends Model
{
    public $timestamps = false;

    protected $fillable = ['platform_announcement_id', 'user_id', 'complex_id', 'read_at', 'hidden_at'];

    protected function casts(): array
    {
        return ['read_at' => 'datetime', 'hidden_at' => 'datetime'];
    }
}
