<?php

namespace App\Support;

/**
 * متنِ صفحه‌های عمومی از `resources/content` («جزئیات ۷»، بندهای ۹ و ۱۰).
 *
 * همان فایل‌هایی که React نشان می‌دهد؛ Blade با این‌ها HTML ِ خواندنیِ خزنده، داده‌ی ساخت‌یافته، نقشه‌ی سایت و `llms.txt` را
 * می‌سازد تا هیچ‌کدام چیزی جز آنچه روی صفحه است نگویند.
 */
class PublicContent
{
    /** @return list<array{id: string, title: string, description: string, image: string, alt: string}> */
    public static function features(): array
    {
        return self::read('pages/features.json')['features'] ?? [];
    }

    /** @return list<array{image: string, title: string, description: string, tags: list<string>}> */
    public static function tour(): array
    {
        return self::read('pages/panel-tour.json')['items'] ?? [];
    }

    /** @return list<array{id: string, title: string, description: string}> */
    public static function demoCards(): array
    {
        return self::read('pages/demo.json')['cards'] ?? [];
    }

    /** @return list<array{id: string, title: string, entries: list<array{question: string, answer: string}>}> */
    public static function supportTopics(): array
    {
        return self::read('support-topics.json')['topics'] ?? [];
    }

    /** @return list<array{question: string, answer: string}> */
    public static function faq(): array
    {
        return collect(self::supportTopics())->firstWhere('id', 'faq')['entries'] ?? [];
    }

    /** `**پررنگ**` نشانه‌ی نمایشِ صفحه است، نه بخشی از متن */
    public static function plain(string $text): string
    {
        return str_replace('**', '', $text);
    }

    /** تاریخِ آخرین تغییرِ متنِ صفحه برای نقشه‌ی سایت؛ «امروز» خزنده را گمراه می‌کرد */
    public static function changedOn(string ...$files): string
    {
        $times = array_map(fn (string $f) => (int) @filemtime(resource_path("content/{$f}")), $files);

        return date('Y-m-d', max([...$times, 1]));
    }

    /** @return array<string, mixed> */
    private static function read(string $file): array
    {
        return json_decode((string) file_get_contents(resource_path("content/{$file}")), true) ?: [];
    }
}
