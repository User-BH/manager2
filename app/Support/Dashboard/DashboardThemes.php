<?php

namespace App\Support\Dashboard;

/**
 * تم‌های «تنظیمات داشبورد» (مرحلهٔ ۱۶ · فاز ۵؛ همه‌ی سندها: «تم و رنگِ کل داشبورد، تقویم، پیام‌رسان و دستیار هوش مصنوعی»).
 *
 * هر سطح یک رنگ و یک پس‌زمینه دارد. رنگ‌ها فهرستِ ثابت‌اند، نه انتخابگرِ آزاد: هر کدام در `app.css` ده سایه دارد که متنِ
 * سفید رویش خواناست (`designTokens.test.ts`) — رنگِ دلخواه دکمه‌ی ناخوانا می‌ساخت. روشن و تاریک همان دکمه‌ی نوارِ بالا است.
 */
final class DashboardThemes
{
    public const SURFACES = [
        'dashboard' => 'کل داشبورد',
        'calendar' => 'تقویم',
        'messenger' => 'پیام‌رسان',
        'assistant' => 'دستیار هوش مصنوعی',
    ];

    public const ACCENTS = [
        'sakena' => 'سبز ساکنا',
        'ocean' => 'آبی اقیانوس',
        'indigo' => 'نیلی',
        'violet' => 'بنفش',
        'rose' => 'سرخابی',
        'crimson' => 'قرمز',
        'amber' => 'قهوه‌ای کهربا',
        'slate' => 'خاکستری',
    ];

    public const BACKGROUNDS = [
        'plain' => 'ساده',
        'tinted' => 'هم‌رنگ تم',
    ];

    public const DEFAULT_ACCENT = 'sakena';

    public const DEFAULT_BACKGROUND = 'plain';

    /**
     * ذخیره‌شده را با فهرستِ امروز می‌سنجد: سطح یا رنگی که دیگر نیست بی‌صدا پیش‌فرض می‌شود.
     *
     * @param  array<string, mixed>|null  $stored
     * @return array<string, array{accent: string, background: string}>
     */
    public static function resolve(?array $stored): array
    {
        $themes = [];
        foreach (array_keys(self::SURFACES) as $surface) {
            $theme = is_array($stored[$surface] ?? null) ? $stored[$surface] : [];
            $accent = $theme['accent'] ?? null;
            $background = $theme['background'] ?? null;
            $themes[$surface] = [
                'accent' => is_string($accent) && isset(self::ACCENTS[$accent]) ? $accent : self::DEFAULT_ACCENT,
                'background' => is_string($background) && isset(self::BACKGROUNDS[$background]) ? $background : self::DEFAULT_BACKGROUND,
            ];
        }

        return $themes;
    }
}
