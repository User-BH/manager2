<?php

namespace App\Enums;

/**
 * سطحِ پلن — پایه، حرفه‌ای، پیشرفته (مرحلهٔ ۱۳ · فاز ۶؛ ایرادات ۱۰، بندهای ۱۱ و ۱۵؛ پرسشِ ت-۱۲).
 *
 * سطح جدا از نوعِ مجتمع و جدا از مدت است: «پلن» = یک سطح برای یک نوع (یا هر دو)، و قیمتِ هر مدت ردیفِ خودش را در
 * `plan_prices` دارد. نامِ نمایشیِ پلن را سوپر ادمین می‌گذارد؛ سطح canonical است و کد به آن تکیه می‌کند (کارت‌ها،
 * «پیشرفته» ِ دستیار در ۱۳/۸).
 *
 * ⚠️ داده‌ی پیشین «سازمانی» نامیده می‌شد (`business`)؛ همان سطحِ سوم است و مهاجرت آن را `advanced` می‌گذارد.
 */
enum PlanTier: string
{
    case Basic = 'basic';

    case Professional = 'professional';

    case Advanced = 'advanced';

    /** مدت‌های قابلِ خرید، به ماه (بندِ ۱۶). قیمتِ هر کدام را سوپر ادمین می‌گذارد؛ مدتِ بی‌قیمت خریدنی نیست. */
    /**
     * مدت‌های قابلِ خرید (۱۳/۶؛ از ۱۵/۳ هشت مدت، تصمیمِ ت-۱ ِ `docs/STAGE15_ROADMAP.md`). مدتی که سوپر ادمین هنوز قیمتش را
     * ثبت نکرده خریدنی نیست (`Plan::priceFor`)؛ قیمت هرگز حدس زده نمی‌شود.
     */
    public const DURATIONS = [1, 2, 3, 6, 12, 18, 24, 30];

    public function label(): string
    {
        return match ($this) {
            self::Basic => 'پایه',
            self::Professional => 'حرفه‌ای',
            self::Advanced => 'پیشرفته',
        };
    }

    /** عنوانِ کوتاهِ کارت (سندِ اولیه ۷؛ ۱۴/۱۰) */
    public function tagline(): string
    {
        return match ($this) {
            self::Basic => 'مدیریت ضروری مجتمع',
            self::Professional => 'مدیریت هوشمندتر و امکانات بیشتر',
            self::Advanced => 'تمام امکانات ساکنا',
        };
    }

    /** توضیحِ پیش‌فرضِ کارت تا وقتی سوپر ادمین متنِ خودش را ننوشته است (سندِ اولیه ۷؛ ۱۴/۱۰) */
    public function cardDescription(): string
    {
        return match ($this) {
            self::Basic => 'ابزارهای اصلی برای مدیریت روزمره مجتمع، ارتباط با ساکنان و پیگیری امور جاری.',
            self::Professional => 'امکانات پلن پایه به‌علاوه ابزارهای توسعه‌یافته برای برنامه‌ریزی، مدیریت مالی و ارتباطات.',
            self::Advanced => 'مجموعه کامل قابلیت‌های ارائه‌شده در محصول، همراه با ابزارهای پیشرفته گزارش‌گیری و پشتیبانی هوشمند.',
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
     * سهمیه‌ی ماهانه‌ی پیامکِ یادآوریِ شارژ (تصمیمِ د-۲): هر «یک» همان یک بار ارسالِ یادآوری به ساکنان است، نه یک
     * پیامکِ تک. null یعنی بی‌سقفِ پلن — با سقفِ فنیِ ضدِ سوءاستفاده‌ی `SMS_DAILY_CAP`، که روی کارت هم نوشته می‌شود.
     * اجرای سهمیه‌ی چندباره در ۱۴/۸ است؛ تا آن زمان همان یک بار در ماه ِ امروز برای همه.
     */
    public function smsReminderQuota(): ?int
    {
        return match ($this) {
            self::Basic => 1,
            self::Professional => 3,
            self::Advanced => null,
        };
    }

    /** سقفِ فنیِ «بی‌محدودیت»: یک ارسال در روز، تا ساکن هر ساعت پیامک نگیرد */
    public const SMS_DAILY_CAP = 1;

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
