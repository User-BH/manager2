<?php

namespace App\Services\Assistant\Understanding;

/** عددی که کاربر با واژه نوشته («واحد سه»، «پنج میلیون») یا با رقم؛ ورودی همیشه متنِ یکدست با رقمِ لاتین است. */
final class Numbers
{
    private const WORDS = [
        'یک' => 1, 'دو' => 2, 'سه' => 3, 'چهار' => 4, 'پنج' => 5, 'شش' => 6, 'شیش' => 6, 'هفت' => 7, 'هشت' => 8, 'نه' => 9, 'ده' => 10, 'یازده' => 11, 'دوازده' => 12, 'سیزده' => 13, 'چهارده' => 14,
        'پانزده' => 15, 'پونزده' => 15, 'شانزده' => 16, 'هفده' => 17, 'هجده' => 18, 'نوزده' => 19, 'بیست' => 20, 'سی' => 30, 'چهل' => 40, 'پنجاه' => 50, 'شصت' => 60, 'هفتاد' => 70, 'هشتاد' => 80,
        'نود' => 90, 'صد' => 100, 'دویست' => 200, 'سیصد' => 300, 'چهارصد' => 400, 'پانصد' => 500, 'پونصد' => 500,
    ];

    /** واژه‌ی عدد فقط کنارِ این‌ها عدد است؛ «نه»، «سی» و «ده» جای دیگر معنیِ خودشان را دارند */
    private const ORDINALS = ['اول' => 1, 'یکم' => 1, 'دوم' => 2, 'سوم' => 3, 'چهارم' => 4, 'پنجم' => 5, 'ششم' => 6, 'هفتم' => 7, 'هشتم' => 8, 'نهم' => 9, 'دهم' => 10, 'همکف' => 0];

    private const BEFORE = 'واحد|واحد شماره|طبقه|طبقه ی|بلوک|پلاک';

    private const AFTER = 'میلیارد|میلیون|ملیون|هزار|تا|تای|مورد|روز|روزه|ماه|ماهه|هفته|سال|ساله|نفر|متر|درصد';

    private const SCALE = ['میلیارد' => 1_000_000_000, 'میلیون' => 1_000_000, 'ملیون' => 1_000_000, 'هزار' => 1000];

    /** یک مبلغ یا اندازه در متن: ۱ عدد، ۲ مقیاس، ۳ یکا */
    public const AMOUNT = '(\d[\d,٬]*(?:[.٫]\d+)?)\s*(میلیارد|میلیون|ملیون|هزار)?\s*(تومان|تومن|ریال|متر|روز|نفر|درصد)?';

    public static function digits(string $text): string
    {
        $words = implode('|', array_keys(self::WORDS));
        $number = '((?:'.$words.')(?: و (?:'.$words.'))*)';
        $value = fn (string $said): int => (int) array_sum(array_map(fn (string $w): int => self::WORDS[$w] ?? 0, explode(' و ', $said)));

        $text = (string) preg_replace_callback('/(?<!\pL)('.self::BEFORE.')\s+'.$number.'(?!\pL)/u', fn (array $m): string => $m[1].' '.$value($m[2]), $text);

        $text = (string) preg_replace_callback('/(?<!\pL)(طبقه(?:\s*ی)?)\s+('.implode('|', array_keys(self::ORDINALS)).')(?!\pL)/u', fn (array $m): string => 'طبقه '.self::ORDINALS[$m[2]], $text);
        // «سه هزینه‌ی آخر»
        $text = (string) preg_replace_callback('/(?<!\pL)'.$number.'(?=\s+\S+(?:\s+\S+)?\s+(?:آخر|اخر|اخیر|اول|برتر)(?!\pL))/u', fn (array $m): string => (string) $value($m[1]), $text);

        return (string) preg_replace_callback('/(?<!\pL)'.$number.'(?=\s*(?:'.self::AFTER.')(?!\pL))/u', fn (array $m): string => (string) $value($m[1]), $text);
    }

    /** «۵ میلیون تومان» به یکای داده (ریال، متر، روز) */
    public static function amount(string $number, string $scale = '', string $unit = ''): float
    {
        $value = (float) strtr($number, [',' => '', '٬' => '', '٫' => '.']) * (self::SCALE[$scale] ?? 1);

        return in_array($unit, ['تومان', 'تومن'], true) ? $value * 10 : $value;
    }
}
