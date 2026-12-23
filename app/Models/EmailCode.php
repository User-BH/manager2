<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * کدِ یک‌بارمصرفِ ایمیلی (مرحلهٔ ۱۶ · فاز ۴) — هش‌شده؛ فقط `EmailCodes` می‌نویسد و می‌خواند.
 *
 * @property int $id
 * @property string $email
 * @property string $purpose
 * @property string $code_hash
 * @property int $attempts
 * @property Carbon $expires_at
 * @property Carbon|null $used_at
 */
class EmailCode extends Model
{
    protected $fillable = ['email', 'purpose', 'code_hash', 'attempts', 'expires_at', 'used_at'];

    protected $hidden = ['code_hash'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'used_at' => 'datetime', 'attempts' => 'integer'];
    }
}
