<?php

namespace App\Services\Assistant\Dashboard;

/**
 * کاتالوگِ بخش‌ها (`resources/assistant/catalog.php`) و نمایه‌ی رابط (`resources/assistant/ui.json`)، آماده برای تطبیق.
 *
 * هر دو فایلِ ثابتِ همین نسخه‌اند؛ یک بار در هر پردازه خوانده و ریشه‌یابی می‌شوند.
 *
 * @phpstan-type Phrase list<string>
 * @phpstan-type Element array{label: string, hint: string|null, kind: string, path: string, words: list<string>}
 */
final class Catalog
{
    /** @var array<string, array<string, mixed>>|null */
    private static ?array $sections = null;

    /** @var array<string, list<Phrase>> */
    private static array $phrases = [];

    /** @var list<Element>|null */
    private static ?array $elements = null;

    /** @var array<string, string>|null نشانی ← ناحیه (shared، manager، platform) */
    private static ?array $areas = null;

    /** @var array<string, int> */
    private static array $frequency = [];

    /** @return array<string, array<string, mixed>> */
    public static function sections(): array
    {
        if (self::$sections === null) {
            self::$sections = require resource_path('assistant/catalog.php');
            foreach (self::$sections as $key => $section) {
                if (isset($section['same'])) {
                    self::$sections[$key] = self::$sections[$section['same']];
                }
            }
        }

        return self::$sections;
    }

    /** @return list<Phrase> عبارت‌های جداشده با «،» به شکلِ ریشه */
    public static function phrases(string $list): array
    {
        return self::$phrases[$list] ??= array_values(array_filter(array_map(Words::of(...), explode('،', $list))));
    }

    /**
     * بهترین عبارتِ یک فهرست که همه‌ی واژه‌هایش در پرسش هست؛ عبارتِ بلندتر دقیق‌تر است.
     *
     * @param  list<string>  $question
     */
    public static function score(string $list, array $question): int
    {
        $best = 0;
        foreach (self::phrases($list) as $phrase) {
            $size = count($phrase);
            $score = $size * 3 + ($size > 1 ? 1 : 0);
            if ($score > $best && Words::allIn($phrase, $question)) {
                $best = $score;
            }
        }

        return $best;
    }

    /** @return list<Element> */
    public static function elements(): array
    {
        self::load();

        return self::$elements ?? [];
    }

    public static function area(string $path): ?string
    {
        self::load();

        return self::$areas[$path] ?? null;
    }

    /** @return list<Element> */
    public static function onPage(string $path): array
    {
        return array_values(array_filter(self::elements(), fn (array $e): bool => $e['path'] === $path));
    }

    /** کم‌یاب بودنِ یک واژه در رابط: «جریمه» مهم‌تر از «واحد» است */
    public static function weight(string $word): float
    {
        self::load();

        return log((count(self::$elements ?? []) + 1) / ((self::$frequency[$word] ?? 0) + 1));
    }

    private static function load(): void
    {
        if (self::$elements !== null) {
            return;
        }
        self::$elements = [];
        self::$areas = [];
        /** @var list<array{path: string, area: string, items: array<string, list<array{0: string, 1?: string}>>}> $pages */
        $pages = json_decode((string) file_get_contents(resource_path('assistant/ui.json')), true, flags: JSON_THROW_ON_ERROR);
        foreach ($pages as $page) {
            // `/dashboard` ِ سوپر ادمین همان نشانیِ مشترک است
            self::$areas[$page['path']] ??= $page['area'];
            foreach ($page['items'] as $kind => $items) {
                foreach ($items as $item) {
                    $words = Words::of($item[0]);
                    foreach (array_unique($words) as $word) {
                        self::$frequency[$word] = (self::$frequency[$word] ?? 0) + 1;
                    }
                    self::$elements[] = ['label' => $item[0], 'hint' => $item[1] ?? null, 'kind' => $kind, 'path' => $page['path'], 'words' => $words];
                }
            }
        }
    }
}
