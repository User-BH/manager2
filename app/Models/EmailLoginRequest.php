<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * ایمیل و رمزی که کاربر برای «ورود با ایمیل» نوشته و هنوز با کدِ ایمیلی تأیید نشده (مرحلهٔ ۱۶ · فاز ۴).
 *
 * ⚠️ `BelongsToComplex` ندارد: مالِ حساب است، نه مجتمع. همیشه با `user_id = خودش` خوانده می‌شود. رمز فقط هش‌شده.
 *
 * @property int $id
 * @property int $user_id
 * @property string $email
 * @property string $password_hash
 * @property Carbon $expires_at
 */
class EmailLoginRequest extends Model
{
    /** عمرِ درخواست؛ کدِ ایمیلی خودش کوتاه‌تر است (`EmailCodes::TTL_SECONDS`) */
    public const TTL_MINUTES = 15;

    protected $fillable = ['user_id', 'email', 'password_hash', 'expires_at'];

    protected $hidden = ['password_hash'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime'];
    }
}
