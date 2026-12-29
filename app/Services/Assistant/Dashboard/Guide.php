<?php

namespace App\Services\Assistant\Dashboard;

use App\Services\Assistant\ToolResult;

/**
 * راهنمای رابط: هر بخش، صفحه، دکمه، فیلد، ستون و کارتی که همین حساب می‌بیند («جزئیات ۵»، بندِ ۱۵).
 *
 * نوشته‌ها از خودِ رابط‌اند (`Catalog::elements`، ساخته‌ی scripts/assistant-index.mjs)، پس نامِ دکمه‌ای که دستیار می‌گوید همان است که
 * کاربر روی صفحه می‌بیند.
 *
 * @phpstan-import-type Element from Catalog
 */
final class Guide
{
    private const KINDS = ['field' => 'فیلد', 'button' => 'دکمه‌ی', 'column' => 'ستون', 'heading' => 'بخش', 'part' => 'بخش', 'option' => 'گزینه‌ی', 'text' => 'نوشته‌ی'];

    /** نوشته‌هایی که در همه‌ی صفحه‌ها هستند و چیزی از این صفحه نمی‌گویند */
    private const COMMON = ['حذف', 'ویرایش', 'انصراف', 'بستن', 'بازگشت', 'دانلود', 'کپی', 'حذف کن', 'بله', 'تلاش دوباره', 'جستجو', 'باز کن', 'لغو', 'قبلی', 'بعدی', 'امروز', 'تایید', 'رد', 'برداشتن', 'فیلتر', 'جزئیات', 'خواندن', 'دیدن'];

    /** دکمه‌ای که کارِ صفحه را تمام می‌کند */
    private const FINISH = '/^(?:ذخیره|ثبت|صدور|ایجاد|ارسال|فرستادن|انتشار|ساخت|پرداخت|درخواست|اعمال|رزرو)/u';

    /**
     * @param  array<string, Section>  $sections
     * @param  list<string>  $words
     */
    public function how(array $sections, array $words): ?ToolResult
    {
        [$score, $answer] = $this->task($sections, $words);

        $closest = $this->closest($sections, $words);
        // جز نامِ خودِ بخش چیزی گفته نشده
        if ($score <= 0 && $closest !== null && array_diff($words, Words::of($closest->title)) === []) {
            return $this->about($closest);
        }

        // کاری که عبارتِ آماده ندارد: دکمه یا فیلدی با همین واژه‌ها، وگرنه خودِ بخش
        return $score > 0 && $answer !== null ? $answer() : $this->element($sections, $words, 0.75) ?? $this->about($closest);
    }

    /**
     * نزدیک‌ترین کار به پرسش و امتیازش؛ صفر یعنی هیچ.
     *
     * @param  array<string, Section>  $sections
     * @param  list<string>  $words
     * @return array{0: float, 1: (callable(): ToolResult)|null}
     */
    public function task(array $sections, array $words): array
    {
        $best = [0.0, null];
        foreach ($sections as $section) {
            $context = $section->score($words) * 0.3;
            foreach ($section->asks as [$phrases, $answer, $path]) {
                $match = Catalog::score($phrases, $words);
                if ($match > 6 && $match * 1.15 + $context > $best[0]) {
                    $best = [$match * 1.15 + $context, fn (): ToolResult => $this->told($section, $answer, $path)];
                }
            }
            $own = Words::of($section->title);
            foreach ($section->pages as $path => [$title, $phrases]) {
                $match = Catalog::score($phrases, $words);
                // نامِ خودِ بخش کار نیست: «سرویس دوره‌ای تعریف کنم» صفحه‌ی ساختن است، نه صفحه‌ی اول
                $names = $title === $section->title && $this->onlyNames($phrases, $words, $own);
                if ($match > 3 && $match + $context > $best[0] && ! $names) {
                    $best = [$match + $context, fn (): ToolResult => $this->steps($section, $path, $title)];
                }
            }
        }

        return $best;
    }

