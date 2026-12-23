<?php

namespace App\Enums;

/**
 * نوعِ مشاع (۱۶/۱۰) — تصویرِ پیش‌فرض را تعیین می‌کند. سند: «اگر مدیر عکس نگذارد باید برای هر مشاع نسبت به متنش از قبل عکسی
 * وجود داشته باشد و خودِ سیستم آن را بگذارد»؛ پس نوع از نام حدس زده می‌شود و مدیر می‌تواند عوضش کند.
 */
enum AmenityKind: string
{
    case Pool = 'pool';
    case Sauna = 'sauna';
    case Gym = 'gym';
    case Hall = 'hall';
    case Roof = 'roof';
    case Bbq = 'bbq';
    case Meeting = 'meeting';
    case Playground = 'playground';
    case Sports = 'sports';
    case Parking = 'parking';
    case Cinema = 'cinema';
    case Library = 'library';
    case Guest = 'guest';
    case Laundry = 'laundry';
    case Garden = 'garden';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Pool => 'استخر',
            self::Sauna => 'سونا و جکوزی',
            self::Gym => 'باشگاه و سالنِ بدنسازی',
            self::Hall => 'سالنِ اجتماعات',
            self::Roof => 'روف‌گاردن',
            self::Bbq => 'باربیکیو و آلاچیق',
            self::Meeting => 'اتاقِ جلسه و کار',
            self::Playground => 'زمینِ بازیِ کودک',
            self::Sports => 'زمینِ ورزشی',
            self::Parking => 'پارکینگِ مهمان',
            self::Cinema => 'سینمای خانگی و اتاقِ بازی',
            self::Library => 'کتابخانه و سالنِ مطالعه',
            self::Guest => 'سوئیتِ مهمان',
            self::Laundry => 'رخت‌شوی‌خانه',
            self::Garden => 'باغ و فضای سبز',
            self::Other => 'سایر',
        };
    }

    /** ترتیب مهم است: «سالنِ بدنسازی» باشگاه است، نه سالنِ اجتماعات */
    private const WORDS = [
        'pool' => ['استخر', 'شنا'],
        'sauna' => ['سونا', 'جکوزی', 'ماساژ', 'حمام'],
        'gym' => ['باشگاه', 'بدنسازی', 'بدن سازی', 'یوگا', 'فیتنس', 'ورزش'],
        'roof' => ['روف', 'پشت بام', 'پشت‌بام', 'بام'],
        'bbq' => ['باربیکیو', 'کباب', 'الاچیق'],
        'cinema' => ['سینما', 'بیلیارد', 'گیم', 'پلی استیشن', 'اتاق بازی'],
        'playground' => ['کودک', 'بچه', 'شهربازی', 'زمین بازی'],
        'sports' => ['فوتبال', 'فوتسال', 'والیبال', 'بسکتبال', 'تنیس', 'پینگ پنگ', 'زمین'],
        'parking' => ['پارکینگ'],
        'library' => ['کتابخانه', 'مطالعه'],
        'meeting' => ['جلسه', 'کنفرانس', 'کار اشتراکی', 'دفتر'],
        'guest' => ['سوییت', 'سوئیت', 'مهمان'],
        'laundry' => ['رخت', 'لباسشویی', 'لاندری', 'خشکشویی'],
        'hall' => ['سالن', 'اجتماعات', 'لابی', 'تالار'],
        'garden' => ['باغ', 'حیاط', 'فضای سبز'],
    ];

    public static function guess(string $name): self
    {
        // «آ» و «ا» و نیم‌فاصله در نوشته‌ی مدیران یکی نیست
        $text = str_replace(['آ', "\u{200C}"], ['ا', ' '], $name);
        foreach (self::WORDS as $kind => $words) {
            foreach ($words as $word) {
                if (mb_stripos($text, str_replace(["\u{200C}"], [' '], $word)) !== false) {
                    return self::from($kind);
                }
            }
        }

        return self::Other;
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(fn (self $c) => ['value' => $c->value, 'label' => $c->label()], self::cases());
    }
}
