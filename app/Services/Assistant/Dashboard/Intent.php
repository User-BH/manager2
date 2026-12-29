<?php

namespace App\Services\Assistant\Dashboard;

/** پرسش چه می‌خواهد: راهِ انجامِ کار، معنیِ یک چیز، باز کردنِ صفحه، یا داده؟ */
enum Intent
{
    /** «چطور قبض صادر کنم؟»، «کجا رسید ثبت کنم؟» */
    case How;

    /** «دکمه‌ی … چه کار می‌کند؟»، «فرق … و … چیست؟» */
    case Explain;

    /** «صفحه‌ی قراردادها را باز کن» */
    case Open;

    case Data;

    private const HOW = '/(?<!\pL)(?:چطور|چطوری|چگونه|چجوری|چه جوری|چه طور|نحوه|طریقه|راهنما\S*|اموزش|مراحل|بلد نیستم|از چه راهی)(?!\pL)/u';

    /** کارِ اول‌شخص بی «چطور»: «می‌خواهم مدیر اضافه کنم»، «کجا رسید بگذارم» */
    private const WANT = '/(?<!\pL)(?:کنم|بکنم|بزنم|بدهم|بدم|بسازم|بگیرم|بفرستم|بخرم|بپردازم|بنویسم|بذارم|بگذارم|ببرم|بردارم|بیارم|بیاورم)(?!\pL)/u';

    private const ELEMENT = '/(?<!\pL)(?:دکمه|فیلد|گزینه|کادر|ستون|تب|منوی|ایکن|ایکون)(?!\pL)/u';

    private const MEANING = '/(?:یعنی چ|چه معنی|معنی|به چه درد|چه کاری|چیکار|چه کار|کاربرد|منظور|توضیح بده|توضیح بد|فرق|تفاوت|برای چیه|برای چی(?!\pL)|برای چیست|چه چیزهایی|چه امکانات|به چه کار|چه فایده|چه می شود|چی میشه|چه میشود)/u';

    /** پرسشِ عدد و شخص، حتی با فعلِ اول‌شخص: «چقدر باید پرداخت کنم؟» */
    private const VALUE = '/(?<!\pL)(?:چقدر|چقد|چند|چه مبلغ|کیست|کیه|چه کسی|کی است|بدانم|بدونم)(?!\pL)/u';

    private const OPEN = '/(?:باز کن|بازش کن|برو به|برو تو|ببر به|منو ببر|مرا ببر|وارد شو|صفحه\S* .* (?:را|رو) (?:بیار|نشان بده|باز))/u';

    public static function of(string $text): self
    {
        $text = Words::letters($text);

        return match (true) {
            preg_match(self::OPEN, $text) === 1 => self::Open,
            preg_match(self::HOW, $text) === 1 => self::How,
            preg_match(self::MEANING, $text) === 1, preg_match(self::ELEMENT, $text) === 1 => self::Explain,
            preg_match(self::WANT, $text) === 1 && preg_match(self::VALUE, $text) !== 1 => self::How,
            default => self::Data,
        };
    }
}
