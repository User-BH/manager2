<?php

namespace App\Services\Assistant\Dashboard;

use App\Services\Assistant\AssistantContext;
use App\Services\Assistant\Period;
use App\Services\Assistant\Question;
use App\Services\Assistant\ToolResult;
use App\Support\Digits;
use App\Support\Jalali;

/**
 * داده‌ی زنده‌ی یک بخش از روی توصیفِ کاتالوگ: عددهای بالای صفحه، ردیف‌ها با ستون‌هایشان، فرمِ اطلاعات — همان که صفحه می‌گیرد
 * (`PageReader`). واژه‌های اضافه‌ی پرسش («سرویسِ آسانسور»، «واحدِ ۳») ردیف‌ها را صاف می‌کنند.
 */
final class SectionData
{
    private const ROWS = 10;

    /** برای فهرستِ صفحه‌بندی‌شده‌ای که جست‌وجوی سرور ندارد */
    private const PAGES = 5;

    /** فعل‌ها و واژه‌های عمومیِ پرسش که نامِ هیچ ردیفی نیستند */
    private const GENERAL = ['دیدن', 'ایجاد', 'تغییر', 'حذف', 'ارسال', 'خرید', 'بیشترین', 'کمترین', 'اخرین', 'اولین', 'گران', 'ارزان', 'میانگین', 'ساعت', 'روز', 'تاریخ', 'زمان', 'ماه', 'سال', 'هفته', 'امروز', 'فردا', 'دیروز', 'گذشته', 'اینده', 'جار', 'قبل', 'بعد', 'مجتمع', 'واحد',
        'نفر', 'فعال', 'مبلغ', 'خوانده', 'نشده', 'مانده', 'باق', 'اطلاع', 'مشخص', 'تلفن', 'ریال', 'تومان', 'بد', 'مهلت', 'پلتفرم', 'کاربر', 'عضو', 'کسی', 'کس', 'دارند', 'هستن', 'نام', 'نوع', 'امتیاز', 'محل', 'شمار', 'شماره', 'باز', 'بسته', 'کل', 'موجود', 'برا', 'خال', 'پر', 'انتظار', 'منتظر', 'من', 'سایت', 'گرفتن', 'خروج', 'صدور', 'بیپاسخ', 'پاسخ'];

    /** واژه‌هایی که در متنِ ردیف‌ها هم می‌آیند ولی حالتِ ردیف نیستند */
    private const MEASURES = ['واحد', 'مجتمع', 'نام', 'شمار', 'شماره', 'تلفن', 'مبلغ', 'روز', 'ساعت', 'ماه', 'سال', 'هفته', 'تاریخ', 'زمان', 'نوع', 'محل', 'امروز', 'ریال', 'کل', 'ثبت', 'پرداخت', 'بیشترین', 'کمترین', 'اخرین', 'من'];

    /** پاسخِ آخر با نامِ یک ردیف پیدا شد */
    public bool $matched = false;

    /** پرسشِ آخر نامِ چیزی را داشت که ستون و بخش نیست */
    public bool $named = false;

    public function __construct(private readonly PageReader $pages) {}

    /** @param  list<string>  $words */
    public function answer(AssistantContext $context, Question $question, Section $section, array $words): ToolResult
    {
        $this->matched = $this->named = false;
        if ($section->reads === []) {
            return ToolResult::notFound('داده‌ای برای خواندن در «'.$section->title.'» نیست.');
        }
        $read = $this->pick($section, $words);
        [$path, $query] = $this->request($read, $question->period);
        $data = $this->pages->read($path, $query);
        if ($data === null) {
            return ToolResult::forbidden('اجازه‌ی دیدن این اطلاعات «'.$section->title.'» را ندارید؛ این کار با مدیر اصلی مجتمع است.');
        }

        $period = isset($read['period']) ? $question->period : null;
        $result = match (true) {
            $read['form'] ?? false => $this->form($data, $words, $section),
            $read['cards'] ?? false => $this->cards($data, $section),
            isset($read['list']) => $this->rows($data, $read, $question, $section, $words, $path, $query, $period),
            default => $this->facts($data, $read, $section, $period, $words),
        };

        // ردیفِ تنها با دکمه‌ی خودش می‌آید
        return $result->links !== [] ? $result : $result->linked('باز کردن «'.$section->title.'»', Section::reachable($read['link'] ?? (string) $section->home));
    }

