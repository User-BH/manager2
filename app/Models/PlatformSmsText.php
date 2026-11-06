<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * متنِ آماده‌ی ویرایش‌پذیر برای پیامکِ عمومی (۱۴/۸، د-۸). فقط فرم را پر می‌کند؛ کمپین متنِ لحظه‌ی ارسال را نگه می‌دارد.
 *
 * @property int $id
 * @property string $title
 * @property string $body
 * @property int|null $updated_by
 */
class PlatformSmsText extends Model
{
    protected $fillable = ['title', 'body', 'updated_by'];
}
