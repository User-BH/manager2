<?php

namespace App\Support;

use Closure;

/**
 * رمزِ ورودِ کاربران («جزئیات ۱»، بندِ ۲۳؛ «جزئیات ۸»، بندِ ۶): دستِ‌کم ۸ نویسه‌ی انگلیسی. ترکیبِ حرفِ کوچک و بزرگ، رقم و نماد
 * پیشنهاد است نه شرط. چون ورود با رمز دیگر کدِ دومی ندارد، رمزهایی که در ثانیه‌ی اول حدس زده می‌شوند رد می‌شوند: خودِ نام کاربری،
 * یک نویسه‌ی تکراری، شمارشِ پشتِ‌هم و چند رمزِ معروف. طول و نویسه‌ها همتای `accountPassword` در
 * `credentialsSchema.ts` است.
 *
 * ⚠️ فقط نویسه‌های چاپیِ ASCII: رمزی با حرفِ فارسی روی صفحه‌کلیدِ دیگری
 * نوشتنی نیست. سقفِ ۷۲ از bcrypt است که بقیه را بی‌صدا دور می‌ریزد.
 */
final class StrongPassword
{
    public const PATTERN = '/^[\x21-\x7E]+$/';

    public const MIN = 8;

    public const MAX = 72;

    /** ترتیبِ صفحه‌کلید و شمارش؛ رمزی که تکه‌ای از این‌هاست حدس‌زدنی است */
    private const SEQUENCES = ['01234567890123456789', '98765432109876543210', 'abcdefghijklmnopqrstuvwxyz', 'qwertyuiopasdfghjklzxcvbnm'];

    private const COMMON = ['password', 'passw0rd', 'iloveyou', 'sakena', 'admin', 'welcome', 'qwerty'];

    /** @return list<mixed> */
    public static function rules(string $username = ''): array
    {
        return ['required', 'string', 'max:'.self::MAX, 'regex:'.self::PATTERN, 'min:'.self::MIN,
            function (string $attribute, mixed $value, Closure $fail) use ($username): void {
                if (is_string($value) && self::guessable($value, $username)) {
                    $fail('این رمز خیلی ساده است و زود حدس زده می‌شود؛ رمز دیگری بنویسید.');
                }
            }];
    }

    public static function guessable(string $password, string $username = ''): bool
    {
        $plain = strtolower($password);
        // «Ali1234» برای «ali»: رمز منهای نام کاربری هم سنجیده می‌شود
        $rest = $username === '' ? $plain : str_replace(strtolower($username), '', $plain);
        $letters = (string) preg_replace('/[^a-z]+/', '', $plain);

        return $rest === '' || count(array_unique(str_split($plain))) <= 2
            || in_array($letters, self::COMMON, true) && preg_match('/^[a-z]+\d{0,4}[!@#.]?$/', $plain) === 1
            || array_filter(self::SEQUENCES, fn (string $row): bool => str_contains($row, $rest)) !== [];
    }
}