    /** بهترین عبارتِ «همین داده» ِ این بخش — تا «سهمیه‌ی پیامک» از «الگوی پیامک» جدا شود */
    public function specific(Section $section, array $words): int
    {
        // فرم: نامِ یک فیلد خودش پرسشِ کامل است («متراژ واحدم»)
        return max([0, ...array_map(fn (array $read): int => isset($read['on']) && ($match = Catalog::score($read['on'], $words)) > 0 ? $match + (($read['form'] ?? false) ? 5 : 0) : 0, $section->reads)]);
    }

    /**
     * @param  list<string>  $words
     * @return array<string, mixed>
     */
    private function pick(Section $section, array $words): array
    {
        $best = $section->reads[0];
        foreach ($section->reads as $read) {
            // بخشی که خواندنِ پیش‌فرضش `on` ندارد همان می‌ماند، مگر عبارتِ دقیق‌تری جور شود
            if (! isset($read['on']) || ($read['default'] ?? false)) {
                $best = $read;
                break;
            }
        }
        $score = 0;
        foreach ($section->reads as $read) {
            $match = isset($read['on']) ? Catalog::score($read['on'], $words) : 0;
            if ($match > $score) {
                [$best, $score] = [$read, $match];
            }
        }

        return $best;
    }

    /**
     * @param  array<string, mixed>  $read
     * @return array{0: string, 1: array<string, string>}
     */
    private function request(array $read, ?Period $period): array
    {
        [$path, $search] = [...explode('?', $read['get'], 2), ''];
        parse_str($search, $query);
        if (isset($read['period']) && $period !== null && $period->periods !== []) {
            $first = $period->periods[0];
            $last = $period->periods[count($period->periods) - 1];
            $query += $read['period'] === 'range' ? ['from' => $first, 'to' => $last] : ['period' => $period->kind === Period::YEAR && str_contains($path, 'ledger') ? substr($first, 0, 4) : $last];
        }

        return [$path, $query];
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $read
     * @param  list<string>  $words
     * @param  array<string, string>  $query
     */
    private function rows(array $data, array $read, Question $question, Section $section, array $words, string $path, array $query, ?Period $period): ToolResult
    {
        $total = isset($read['total']) ? (int) data_get($data, $read['total']) : count((array) data_get($data, $read['list']));
        $rows = array_values((array) data_get($data, $read['list']));
        $facts = $this->pairs($data, $read['facts'] ?? []);
        $empty = $read['empty'] ?? 'موردی در «'.$section->title.'» نیست.';
        if ($total === 0 || $rows === []) {
            return $facts === [] ? ToolResult::notFound($empty, $period) : ToolResult::found($empty, $facts, period: $period);
        }

        $extra = $this->extra($read, $section, $words);
        $unit = $question->unit;
        $missing = null;
        $this->named = $extra !== [];
        $whole = $total <= count($rows);
        if ($extra !== [] || $unit !== null) {
            $matched = $this->narrow($rows, $read, $extra, $unit);
            if ($matched === [] && $total > count($rows)) {
                $matched = $this->beyond($path, $query, $read, $question, $extra, $unit, (int) data_get($data, 'meta.lastPage', 1));
            }
            if ($matched !== []) {
                $rows = $matched;
                $total = count($matched);
                $whole = true;
                $this->matched = $extra !== [];
            } else {
                $missing = $unit !== null ? 'واحد '.Jalali::digits($unit) : $this->said($question, $extra);
            }
        }
        // «بیشترین» و «معلق‌ها» از روی همه‌ی ردیف‌هاست، نه صفحه‌ی اولِ فهرست
        if (! $whole && $missing === null) {
            [$rows, $whole] = $this->all($rows, $path, $query, $read, $total);
        }
        if ($whole && $missing === null) {
            $rows = $this->state($rows, $read, $section, $words);
            $total = count($rows);
        }
        if ($missing !== null && $unit !== null) {
            return ToolResult::notFound('در «'.$section->title.'» چیزی برای '.$missing.' پیدا نشد.', $period);
        }

        if (preg_match('/(\d+)\s*ماه|(یک|دو)\s*سال/u', Words::letters($question->text), $m) === 1 && in_array('ماه', $read['columns'], true) && isset($rows[0]['months'])) {
            $months = $m[1] !== '' ? (int) $m[1] : ($m[2] === 'دو' ? 24 : 12);
            $rows = array_values(array_filter($rows, fn (array $row): bool => (int) $row['months'] === $months)) ?: $rows;
            $total = count($rows);
        }
        if (isset($read['amount']) && preg_match('/بیشترین|گران|بالاترین|کمترین|ارزان|پایین ?ترین/u', $question->text, $m) === 1) {
            $rows = array_values(array_filter($rows, fn (array $row): bool => data_get($row, $read['amount']) !== null));
            $sign = preg_match('/کمترین|ارزان|پایین/u', $m[0]) === 1 ? 1 : -1;
            usort($rows, fn (array $a, array $b): int => $sign * (data_get($a, $read['amount']) <=> data_get($b, $read['amount'])));
            $rows = array_slice($rows, 0, 1);
            $total = count($rows);
        } elseif (preg_match('/اخرین|جدیدترین|تازه ?ترین|آخرین/u', $question->text) === 1 && $extra === []) {
            $rows = array_slice($rows, 0, 1);
            $total = 1;
        }
        if ($rows === []) {
            return ToolResult::notFound('مبلغی برای مقایسه ثبت نشده است.', $period);
        }

        if (count($rows) === 1 && $missing === null) {
            // «چند سرویس داریم؟» اول عدد می‌خواهد
            $counted = preg_match('/(?<!\pL)(چند|تعداد)(?!\pL)/u', $question->text) === 1 && $extra === [] ? [ToolResult::fact('تعداد', Jalali::digits(1).' '.$read['noun'])] : [];

            return $this->single($rows[0], $read, $period, [...$counted, ...$facts], $words);
        }

        $columns = $this->shown($rows, $read['columns'], 4);
        $limit = $read['limit'] ?? self::ROWS;
        $count = Jalali::digits($total).' '.$read['noun'];
        $headline = match (true) {
            $missing !== null => 'موردی با «'.$missing.'» پیدا نشد؛ همه‌ی '.$count.':',
            isset($read['headline']) => $read['headline'],
            default => $count.':',
        };

        return ToolResult::found(
            $headline,
            $facts,
            basis: 'همان فهرست صفحه‌ی «'.$section->title.'»',
            period: $period,
            columns: array_values($columns),
            rows: array_map(fn (array $row): array => array_map(fn (string $key): string => $this->value($row, $key, 70) ?? '—', array_keys($columns)), array_slice($rows, 0, $limit)),
            more: $total > min(count($rows), $limit),
        );
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<string, mixed>  $read
     * @param  list<array{label: string, value: string}>  $facts
     * @param  list<string>  $words
     */
    private function single(array $row, array $read, ?Period $period, array $facts, array $words): ToolResult
    {
        $columns = $read['columns'];
        $first = (string) array_key_first($columns);
        $title = $this->value($row, $first, 90) ?? $read['noun'];
        $own = [];
        foreach (array_slice($columns, 1) as $key => $label) {
            $value = $this->value($row, $key, 600);
            if ($value !== null) {
                $own[] = ToolResult::fact($label, $value);
            } elseif ($this->asks($label, $words)) {
                $own[] = ToolResult::fact($label, 'ثبت نشده');
            }
        }
        $result = ToolResult::found($columns[$first].': '.$title, [...$own, ...$facts], period: $period);
        if (isset($read['open'], $row['id'])) {
            $result = $result->linked('باز کردن «'.$title.'»', str_replace('{id}', (string) $row['id'], $read['open']));
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $read
     * @param  list<string>  $words
     */
    private function facts(array $data, array $read, Section $section, ?Period $period, array $words): ToolResult
    {
        $facts = $this->pairs($data, $read['facts'] ?? []);
        $shown = array_column($facts, 'label');
        foreach ($read['facts'] ?? [] as $label) {
            if (! in_array($label, $shown, true) && $this->asks($label, $words)) {
                array_unshift($facts, ToolResult::fact($label, 'ثبت نشده'));
            }
        }

        return $facts === []
            ? ToolResult::notFound($read['empty'] ?? 'اطلاعاتی در «'.$section->title.'» ثبت نشده است.', $period)
            : ToolResult::found(($read['headline'] ?? $section->title).':', $facts, period: $period);
    }

    /**
     * فرمِ اطلاعاتِ مجتمع یا واحد: فیلدی که پرسیده شده، وگرنه همه‌ی پرشده‌ها.
     *
     * @param  array<string, mixed>  $data
     * @param  list<string>  $words
     */
    private function form(array $data, array $words, Section $section): ToolResult
    {
        $own = array_merge(...Catalog::phrases($section->title));
        $asked = array_values(array_filter($words, fn (string $w): bool => ! Words::has($w, $own) && ! in_array($w, ['مجتمع', 'واحد'], true)));
        $all = [];
        $matched = [];
        $blank = [];
        foreach ($data['fields'] ?? [] as $field) {
            $value = $this->fieldValue($field, $data['values'][$field['name']] ?? null);
            $value === null ? $blank[] = $field['label'] : $all[] = ToolResult::fact($field['label'], $value);
            $hits = count(array_filter($asked, fn (string $w): bool => Words::has($w, Words::of($field['label']))));
            if ($hits > 0) {
                $matched[$hits][] = [$field['label'], $value];
            }
        }
        if ($matched !== []) {
            krsort($matched);
            $best = reset($matched);
            $facts = [];
            $empty = [];
            foreach ($best as [$label, $value]) {
                $value === null ? $empty[] = '«'.$label.'»' : $facts[] = ToolResult::fact($label, $value);
            }

            return $facts === []
                ? ToolResult::notFound(implode(' و ', $empty).' هنوز ثبت نشده است.')
                : ToolResult::found(count($facts) === 1 ? $facts[0]['label'].': '.$facts[0]['value'] : $section->title.':', count($facts) === 1 ? [] : $facts);
        }
        if ($all === []) {
            return ToolResult::notFound('«'.$section->title.'» هنوز پر نشده است.');
        }

        return ToolResult::found($section->title.':', [...$all, ...($blank === [] ? [] : [ToolResult::fact('پر نشده', implode('، ', array_slice($blank, 0, 12)))])]);
    }

    /**
     * @param  array<string, mixed>  $field
     */
    private function fieldValue(array $field, mixed $value): ?string
    {
        if ($value === null || $value === '' || $value === []) {
            return null;
        }
        $options = [];
        foreach ($field['options'] ?? [] as $key => $option) {
            is_array($option) ? $options[(string) $option['value']] = $option['label'] : $options[(string) $key] = $option;
        }
        $shown = array_map(fn (mixed $v): string => $options[(string) (is_bool($v) ? (int) $v : (is_scalar($v) ? $v : ''))] ?? (is_bool($v) ? ($v ? 'بله' : 'خیر') : Jalali::digits(is_scalar($v) ? (string) $v : '')), (array) $value);

        return implode('، ', array_filter($shown, fn (string $s): bool => $s !== '')) ?: null;
    }

    /** @param  array<string, mixed>  $data */
    private function cards(array $data, Section $section): ToolResult
    {
        $facts = [];
        foreach ($data['cards'] ?? [] as $card) {
            $lines = array_map(fn (array $line): string => $line['label'].' '.$line['value'], array_slice($card['lines'] ?? [], 0, 4));
            if ($lines === []) {
                $lines = array_map(fn (array $item): string => $item['title'], array_slice($card['items'] ?? [], 0, 2));
            }
            if ($lines !== []) {
                $facts[] = ToolResult::fact($card['title'], implode('، ', $lines));
            }
        }

        return $facts === [] ? ToolResult::notFound('فعلاً چیزی در «'.$section->title.'» نیست.') : ToolResult::found('خلاصه‌ی داشبورد شما:', $facts);
    }

    /**
     * واژه‌هایی از پرسش که نه نامِ بخش‌اند، نه ستون، نه عمومی — نامِ یک ردیف‌اند.
     *
     * @param  array<string, mixed>  $read
     * @param  list<string>  $words
     * @return list<string>
     */
    private function extra(array $read, Section $section, array $words): array
    {
        $known = [...self::GENERAL, ...Words::of($section->title), ...Words::of($read['noun'] ?? ''), ...Words::of(implode(' ', $read['columns'])), ...Words::of((string) ($read['headline'] ?? ''))];
        // عبارتی که همین داده را برگزید: «خرید تبلیغ من» نامِ ردیف نیست
        foreach (isset($read['on']) ? Catalog::phrases($read['on']) : [] as $phrase) {
            if (Words::allIn($phrase, $words)) {
                $known = [...$known, ...$phrase];
            }
        }

        return array_values(array_filter($words, fn (string $w): bool => ! preg_match('/^\d+$/', $w) && ! in_array($w, $known, true)));
    }

    /**
     * ردیف‌هایی که بیشترین واژه‌ها را دارند.
     *
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, mixed>  $read
     * @param  list<string>  $extra
     * @return list<array<string, mixed>>
     */
    private function narrow(array $rows, array $read, array $extra, ?string $unit): array
    {
        $best = [];
        foreach ($rows as $row) {
            if ($unit !== null && ! $this->ofUnit($row, $read['columns'], $unit)) {
                continue;
            }
            $text = Words::of(implode(' ', array_map(fn (string $key): string => (string) $this->value($row, $key, 400), array_keys($read['columns']))));
            $hits = count(array_filter($extra, fn (string $w): bool => Words::has($w, $text)));
            if ($hits > 0 || $extra === []) {
                $best[$hits][] = $row;
            }
        }
        krsort($best);

        return $best === [] ? [] : reset($best);
    }

    /**
     * همه‌ی واژه‌های یک ستون در پرسش هست: خالی بودنش هم پاسخ است.
     *
     * @param  list<string>  $words
     */
    private function asks(string $label, array $words): bool
    {
        $own = Words::of($label);

        return $own !== [] && Words::allIn($own, $words);
    }

    /**
     * بقیه‌ی صفحه‌های فهرست تا سقف؛ دومی می‌گوید کامل شد یا نه.
     *
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, string>  $query
     * @param  array<string, mixed>  $read
     * @return array{0: list<array<string, mixed>>, 1: bool}
     */
    private function all(array $rows, string $path, array $query, array $read, int $total): array
    {
        for ($page = 2; $page <= self::PAGES && count($rows) < $total; $page++) {
            $next = array_values((array) data_get($this->pages->read($path, [...$query, 'page' => $page]) ?? [], $read['list']));
            if ($next === []) {
                break;
            }
            $rows = [...$rows, ...$next];
        }

        return [$rows, count($rows) >= $total];
    }

    /**
     * واژه‌ی حالت: «فضاهای خالی»، «مجتمع‌های معلق»، «مالک‌ها» — فقط وقتی بخشی از ردیف‌ها همان حالت را دارند.
     *
     * @param  non-empty-list<array<string, mixed>>  $rows
     * @param  array<string, mixed>  $read
     * @param  list<string>  $words
     * @return non-empty-list<array<string, mixed>>
     */
    private function state(array $rows, array $read, Section $section, array $words): array
    {
        $skip = [...self::MEASURES, ...Words::of($section->title), ...Words::of($read['noun'])];
        foreach (array_diff($words, $skip) as $word) {
            $kept = array_values(array_filter($rows, function (array $row) use ($read, $word): bool {
                foreach ($read['columns'] as $key => $label) {
                    $flag = str_ends_with($key, '|bool');
                    if ($flag ? data_get($row, substr($key, 0, -5)) && Words::has($word, Words::of($label)) : Words::has($word, Words::of((string) $this->value($row, $key, 400)))) {
                        return true;
                    }
                }

                return false;
            }));
            if ($kept !== []) {
                $rows = $kept;
            }
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<string, string>  $columns
     */
    private function ofUnit(array $row, array $columns, string $unit): bool
    {
        foreach ($columns as $key => $label) {
            if (str_contains($label, 'واحد') || $label === 'محل') {
                $value = (string) Digits::toLatin((string) $this->value($row, $key, 200));
                if (preg_match('/(?<![0-9A-Za-z])'.preg_quote($unit, '/').'(?![0-9A-Za-z])/i', $value) === 1) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * ردیفی که در صفحه‌ی اول نبود: با جست‌وجوی خودِ صفحه، یا چند صفحه‌ی بعد.
     *
     * @param  array<string, string>  $query
     * @param  array<string, mixed>  $read
     * @param  list<string>  $extra
     * @return list<array<string, mixed>>
     */
    private function beyond(string $path, array $query, array $read, Question $question, array $extra, ?string $unit, int $lastPage): array
    {
        if (isset($read['search'])) {
            foreach (array_filter([$this->said($question, $extra), $unit]) as $term) {
                $data = $this->pages->read($path, [...$query, $read['search'] => $term]);
                $rows = array_values((array) data_get($data ?? [], $read['list']));
                $matched = $this->narrow($rows, $read, [], $unit) ?: ($unit === null ? $rows : []);
                if ($matched !== []) {
                    return $matched;
                }
            }
        }
        for ($page = 2; $page <= min($lastPage, self::PAGES); $page++) {
            $data = $this->pages->read($path, [...$query, 'page' => $page]);
            $matched = $this->narrow(array_values((array) data_get($data ?? [], $read['list'])), $read, $extra, $unit);
            if ($matched !== []) {
                return $matched;
            }
        }

        return [];
    }

    /** همان واژه‌ها، همان‌طور که کاربر نوشته بود — برای جست‌وجو و بازگو کردن */
    private function said(Question $question, array $extra): string
    {
        return implode(' ', array_filter(explode(' ', $question->text), fn (string $word): bool => array_intersect(Words::of($word), $extra) !== []));
    }

    /**
     * ستون‌هایی که دست‌کم یک ردیف مقدارشان را دارد.
     *
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, string>  $columns
     * @return array<string, string>
     */
    private function shown(array $rows, array $columns, int $limit): array
    {
        return array_slice(array_filter($columns, function (string $label, string $key) use ($rows): bool {
            foreach ($rows as $row) {
                if ($this->value($row, $key, 70) !== null) {
                    return true;
                }
            }

            return false;
        }, ARRAY_FILTER_USE_BOTH), 0, $limit, true);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, string>  $labels
     * @return list<array{label: string, value: string}>
     */
    private function pairs(array $data, array $labels): array
    {
        $facts = [];
        foreach ($labels as $key => $label) {
            $value = $this->value($data, $key, 300);
            if ($value !== null) {
                $facts[] = ToolResult::fact($label, $value);
            }
        }

        return $facts;
    }

    /** @param  array<string, mixed>  $row */
    private function value(array $row, string $spec, int $length): ?string
    {
        [$key, $format] = [...explode('|', $spec, 2), 'text'];
        $value = data_get($row, $key);
        if ($value === null || $value === '' || $value === []) {
            return null;
        }

        $text = match ($format) {
            'money' => Jalali::money($value).' ریال',
            'count' => Jalali::digits(is_numeric($value) ? number_format((float) $value) : (string) $value),
            'percent' => Jalali::digits((string) $value).'٪',
            'bool' => $value ? 'بله' : 'خیر',
            'date' => Jalali::dateTime((string) $value),
            'names' => Jalali::digits(implode('، ', array_map(fn (mixed $v): string => is_array($v) ? (string) ($v['label'] ?? $v['name'] ?? '') : (string) $v, (array) $value))),
            'phones' => implode('، ', array_filter(array_map(fn (mixed $v): string => is_array($v) && filled($v['phone'] ?? null) ? $v['name'].' '.Jalali::digits($v['phone']) : '', (array) $value))),
            // نشانیِ اینترنتی با رقمِ لاتین می‌ماند
            default => is_scalar($value) ? (preg_match('#^https?://#', (string) $value) === 1 ? (string) $value : Jalali::digits((string) $value)) : '',
        };
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));

        return $text === '' ? null : (mb_strlen($text) > $length ? mb_substr($text, 0, $length - 1).'…' : $text);
    }
}
