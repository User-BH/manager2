<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * نام کاربری — شناسه‌ی ورودِ سوپر ادمین و حساب‌های آزمایشیِ Preview (مرحلهٔ ۱۳ · فاز ۱) و از «جزئیات ۸» (بندِ ۶) راهِ دومِ ورودِ همه‌ی
 * کاربران.
 *
 * با حرفِ لاتین شروع می‌شود، پس هیچ‌گاه شکلِ شماره‌ی موبایل ندارد و هیچ‌کدام جای دیگری تفسیر نمی‌شود. نوعِ شناسه را
 * خودِ درخواست صریح می‌گوید (`identifier_type`)؛ سرور از شکلِ ورودی حدس نمی‌زند.
 */
final class Username
{
    /** ۳ تا ۳۲ نویسه: حرفِ کوچکِ لاتین در آغاز، سپس حرف، رقم، نقطه یا زیرخط */
    public const PATTERN = '/^[a-z][a-z0-9._]{2,31}$/';

    /** نام کاربریِ خودِ کاربران («جزئیات ۸»، بندِ ۶): فقط حرفِ انگلیسی؛ بزرگ و کوچک یکی است */
    public const MEMBER_PATTERN = '/^[a-z]{4,32}$/';

    /** همان طول به نوشتار، برای پیام‌ها */
    public const MEMBER_LENGTH = '۴ تا ۳۲';

    /** نامی که خود را جای ساکنا یا مدیرِ سامانه جا می‌زند */
    public const RESERVED = [
        'admin', 'administrator', 'superadmin', 'root', 'system', 'support', 'help', 'security', 'moderator', 'owner', 'manager',
        'sakena', 'sakenaadmin', 'sakenasupport', 'sakenateam', 'official', 'test', 'demo', 'null', 'undefined',
    ];

    public static function normalize(?string $raw): string
    {
        return Str::lower(trim((string) $raw));
    }

    public static function isValid(?string $raw): bool
    {
        return preg_match(self::PATTERN, self::normalize($raw)) === 1;
    }
}
