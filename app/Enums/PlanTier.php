<?php

namespace App\Enums;

/**
 * سطحِ پلن — پایه، حرفه‌ای، پیشرفته (مرحلهٔ ۱۳ · فاز ۶؛ ایرادات ۱۰، بندهای ۱۱ و ۱۵؛ پرسشِ ت-۱۲).
 *
 * سطح جدا از نوعِ مجتمع و جدا از مدت است: «پلن» = یک سطح برای یک نوع، با قیمتِ هر واحد در ماه (`plans.unit_price`)؛
 * مدت‌ها و تخفیفشان در `UnitPricing` است. سطح canonical است و کد به آن تکیه می‌کند (کارت‌ها، «پیشرفته» ِ دستیار در ۱۳/۸).
 *
 * ⚠️ داده‌ی پیشین «سازمانی» نامیده می‌شد (`business`)؛ همان سطحِ سوم است و مهاجرت آن را `advanced` می‌گذارد.
 */
enum PlanTier: string
{
    case Basic = 'basic';

    case Professional = 'professional';

    case Advanced = 'advanced';

    public function label(): string
    {
        return match ($this) {
            self::Basic => 'پایه',
            self::Professional => 'حرفه‌ای',
            self::Advanced => 'پیشرفته',
        };
    }

    /** ترتیبِ کارت‌ها: پایه، حرفه‌ای، پیشرفته */
    public function rank(): int
    {
        return match ($this) {
            self::Basic => 1,
            self::Professional => 2,
            self::Advanced => 3,
        };
    }

    /**
     * سهمیه‌ی ماهانه‌ی پیامکِ مدیر («جزئیات ۴»، بندِ ۲): هر «یک» همان یک بار ارسالِ یک الگو به یک گروه است، نه یک
     * پیامکِ تک. پلنِ پایه پیامک ندارد (`Feature::Sms` قفل است).
     */
    public function smsReminderQuota(): int
    {
        return match ($this) {
            self::Basic => 0,
            self::Professional => 2,
            self::Advanced => 5,
        };
    }

    /** در هر پلن، روزی یک ارسال */
    public const SMS_DAILY_CAP = 1;

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
