<?php

namespace App\Support;

/**
 * پولِ خودِ سامانه (پلن، اشتراک، خرید): در دیتابیس و درگاه تومان است و همه‌جا **ریال** نشان داده می‌شود («جزئیات ۳»، بندِ ۹).
 */
final class PlatformMoney
{
    public const RIALS = 10;

    /** عددِ ریالیِ آماده‌ی نمایش، بی واژه‌ی «ریال» */
    public static function label(float|int|string|null $toman): string
    {
        return Jalali::money((float) $toman * self::RIALS);
    }
}