    /**
     * @param  list<string>  $words
     * @param  list<string>  $name
     */
    private function onlyNames(string $phrases, array $words, array $name): bool
    {
        foreach (Catalog::phrases($phrases) as $phrase) {
            if (Words::allIn($phrase, $words) && array_diff($phrase, $name) !== []) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  array<string, Section>  $sections
     * @param  list<string>  $words
     */
    public function explain(array $sections, array $words, bool $element): ?ToolResult
    {
        if ($element && ($found = $this->element($sections, $words, 0.6)) !== null) {
            return $found;
        }
        $best = null;
        $score = 6;
        foreach ($sections as $section) {
            foreach ($section->asks as [$phrases, $answer, $path]) {
                if (($match = Catalog::score($phrases, $words)) > $score) {
                    [$best, $score] = [$this->told($section, $answer, $path), $match];
                }
            }
        }
        $closest = $this->closest($sections, $words);
        // همه‌ی واژه‌ها نامِ خودِ بخش‌اند: پرسش درباره‌ی بخش است، نه چیزی درونش
        $whole = $closest !== null && array_diff($words, ...Catalog::phrases($closest->words)) === [];

        return $best ?? ($whole ? $this->about($closest) : $this->element($sections, $words, 0.7) ?? $this->about($closest));
    }

    public function about(?Section $section): ?ToolResult
    {
        if ($section === null) {
            return null;
        }
        $tasks = [];
        foreach ($section->pages as $path => [$title]) {
            if ($title !== $section->title && ! str_contains($path, ':')) {
                $tasks[] = $title;
            }
        }
        $result = ToolResult::guide('«'.$section->title.'»', [$section->about, ...($tasks === [] ? [] : ['در این بخش: '.implode('، ', array_slice($tasks, 0, 8)).'.'])]);

        return $section->home === null ? $result : $result->linked('باز کردن «'.$section->title.'»', Section::reachable($section->home));
    }

    /**
     * دکمه، فیلد، ستون یا کارتی که بیشترِ واژه‌های پرسش را دارد.
     *
     * @param  array<string, Section>  $sections
     * @param  list<string>  $words
     */
    public function element(array $sections, array $words, float $needed): ?ToolResult
    {
        // نامِ خودِ بخش دنبالِ صفحه می‌گردد، بقیه دنبالِ دکمه
        $words = array_values(array_diff($words, ['من']));
        $total = array_sum(array_map(Catalog::weight(...), $words));
        if ($total <= 0) {
            return null;
        }
        $places = $this->places($sections);
        $found = [];
        foreach (Catalog::elements() as $element) {
            $place = $places[$element['path']] ?? null;
            if ($place === null || $element['words'] === [] || $element['kind'] === 'text' || $element['kind'] === 'option') {
                continue;
            }
            $hit = 0.0;
            $matched = 0;
            foreach ($words as $word) {
                if (Words::has($word, $element['words'])) {
                    $hit += Catalog::weight($word);
                    $matched++;
                } elseif (Words::has($word, $place['words'])) {
                    $hit += Catalog::weight($word) * 0.8;
                }
            }
            if ($matched === 0 || $hit / $total < $needed) {
                continue;
            }
            // برچسبِ کوتاهِ هم‌نام بهتر از جمله‌ی بلندی است که همان واژه را هم دارد
            $found[] = [$hit / $total + $matched / max(count($element['words']), $matched) + ($element['hint'] !== null ? 0.05 : 0), $element];
        }
        if ($found === []) {
            return null;
        }
        usort($found, fn (array $a, array $b): int => $b[0] <=> $a[0]);
        /** @var Element $element */
        $element = $found[0][1];
        $label = $this->plain($element['label']);

        $same = array_values(array_filter($found, fn (array $row): bool => $this->plain($row[1]['label']) === $label));
        $titles = array_values(array_unique(array_map(fn (array $row): string => $places[$row[1]['path']]['title'], $same)));

        $details = [];
        if ($element['hint'] !== null) {
            $details[] = $this->plain($element['hint']);
        }
        $details[] = $places[$element['path']]['about'];
        $result = ToolResult::guide((self::KINDS[$element['kind']] ?? 'بخش').' «'.$label.'» در '.implode('، ', array_map(fn (string $t): string => '«'.$t.'»', array_slice($titles, 0, 4))).' است.', $details);
        // «ویرایش قبض» بی انتخابِ خودِ قبض باز نمی‌شود؛ تا صفحه‌ی مستقیمی هست همان می‌آید
        $direct = array_values(array_filter($same, fn (array $row): bool => Section::reachable($row[1]['path']) === $row[1]['path'] || $row[1]['path'] === Section::reachable($row[1]['path']).'/*'));
        foreach (array_slice($direct === [] ? $same : $direct, 0, 3) as [, $row]) {
            $result = $result->linked('باز کردن «'.$places[$row['path']]['title'].'»', Section::reachable($row['path']), str_contains($row['label'], '…') ? null : $label);
        }

        return $result;
    }

    /**
     * نزدیک‌ترین بخش به پرسش.
     *
     * @param  array<string, Section>  $sections
     * @param  list<string>  $words
     */
    public function closest(array $sections, array $words): ?Section
    {
        $best = null;
        $score = 0;
        foreach ($sections as $section) {
            $match = $section->score($words);
            if ($match > $score) {
                [$best, $score] = [$section, $match];
            }
        }

        return $best;
    }

    /**
     * @param  list<string>  $words
     * @return array{0: int, 1: ToolResult|null} قاعده‌ی آماده‌ی یک بخش و امتیازش
     */
    public function rule(Section $section, array $words): array
    {
        $best = [0, null];
        foreach ($section->asks as [$phrases, $answer, $path]) {
            $match = Catalog::score($phrases, $words);
            if ($match > max(6, $best[0])) {
                $best = [$match, $this->told($section, $answer, $path)];
            }
        }

        return $best;
    }

    private function told(Section $section, string $answer, string $path): ToolResult
    {
        $title = $section->pages[$path][0] ?? $section->title;

        return ToolResult::guide($answer)->linked('باز کردن «'.$title.'»', Section::reachable($path));
    }

    /** گام‌های یک صفحه از روی فیلدها و دکمه‌های واقعیِ خودش */
    private function steps(Section $section, string $path, string $title): ToolResult
    {
        $elements = Catalog::onPage($path);
        $labels = fn (string $kind): array => array_values(array_unique(array_filter(
            array_map(fn (array $e): string => $this->plain($e['label']), array_filter($elements, fn (array $e): bool => $e['kind'] === $kind && ! str_contains($e['label'], '…'))),
            fn (string $label): bool => $label !== '' && mb_strlen($label) <= 60 && ! str_contains($label, 'رها کنید') && ! in_array($label, self::COMMON, true),
        )));

        $reachable = Section::reachable($path);
        $where = $title === $section->title ? '«'.$title.'»' : '«'.$section->title.'» ← «'.$title.'»';
        $details = ['از منو به '.$where.' بروید.'];
        if (str_contains($path, ':') && $reachable !== $path) {
            $details[] = 'مورد دلخواه را از فهرست باز کنید.';
        }

        if (isset($section->how[$path])) {
            return ToolResult::guide('راه انجامش: '.$where, [...$details, $section->how[$path]])->linked('باز کردن «'.$title.'»', $reachable);
        }

        $edit = str_contains($path, 'edit') || str_contains($path, ':');
        $finish = array_values(array_filter($labels('button'), fn (string $label): bool => preg_match(self::FINISH, $label) === 1 && ! str_contains($label, '·')));
        $fields = $labels('field');
        if (count($fields) >= 2) {
            $details[] = 'این‌ها را پر کنید: '.implode('، ', array_slice($fields, 0, 14)).'.';
        }
        if ($finish !== []) {
            // «ذخیره‌ی تغییرات / صدور قبض»: یک دکمه با دو نام، برای ویرایش و ساختن
            $names = array_map(function (string $label) use ($edit): string {
                $both = explode(' / ', $label);

                return count($both) === 2 ? ($edit === str_starts_with($both[0], 'ذخیره') ? $both[0] : $both[1]) : $label;
            }, array_slice($finish, 0, 2));
            $details[] = (count($fields) >= 2 ? 'در پایان ' : '').implode(' یا ', array_map(fn (string $n): string => '«'.$n.'»', array_unique($names))).' را بزنید.';
        }
        if (count($fields) < 2 && $finish === []) {
            $details[] = $section->about;
        }

        return ToolResult::guide('راه انجامش: '.$where, $details)->linked('باز کردن «'.$title.'»', $reachable);
    }

    /**
     * صفحه‌هایی که این حساب می‌بیند، با نام و واژه‌های بخششان.
     *
     * @param  array<string, Section>  $sections
     * @return array<string, array{title: string, about: string, words: list<string>}>
     */
    private function places(array $sections): array
    {
        $places = [];
        foreach ($sections as $section) {
            if (! $section->open()) {
                continue;
            }
            foreach ($section->pages as $path => [$title, $phrases]) {
                $places[$path] ??= ['title' => $title, 'about' => $section->about, 'words' => array_merge(Words::of($section->title), Words::of($title))];
            }
        }

        return $places;
    }

    private function plain(string $text): string
    {
        return trim((string) preg_replace('/\s*…\s*$|\s*\(\s*\)|^\s*·\s*|\s*·\s*$/u', '', $text));
    }
}
