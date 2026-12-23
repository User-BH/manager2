<?php

namespace App\Support;

use Illuminate\Validation\Rules\Password;

/**
 * رمزِ ورود با ایمیل (سندِ «اطلاعات کاربری»؛ مرحلهٔ ۱۶ · فاز ۴): دستِ‌کم ۸ نویسه، با حرفِ کوچک و بزرگِ انگلیسی، رقم و نماد.
 * همتای `emailPassword` در `validation.ts`.
 *
 * ⚠️ فقط نویسه‌های چاپیِ ASCII: `mixedCase` ِ لاراول هر الفبایی را می‌پذیرد، و رمزی با حرفِ فارسی روی صفحه‌کلیدِ دیگری
 * نوشتنی نیست. سقفِ ۷۲ از bcrypt است که بقیه را بی‌صدا دور می‌ریزد.
 */
final class StrongPassword
{
    public const PATTERN = '/^[\x21-\x7E]+$/';

    public const MIN = 8;

    public const MAX = 72;

    /** @return list<mixed> */
    public static function rules(): array
    {
        return ['required', 'string', 'max:'.self::MAX, 'regex:'.self::PATTERN, Password::min(self::MIN)->mixedCase()->numbers()->symbols()];
    }
}
