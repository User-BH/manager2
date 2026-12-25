<?php

namespace App\Support;

/**
 * رمزِ ورود با ایمیل (سندِ «اطلاعات کاربری»؛ مرحلهٔ ۱۶ · فاز ۴): دستِ‌کم ۸ نویسه‌ی انگلیسی. از «جزئیات ۱» (بندِ ۲۳)
 * ترکیبِ حرفِ کوچک و بزرگ، رقم و نماد پیشنهاد است نه شرط؛ ورود با ایمیل همیشه کدِ ایمیلی هم می‌خواهد.
 * همتای `emailPassword` در `validation.ts`.
 *
 * ⚠️ فقط نویسه‌های چاپیِ ASCII: رمزی با حرفِ فارسی روی صفحه‌کلیدِ دیگری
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
        return ['required', 'string', 'max:'.self::MAX, 'regex:'.self::PATTERN, 'min:'.self::MIN];
    }
}
