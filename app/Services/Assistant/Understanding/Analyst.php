<?php

namespace App\Services\Assistant\Understanding;

use App\Services\Assistant\AssistantContext;
use App\Services\Assistant\Dashboard\Navigator;
use App\Services\Assistant\Dashboard\Section;
use App\Services\Assistant\Dashboard\SectionAnswer;
use App\Services\Assistant\Dashboard\Sections;
use App\Services\Assistant\Dashboard\Words;
use App\Services\Assistant\Period;
use App\Services\Assistant\PeriodResolver;
use App\Services\Assistant\Question;
use App\Services\Assistant\QuestionParser;
use App\Services\Assistant\ToolDescriptor;
use App\Services\Assistant\ToolResult;
use App\Services\Assistant\Tools\Tool;
use App\Support\Digits;
use App\Support\Jalali;

/**
 * پرسش را می‌فهمد و **همان** را جواب می‌دهد («جزئیات ۶»، بندِ ۳) — نه خلاصه‌ی یک بخش:
 *
 *   «چند مستأجر داریم؟» ← ۳ · «آخرین قبض برای چی بود؟» ← آبِ زمستان، مبلغ و مهلتش · «کدام واحدها شارژ آذر را نداده‌اند؟» ←
 *   واحدِ ۳ و ۴ · «هزینه‌ی این ماه نسبت به ماه قبل؟» ← اختلاف و درصد
 *
 * راهش: جدولِ مربوط (`Dataset`) ← همه‌ی ردیف‌هایش از همان صفحه (`Table`) ← شرط‌های پرسش (حالت، واحد، شخص، نام، مبلغ، زمان) ← کارِ
 * خواسته‌شده (`Inquiry`) ← جمله‌ی مستقیم (`Teller`). هیچ عددی جز آنچه در ردیف‌هاست ساخته نمی‌شود و چیزی که پیدا نشود همان گفته می‌شود.
 */
final class Analyst
{
    /** جدول‌هایی که وقتی هیچ بخشی به پرسش نخورد در متنشان می‌گردیم: «جلسه مجمع کی هست؟» */
    private const TEXTS = ['services', 'incidents', 'complaints', 'announcements', 'rules', 'calendar', 'amenities', 'phone-book', 'contracts', 'ad-spaces', 'expenses', 'incomes', 'unit-expenses', 'unit-incomes'];

    /** جدولی که خودِ پرسش نامش را روشن گفته */
    private const SURE = 7;

    /** چند جدول برای یک نام گشته می‌شود */
    private const TRIES = 6;

    private const PERIOD_LABELS = ['ماه', 'روز', 'سال', 'زمان', 'تاریخ'];

    /** نامِ پرسیده‌شده در آخرین جدول چقدر پیدا شد: ۰ هیچ، ۱ کامل */
    private float $matched = 1.0;

    public function __construct(
        private readonly Sections $sections,
        private readonly Table $table,
        private readonly PeriodResolver $periods,
        private readonly Navigator $navigator,
        private readonly QuestionParser $parser,
        private readonly Teller $teller,
    ) {}

    /** پاسخِ مستقیم، یا null وقتی پرسش به هیچ جدولی نمی‌خورد یا جواب مطمئن نیست */
    public function answer(AssistantContext $context, Question $question): ?SectionAnswer
    {
        $this->table->reset();

        return $this->both($context, $question) ?? $this->single($context, $question);
    }

    /**
     * نامی که معلوم نیست مالِ کدام بخش است، در متنِ اطلاعیه‌ها، سرویس‌ها، دفترها و قراردادها: «جلسه مجمع کی هست؟»، «شرکت گرماگستر».
     *
     * @param  bool  $strict  فقط ردیفی که همه‌ی واژه‌ها را دارد
     */
    public function search(AssistantContext $context, Question $question, bool $strict = false): ?SectionAnswer
    {
        $inquiry = $this->inquire($context, $question);
        $words = $inquiry->rest([], true);
        if ($words === [] || $question->person !== null) {
            return null;
        }
        // «رحیم کیه؟» اول در دفترچه‌ی تلفن
        $order = array_flip($inquiry->wants('who') || $inquiry->wants('phone') ? ['phone-book', ...array_diff(self::TEXTS, ['phone-book'])] : self::TEXTS);
        $sets = array_filter($this->datasets($context), fn (Dataset $data): bool => $data->described && $data->section->open() && isset($order[$data->section->key])
            && ! in_array($data->get('window'), ['each', 'date'], true) && $data->get('against') === null && ! $data->get('single', false));
        usort($sets, fn (Dataset $a, Dataset $b): int => $order[$a->section->key] <=> $order[$b->section->key]);
        [$found, $most] = [null, $strict ? count($words) : max(1, (int) ceil(count($words) * 0.6))];
        foreach ($sets as $data) {
            $period = match ($data->get('window')) {
                'days' => $this->periods->ahead(30),
                'range', 'month' => $question->period ?? $this->periods->lastYear(),
                default => null,
            };
            $hits = [];
            foreach ($this->table->rows($data, $period) ?? [] as $row) {
                $hits[count(array_filter($words, fn (string $word): bool => Words::has($word, $this->text($data, $row, true))))][] = $row;
            }
            krsort($hits);
            $best = array_key_first($hits) ?? 0;
            if ($best >= $most && ($found === null || $best > $most)) {
                $found = [$data, $hits[$best], $period];
                $most = $best;
            }
        }
        if ($found === null) {
            return null;
        }
        [$data, $rows, $period] = $found;
        $finding = new Finding($data, $inquiry, [], $this->labels($data, $inquiry, []), $words, $period, $question->period !== null);
        $text = $data->role('text');
        if (count($rows) > 1 || $data->get('window') === 'range' || ! in_array($data->section->key, ['announcements', 'rules', 'calendar'], true)) {
            return $this->wrap($data, $this->operate($finding, $rows));
        }
        $said = $text === null ? null : Values::show($rows[0], $text, 300);

        return $this->wrap($data, $this->teller->one($finding, $rows[0], 'در «'.$data->section->title.'» نوشته شده: '.(Values::show($rows[0], (string) $data->role('title'), 120) ?? '').($said === null ? '' : ' — '.$said), told: true));
    }

    /** چقدر روشن است که این پرسش خودش به‌تنهایی درباره‌ی یک جدول است */
    public function certainty(AssistantContext $context, Question $question): int
    {
        return $this->candidates($context, $this->inquire($context, $question))[0][1] ?? 0;
    }

    private function inquire(AssistantContext $context, Question $question): Inquiry
    {
        return Inquiry::of($question, Words::of((string) $context->complex?->name));
    }

    /** «چند واحد داریم و مجموع بدهی‌ها چقدر است؟» — دو پرسش، دو جواب */
    private function both(AssistantContext $context, Question $question): ?SectionAnswer
    {
        $parts = preg_split('/\s+و\s+(?=(?:\S+\s+){0,3}(?:چند|چقدر|چقد|کی|کیه|کیست|کدام|کدوم|اخرین|آخرین|بیشترین|کمترین|مجموع|تعداد|جمع)(?!\pL))/u', $question->text) ?: [];
        if (count($parts) < 2 || count($parts) > 3) {
            return null;
        }
        $answers = [];
        $previous = null;
        foreach ($parts as $part) {
            $own = $this->parser->parse($part);
            // «مستأجر واحد ۴ کیه و قراردادش کی تمام می‌شود»: واحد و ماهِ نیمه‌ی اول مالِ نیمه‌ی دوم هم هست
            $own = $previous = new Question($own->original, $own->text, $own->compact, $own->unit ?? $previous?->unit, $own->period ?? $previous?->period, $own->person ?? $previous?->person, $own->wantsContact);
            // «و شماره‌اش چنده» پرسشِ تازه نیست؛ ویژگیِ همان چیز است
            if ($this->certainty($context, $own) < 3 || ($answer = $this->single($context, $own)) === null) {
                return null;
            }
            $answers[] = $answer;
        }
        $tables = array_values(array_filter($answers, fn (SectionAnswer $a): bool => $a->result->rows !== []));
        $table = count($tables) === 1 ? $tables[0]->result : null;
        $result = ToolResult::found(
            implode(' ', array_map(fn (SectionAnswer $a): string => rtrim($a->result->headline, ':.').'.', $answers)),
            array_slice(array_merge(...array_map(fn (SectionAnswer $a): array => $a->result->facts, $answers)), 0, 12),
            columns: $table->columns ?? [],
            rows: $table->rows ?? [],
            more: $table->more ?? false,
        );
        foreach ($answers as $answer) {
            foreach ($answer->result->links as $link) {
                $result = $result->linked($link['label'], $link['path'], $link['mark'] ?? null);
            }
        }
        $sensitive = array_values(array_filter($answers, fn (SectionAnswer $a): bool => $a->descriptor->sensitive));

        return new SectionAnswer($result, ($sensitive[0] ?? $answers[0])->descriptor);
    }

    private function single(AssistantContext $context, Question $question): ?SectionAnswer
    {
        $inquiry = $this->inquire($context, $question);
        $candidates = $this->candidates($context, $inquiry);
        [$best, $matched] = [null, 0.0];
        foreach (array_slice($candidates, 0, self::TRIES) as [$data, $score]) {
            // جدولِ دورتر فقط وقتی که تقریباً به همان اندازه به پرسش می‌خورد، یا نامی که گفته شده در نزدیک‌ترها نبود
            if ($score < $candidates[0][1] - 4 && $best === null) {
                break;
            }
            if (! $data->section->open()) {
                if ($best !== null) {
                    continue;
                }

                return $this->navigator->closed($data->section);
            }
            $this->matched = 1.0;
            $result = $this->solve($data, $inquiry, $score);
            // «شماره‌ی آقای عسگری»: اگر این‌جا نبود، جست‌وجوی اشخاص با مرزهای خودش جواب می‌دهد
            if ($result === null || (($question->person !== null || $data->get('found', false)) && $result->status !== ToolResult::FOUND)) {
                continue;
            }
            if ($this->matched >= 1.0) {
                return $this->wrap($data, $result);
            }
            if ($best === null || $this->matched > $matched) {
                [$best, $matched] = [$this->wrap($data, $result), $this->matched];
            }
        }
        if ($best === null || $matched > 0.5) {
            return $best;
        }

        // نام در هیچ جدولِ نزدیکی نبود: «حقوق نگهبان» در هزینه‌هاست، «کافه نمونه» در قراردادهای تبلیغ
        return $this->search($context, $question, strict: true) ?? $best;
    }

    /**
     * جدول‌های نزدیک به پرسش، نزدیک‌ترین اول.
     *
     * @return list<array{0: Dataset, 1: int}>
     */
    private function candidates(AssistantContext $context, Inquiry $inquiry): array
    {
        $found = [];
        foreach ($this->datasets($context) as $data) {
            // شماره و مشخصاتِ یک شخص با نام: هم‌نامی، مرزِ دسترسی و ثبتِ نگاه در `PersonLookupTool` است
            if ($inquiry->question->person !== null && in_array($data->section->key, ['residents', 'platform-users'], true)) {
                continue;
            }
            // جدولی که فقط از کاتالوگ آمده و پرسش از آن حساب نمی‌خواهد: خودِ بخش کامل‌تر جواب می‌دهد
            $score = $data->described || $inquiry->analytic() ? $data->score($inquiry->words, $inquiry->letters) : 0;
            if ($score === 0) {
                continue;
            }
            foreach ($data->views as $view) {
                $score += $inquiry->says($view[0]) ? 2 : 0;
            }
            foreach ($inquiry->wants as $want) {
                $score += $data->role($want) !== null ? 1 : 0;
            }
            $score += $this->labels($data, $inquiry, []) !== [] ? 2 : 0;
            $found[] = [$data, $score];
        }
        usort($found, fn (array $a, array $b): int => $b[1] <=> $a[1]);

        return $found;
    }

    /** @return list<Dataset> */
    private function datasets(AssistantContext $context): array
    {
        /** @var array<string, list<array<string, mixed>>>|null $specs */
        static $specs = null;
        $specs ??= require resource_path('assistant/datasets.php');
        $dashboard = Tool::dashboardOf($context);
        $datasets = [];
        foreach ($this->sections->for($context) as $key => $section) {
            $audience = str_starts_with($key, 'platform-') ? 'platform' : $dashboard;
            $own = $specs[$key] ?? null;
            // بخشی که عددهای بالای صفحه هم دارد: فهرستش فقط وقتی جواب است که خودش نام برده شده باشد
            $plain = array_filter($section->reads, fn (array $read): bool => ! isset($read['list'])) === [];
            foreach ($own ?? array_filter($section->reads, fn (array $read): bool => isset($read['list'], $read['columns']) && ($plain || isset($read['on']))) as $index => $spec) {
                $spec += $own === null && ! $plain ? ['words' => $spec['on']] : [];
                if (! isset($spec['for']) || in_array($audience, (array) $spec['for'], true)) {
                    $datasets[] = Dataset::make($key.'.'.$index, $section, $spec, $own !== null);
                }
            }
        }

        return $datasets;
    }

    private function wrap(Dataset $data, ToolResult $result): SectionAnswer
    {
        $link = (string) ($data->get('link') ?? $data->section->home);
        $home = $link === '' ? '' : Section::reachable($link);
        if ($home !== '' && ! in_array($home, array_column($result->links, 'path'), true)) {
            $result = $result->linked('باز کردن «'.$data->section->title.'»', $home);
        }

        return new SectionAnswer($result, ToolDescriptor::section($data->section->key, $data->section->title, $data->section->sensitive || $data->get('sensitive', false), (string) $data->get('get')));
    }

    private function solve(Dataset $data, Inquiry $inquiry, int $score): ?ToolResult
    {
        $views = array_values(array_filter($data->views, fn (array $view): bool => $inquiry->says($view[0])));
        $used = [];
        foreach ($views as $view) {
            preg_match('/(?<!\pL)(?:'.$view[0].')/u', $inquiry->letters, $m);
            $used = [...$used, ...Words::of($m[0] ?? '')];
        }
        $asked = $this->labels($data, $inquiry, $used);
        $window = $data->get('window');
        $windowed = $window !== null && $window !== 'each';
        $timed = $data->role('time') !== null || $windowed;
        if ($data->get('single', false)) {
            $rows = $this->table->rows($data, null);

            return $rows === null || $rows === [] || Values::show($rows[0], (string) $data->role('title')) === null
                ? null : $this->teller->one(new Finding($data, $inquiry, [], $asked, [], null, false), $rows[0]);
        }

        $known = [...$data->own($inquiry->words), ...$used, ...Words::of(implode(' ', array_map($data->label(...), $asked)))];
        foreach ($data->get('order', []) as $pattern => $sort) {
            if (preg_match('/(?:'.$pattern.')\S*/u', $inquiry->letters, $m) === 1) {
                $known = [...$known, ...Words::of($m[0])];
            }
        }
        $rest = $inquiry->rest($known, $timed);
        $day = $data->get('weekday') === null ? null : $this->weekday($inquiry);
        if ($day !== null) {
            $rows = array_values(array_filter($this->table->rows($data, null) ?? [], fn (array $row): bool => $this->plain((string) data_get($row, $data->get('weekday'))) === $this->plain($day)));

            return $rows === [] ? ToolResult::notFound('برای '.$day.' ساعت کاری ثبت نشده است؛ مجتمع این روز بسته است.') : $this->teller->one(new Finding($data, $inquiry, [], [], [], null, false), $rows[0]);
        }
        if ($rest === [] && in_array($inquiry->operation, (array) $data->get('defer', []), true)) {
            return null;
        }
        [$period, $said] = $this->window($data, $inquiry, $timed, $rest !== [] || $inquiry->question->person !== null);
        $finding = new Finding($data, $inquiry, $views, $asked, $rest, $period, $said);

        $rows = $this->table->rows($data, $windowed ? $period : null);
        if ($rows === null) {
            return null;
        }
        // «پرداخت‌های من چقدر بوده»: ناموفق و در انتظار پرداخت نیست، مگر همان پرسیده شده باشد
        if ($views === [] && $data->get('assume') !== null && ! $inquiry->yesNo()) {
            $rows = array_values(array_filter($rows, fn (array $row): bool => Table::holds($row, ...$data->get('assume'))));
        }
        // حسابِ واحد فقط مالِ خودش را دارد؛ پرسشِ «هزینه‌های مجتمع» یا «بدهی واحد ۳» این‌جا جوابی ندارد
        if ($data->get('own', false) && $inquiry->says('\S*\s*(?:مجتمع|همسایه|بقیه|دیگران|سایر واحد|واحدها|واحدای)')) {
            return ToolResult::forbidden('حساب مجتمع و واحدهای دیگر را فقط مدیر مجتمع می‌بیند؛ این‌جا «'.$data->section->title.'» خودتان هست.');
        }
        if ($data->get('own', false) && $inquiry->question->unit !== null && ($data->role('unit') === null || $this->filter(new Finding($data, $inquiry, [], [], [], null, false), $rows, false) === [])) {
            return null;
        }
        $all = $rows;
        $byTime = ! $windowed || $window === 'days' || $this->shorter($period);
        $soft = $this->soft($data, $inquiry, $used);
        // «هزینه‌ی نظافت و نگهبانی»: هر کدام، نه ردیفی که هر دو را دارد
        $either = count($rest) > 1 && preg_match('/\pL{3,} و \pL{3,}/u', $inquiry->letters) === 1;
        $rows = $this->filter($finding, $rows, $byTime);
        $named = $this->topic($data, $this->named($data, $rows, $rest, $either), $soft);

        // در ماهِ جاری نبود و کاربر هم ماهی نگفته بود: دوازده ماهِ اخیر
        if ($named === [] && ! $said && in_array($window, ['month', 'range'], true) && count($period->periods ?? []) === 1) {
            $wide = $finding->during($this->periods->lastYear());
            $older = $this->topic($data, $this->named($data, $this->filter($wide, $this->table->rows($data, $wide->period) ?? [], false), $rest, $either), $soft);
            if ($older !== []) {
                [$named, $finding] = [$older, $wide];
            }
        }
        // «واحد ۳ شارژ آذر را داده؟»: نداده — پس همان قبض‌ها با وضعشان گفته می‌شود
        if ($named === [] && $views !== [] && ($inquiry->question->unit !== null || $rest !== []) && ! $inquiry->is(Inquiry::COMPARE)) {
            $plain = new Finding($data, $inquiry, [], [], $rest, $period, $said);
            $others = $this->topic($data, $this->named($data, $this->filter($plain, $all, $byTime), $rest), $soft);
            if ($others !== []) {
                return $this->teller->instead($finding, $others);
            }
        }
        if ($named === [] && $rows === [] && $score >= self::SURE) {
            return $this->operate($finding, []);
        }
        $this->matched = $rest === [] ? 1.0 : ($named === [] ? 0.0 : $this->share($data, $named[0], $rest));
        if ($named === [] && $rest !== []) {
            // نامی که در این جدول نیست: شاید مالِ جدولِ دیگری است؛ فقط وقتی خودِ جدول روشن گفته شده همین‌جا «نیست» گفته می‌شود
            return $score >= self::SURE || ($inquiry->analytic() && $score >= 3) ? $this->teller->missing($finding, $rows) : null;
        }

        return $this->operate($finding, $named);
    }

    /**
     * واژه‌ای که هم این جدول را نام می‌برد و هم شاید یکی از ردیف‌هایش را: «ظرفیت استخر»، «مهلت شارژ»، «قبض آب».
     *
     * @param  list<string>  $used
     * @return list<string>
     */
    private function soft(Dataset $data, Inquiry $inquiry, array $used): array
    {
        $plain = [...Words::of($data->noun), ...Words::of((string) $data->get('also', '')), ...$used, 'مجتمع', 'واحد', 'پرداخت', 'مبلغ', 'مدیر'];

        return array_values(array_filter($data->own($inquiry->words), fn (string $word): bool => Words::has($word, $inquiry->words) && ! Words::has($word, $plain)));
    }

    /**
     * ردیف‌هایی که نام یا دسته‌شان همان واژه را دارد، اگر فقط بعضی دارند.
     *
     * @param  list<array<string, mixed>>  $rows
     * @param  list<string>  $words
     * @return list<array<string, mixed>>
     */
    private function topic(Dataset $data, array $rows, array $words): array
    {
        $specs = array_filter([$data->role('title'), $data->role('type'), $data->role('place')]);
        $found = [];
        foreach ($words === [] ? [] : $rows as $row) {
            $text = Words::of(implode(' ', array_map(fn (string $spec): string => (string) Values::show($row, $spec), $specs)));
            $hits = count(array_filter($words, fn (string $word): bool => Words::has($word, $text)));
            if ($hits > 0) {
                $found[$hits][] = $row;
            }
        }
        krsort($found);

        return $found === [] ? $rows : reset($found);
    }

    /** روزِ هفته‌ای که گفته شده، یا روزِ «امروز» و «فردا» */
    private function weekday(Inquiry $inquiry): ?string
    {
        if (preg_match('/(?<!\pL)(یک ?شنبه|دو ?شنبه|سه ?شنبه|چهار ?شنبه|پنج ?شنبه|شنبه|جمعه)/u', $inquiry->letters, $m) === 1) {
            return $m[1];
        }
        $period = $inquiry->question->period;

        return $period !== null && $period->kind === Period::DAY ? Jalali::date($period->start, 'l') : ($inquiry->says('الان|اکنون|همین حالا') ? Jalali::date(now(), 'l') : null);
    }

    private function plain(string $text): string
    {
        return str_replace(' ', '', Words::letters($text));
    }

    /** بازه‌ی کوتاه‌تر از یک ماه («دیروز») روی جدولِ ماهانه باز هم ردیف‌به‌ردیف سنجیده می‌شود */
    private function shorter(?Period $period): bool
    {
        return $period !== null && in_array($period->kind, [Period::DAY, Period::WEEK], true);
    }

    /**
     * بازه‌ای که خوانده می‌شود، و اینکه خودِ کاربر گفته بودش یا نه.
     *
     * @return array{0: Period|null, 1: bool}
     */
    private function window(Dataset $data, Inquiry $inquiry, bool $timed, bool $searching): array
    {
        $period = $inquiry->question->period;
        $window = $data->get('window');
        if ($period !== null && $timed) {
            return [$period, true];
        }
        if ($inquiry->ever && $timed) {
            return [$window === null ? null : $this->periods->lastYear(), true];
        }
        $wide = $inquiry->is(Inquiry::LATEST, Inquiry::FIRST) || $inquiry->by === 'month' || $searching || $inquiry->says('همه|تمام|کلیه') || ($data->get('wide') !== null && $inquiry->says($data->get('wide'))) || $inquiry->is(Inquiry::MAX, Inquiry::MIN) && $data->get('window') === 'month';

        return match ($window) {
            'month', 'range' => [$wide ? $this->periods->lastYear() : $this->periods->currentMonth(), false],
            'days' => [$this->periods->ahead(30), false],
            'date' => [$this->periods->ahead(1), false],
            default => [$data->get('current', false) && ! $wide && ! $inquiry->is(Inquiry::MAX, Inquiry::MIN) ? $this->periods->currentMonth() : null, false],
        };
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function filter(Finding $finding, array $rows, bool $byTime): array
    {
        $data = $finding->data;
        $inquiry = $finding->inquiry;
        // «مالک‌ها و مستأجرها»: دو حالتِ یک ستون یعنی هر کدام؛ حالتِ ستون‌های جدا یعنی هر دو با هم
        $groups = [];
        foreach ($finding->views as $view) {
            $groups[$view[3] === '!=' ? $view[2].'!' : $view[2]][] = $view;
        }
        foreach ($groups as $group) {
            $rows = array_values(array_filter($rows, fn (array $row): bool => array_filter($group, fn (array $view): bool => Table::holds($row, $view[2], $view[3], $view[4] ?? null)) !== []));
        }
        $unit = $inquiry->question->unit;
        if ($unit !== null && ($spec = $data->role('unit')) !== null) {
            $pattern = '/(?<![0-9A-Za-z])'.preg_quote($unit, '/').'(?![0-9A-Za-z])/i';
            // «شکایت‌های واحد ۳»: یا جایش آن واحد است یا فرستنده‌اش
            $where = [$spec, ...(array) $data->get('unitOr', [])];
            $rows = array_values(array_filter($rows, fn (array $row): bool => array_filter($where, fn (string $one): bool => preg_match($pattern, (string) Digits::toLatin((string) Values::show($row, $one))) === 1) !== []));
        }
        // «مدیر مجتمع آزمایشی ۵»: عدد بخشی از نام است
        if ($data->get('numbered', false) && $inquiry->range === null && $inquiry->top === null && preg_match_all('/(?<!\d)\d+(?!\d)/', $inquiry->letters, $m) > 0) {
            $called = array_values(array_filter($rows, fn (array $row): bool => array_diff($m[0], preg_split('/\D+/', Words::letters((string) data_get($row, (string) $data->role('title')))) ?: []) === []));
            $rows = $called === [] ? $rows : $called;
        }
        foreach ($data->get('equals', []) as $pattern => $spec) {
            if (preg_match('/(?<!\pL)'.$pattern.'/u', $inquiry->letters, $m) === 1) {
                $rows = array_values(array_filter($rows, fn (array $row): bool => Values::number($row, $spec) === (float) $m[1]));
            }
        }
        if ($inquiry->question->person !== null) {
            $rows = $this->named($data, $rows, Words::of($inquiry->question->person));
        }
        if ($inquiry->range !== null) {
            [$min, $max, $measure] = $inquiry->range;
            $spec = $data->get('measures', [])[$measure] ?? $finding->money;
            if ($spec !== null) {
                $rows = array_values(array_filter($rows, function (array $row) use ($spec, $min, $max): bool {
                    $value = Values::number($row, $spec);

                    return $value !== null && ($min === null || $value > $min) && ($max === null || $value < $max);
                }));
            }
        }
        $period = $finding->period;
        if ($byTime && $period !== null && ($spec = $data->role($data->get('when', 'time'))) !== null) {
            [$from, $to] = [(string) Digits::toLatin(Period::jalali($period->start, 'Y/m/d')), (string) Digits::toLatin(Period::jalali($period->end, 'Y/m/d'))];
            $rows = array_values(array_filter($rows, function (array $row) use ($spec, $from, $to): bool {
                $at = Values::moment($row, $spec);

                return $at !== null && $at >= $from && $at < $to;
            }));
        }

        return $rows;
    }

    /**
     * ردیف‌هایی که بیشترین واژه‌های نام‌برده را دارند.
     *
     * @param  list<array<string, mixed>>  $rows
     * @param  list<string>  $names
     * @return list<array<string, mixed>>
     */
    private function named(Dataset $data, array $rows, array $names, bool $either = false): array
    {
        if ($names === []) {
            return $rows;
        }
        $best = [];
        foreach ($rows as $row) {
            $text = $this->text($data, $row);
            $hits = count(array_filter($names, fn (string $name): bool => Words::has($name, $text)));
            if ($hits > 0) {
                $best[$hits][] = $row;
            }
        }
        if ($either) {
            return array_merge(...array_values($best));
        }
        krsort($best);

        return $best === [] ? [] : reset($best);
    }

    /** چه سهمی از نامِ گفته‌شده در این ردیف هست @param  array<string, mixed>  $row
     * @param  list<string>  $names
     */
    private function share(Dataset $data, array $row, array $names): float
    {
        $text = $this->text($data, $row);

        return count(array_filter($names, fn (string $name): bool => Words::has($name, $text))) / count($names);
    }

    /**
     * واژه‌های یک ردیف، با عنوانِ ستون‌هایی که پر است («شرکت گرماگستر»).
     *
     * @param  array<string, mixed>  $row
     * @return list<string>
     */
    private function text(Dataset $data, array $row, bool $labels = false): array
    {
        $said = [];
        foreach ($data->fields as $spec => $label) {
            $value = Values::show($row, $spec, 600);
            if ($value !== null) {
                $said[] = $value.($labels ? ' '.$label : '');
            }
        }

        return Words::of(implode(' ', $said));
    }

    /**
     * ستون‌هایی که نامشان در پرسش آمده («ظرفیت»، «مهلت لغو»، «شرکت»).
     *
     * @param  list<string>  $used  واژه‌هایی که پیش‌تر حالتِ ردیف را گفته‌اند
     * @return list<string>
     */
    private function labels(Dataset $data, Inquiry $inquiry, array $used): array
    {
        foreach ($data->get('ask', []) as $pattern => $spec) {
            if ($inquiry->says($pattern)) {
                return [$spec];
            }
        }
        $noun = [...Words::of($data->noun), ...Words::of($data->section->title), ...$used, 'مبلغ', 'شماره', 'تلفن', 'پرداخت', ...($inquiry->question->period !== null ? self::PERIOD_LABELS : []), ...($inquiry->question->unit !== null ? ['واحد'] : [])];
        $found = [];
        foreach ($data->fields as $spec => $label) {
            if ($spec === $data->role('title') && ! $data->get('single', false)) {
                continue;
            }
            foreach ([$label, ...explode('،', (string) ($data->get('names', [])[explode('|', $spec)[0]] ?? ''))] as $name) {
                $own = Words::of($name);
                if ($own !== [] && Words::allIn($own, $inquiry->words) && array_filter($own, fn (string $w): bool => ! Words::has($w, $noun)) !== []) {
                    $found[count($own)][] = $spec;
                    break;
                }
            }
        }
        krsort($found);

        return $found === [] ? [] : reset($found);
    }

    /** @param  list<array<string, mixed>>  $rows */
    private function operate(Finding $finding, array $rows): ToolResult
    {
        $data = $finding->data;
        $inquiry = $finding->inquiry;
        if ($inquiry->is(Inquiry::COMPARE) && ($data->role('time') !== null || $data->get('window') !== null)) {
            return $this->compare($finding);
        }
        if ($rows === []) {
            return $this->teller->nothing($finding);
        }
        if ($inquiry->by !== null && ($grouped = $this->grouped($finding, $rows)) !== null) {
            return $grouped;
        }
        if ($inquiry->is(Inquiry::PERCENT) && ($percent = $this->percent($finding, $rows)) !== null) {
            return $percent;
        }
        // «چند نفر نداده‌اند»، «کدام واحدها…»: هر واحد یک بار، نه هر قبض
        $merge = $data->get('merge');
        if ($merge !== null && $inquiry->question->unit === null && $inquiry->says($merge['when'])) {
            $rows = $this->merge($rows, $merge);
            $finding = $finding->merged();
        }
        $money = $finding->money;
        $what = $finding->noun().$finding->scope();

        // «کدام زودتر تمام می‌شود»، «گران‌ترین»، «سه هزینه‌ی آخر»
        $sorted = $this->sorted($finding, $rows);
        if ($sorted !== null) {
            [$ordered, $title, $spec] = $sorted;
            if ($ordered === []) {
                return ToolResult::notFound('«'.$data->label($spec).'» برای هیچ '.$finding->any().$finding->scope().' ثبت نشده است.', $finding->shown());
            }
            $best = array_slice($ordered, 0, $inquiry->top ?? $this->ties($finding, $ordered, $spec));

            return count($best) === 1
                ? $this->teller->one($finding, $best[0], str_contains($title, '{') ? str_replace(['{x}', '{=}'], [$what, ''], $title) : $title.' '.$what, by: $spec)
                : $this->teller->many($finding, $best, Jalali::digits(count($best)).' '.$finding->noun().$finding->scope().' '.(in_array($title, ['بیشترین', 'کمترین'], true) ? 'با '.$title.' '.$data->label($spec) : 'به ترتیب '.$data->label($spec)).':', [], $this->table->complete);
        }

        $total = count($rows);
        $number = Jalali::digits(number_format($total));
        $facts = [];
        if ($money !== null && $total > 1 && ($data->get('sums', true) || $money !== $data->role('money')) && ($sum = Teller::sum($rows, $money)) > 0) {
            $facts[] = ToolResult::fact('جمع '.$data->label($money), Teller::amount($sum, $money));
        }
        $covered = $finding->said && isset($finding->period) && $data->get('covers') !== null && count($finding->period->periods) > $total;
        if ($covered) {
            $facts[] = ToolResult::fact('توجه', 'این عدد فقط '.$data->get('covers').' را دارد');
        }

        $sums = $inquiry->is(Inquiry::SUM, Inquiry::AVERAGE)
            || ($data->get('summed', false) && $inquiry->is(Inquiry::LIST) && ($total > 1 || count($finding->period->periods ?? []) > 1))
            // «چند تا پارکینگ داریم»: شمارِ واحدها نه، جمعِ پارکینگ‌هایشان
            || ($inquiry->is(Inquiry::COUNT) && $total > 1 && $money !== null && $money !== $data->role('money') && str_ends_with($money, '|count')) || ($inquiry->wants('money') && $finding->asked === [] && ! $inquiry->is(Inquiry::COUNT)
            && ($total > 1 || ($finding->said && $finding->total() !== null && $data->get('covers') === null && $inquiry->question->unit === null && $finding->rest === [])));
        if ($sums && $money !== null) {
            $sum = Teller::sum($rows, $money);
            $average = $inquiry->is(Inquiry::AVERAGE);
            $about = $finding->rest === [] ? '' : ' مربوط به «'.$finding->named().'»';
            $name = $money === $data->role('money') || $data->get('totals') !== null ? $finding->total() ?? $data->label($money).' '.$finding->plural() : $data->label($money);
            $headline = ($average ? 'میانگین ' : 'جمع ').$name.$about.$finding->scope().': '.Teller::amount($average ? $sum / $total : $sum, $money).' ('.$number.' '.$finding->noun().').';

            return $this->teller->many($finding, $rows, $headline, [...$this->teller->shares($finding, $rows), ...($covered ? [end($facts)] : [])], $this->table->complete);
        }

        $counted = $number.' '.$finding->noun();
        // «چند مالک و مستأجر داریم»: هر کدام جدا
        if (count($finding->views) > 1 && count(array_unique(array_column($finding->views, 2))) === 1) {
            $counted = implode(' و ', array_map(fn (array $view): string => Jalali::digits((string) count(array_filter($rows, fn (array $row): bool => Table::holds($row, $view[2], $view[3], $view[4] ?? null)))).' '.ltrim($view[1], '='), $finding->views));
        }
        // «واحد ۳ چند پارکینگ دارد»: عدد در خودِ ردیف است، نه شمارِ ردیف‌ها
        if ($inquiry->is(Inquiry::COUNT, Inquiry::EXISTS) && ! ($total === 1 && $finding->asked !== [])) {
            $yes = $inquiry->is(Inquiry::EXISTS) ? 'بله، ' : '';
            $headline = $yes.($data->get('count') !== null && $finding->scope() === '' ? str_replace('{n}', $counted, (string) $data->get('count')) : $counted.$finding->scope().' '.$data->get('verb', 'هست')).'.';

            return $total === 1 ? $this->teller->one($finding, $rows[0], $headline, told: true) : $this->teller->many($finding, $rows, $headline, $facts, $this->table->complete);
        }

        return $total === 1 ? $this->teller->one($finding, $rows[0]) : $this->teller->many($finding, $rows, $counted.$finding->scope().':', $facts, $this->table->complete);
    }

    /**
     * «چند درصد شارژ این ماه وصول شده»، «چند درصد واحدها خالی است».
     *
     * @param  non-empty-list<array<string, mixed>>  $rows
     */
    private function percent(Finding $finding, array $rows): ?ToolResult
    {
        $data = $finding->data;
        if ($data->get('ratio') !== null) {
            [$part, $whole, $name] = $data->get('ratio');
            [$a, $b] = [Teller::sum($rows, $part), Teller::sum($rows, $whole)];
            if ($b <= 0) {
                return null;
            }
            $rest = $finding->inquiry->says('\S*\s*(?:نشده|نداد|مانده|مونده|نکرد)');

            return ToolResult::found(
                Jalali::digits((string) round(($rest ? $b - $a : $a) / $b * 100)).'٪ '.$finding->plural().$finding->scope().' '.($rest ? 'هنوز پرداخت نشده' : $name).' است.',
                [ToolResult::fact($data->label($part), Teller::amount($a, $part)), ToolResult::fact('مانده', Teller::amount($b - $a, $part)), ToolResult::fact($data->label($whole), Teller::amount($b, $whole))],
                period: $finding->shown(),
            );
        }
        if ($finding->views === []) {
            return null;
        }
        $all = count($this->filter(new Finding($data, $finding->inquiry, [], [], [], $finding->period, $finding->said), $this->table->rows($data, $finding->period) ?? [], $data->get('window') === null));

        return $all === 0 ? null : ToolResult::found(
            Jalali::digits((string) round(count($rows) / $all * 100)).'٪: '.Jalali::digits((string) count($rows)).' '.$finding->noun().' از '.Jalali::digits((string) $all).' '.$data->noun.$finding->scope().'.',
            period: $finding->shown(),
        );
    }

    /**
     * مرتب‌سازیِ خواسته‌شده، نامش و ستونش، یا null وقتی پرسش «ترین» ندارد.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return array{0: list<array<string, mixed>>, 1: string, 2: string}|null
     */
    private function sorted(Finding $finding, array $rows): ?array
    {
        $data = $finding->data;
        $inquiry = $finding->inquiry;
        foreach ($data->get('order', []) as $pattern => [$spec, $descending, $title]) {
            if ($inquiry->says($pattern)) {
                return [$this->sort($descending === null ? $this->ahead($rows, $spec) : $rows, $spec, $descending ?? false), $title, $spec];
            }
        }
        if ($inquiry->is(Inquiry::MAX, Inquiry::MIN) && $finding->money !== null) {
            [$most, $least] = $data->get('most', [$inquiry->says('گران|گرون') ? 'گران‌ترین' : 'بیشترین', $inquiry->says('ارزان|ارزون') ? 'ارزان‌ترین' : 'کمترین']);

            return [$this->sort($rows, $finding->money, $inquiry->is(Inquiry::MAX)), $inquiry->is(Inquiry::MAX) ? $most : $least, $finding->money];
        }
        if ($inquiry->is(Inquiry::NEXT) && ($spec = $data->role('next') ?? $data->role('time')) !== null) {
            return [$this->sort($this->ahead($rows, $spec), $spec, false), 'نزدیک‌ترین', $spec];
        }
        if ($inquiry->is(Inquiry::LATEST, Inquiry::FIRST) || ($inquiry->top !== null && $inquiry->says('\S*\s*(?:اخر|اخیر)'))) {
            $latest = ! $inquiry->is(Inquiry::FIRST);
            $spec = $data->role('time');

            // جدولی که زمان ندارد خودش تازه‌ترین اول است
            return [$spec === null ? ($latest ? $rows : array_reverse($rows)) : $this->sort($rows, $spec, $latest), $latest ? 'آخرین' : 'اولین', $spec ?? (string) $data->role('title')];
        }

        return null;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function ahead(array $rows, string $spec): array
    {
        $today = (string) Digits::toLatin(Jalali::date(now()));

        return array_values(array_filter($rows, fn (array $row): bool => (Values::moment($row, $spec) ?? '') >= $today));
    }

    /**
     * چند ردیفِ اول با هم گفته می‌شوند: هم‌اندازه‌ها، یا وقتی پرسش جمع بسته («قراردادهای رو به پایان»).
     *
     * @param  non-empty-list<array<string, mixed>>  $rows
     */
    private function ties(Finding $finding, array $rows, string $spec): int
    {
        $first = explode(' ', Words::letters($finding->data->noun))[0];
        if ($finding->inquiry->says(preg_quote($first, '/').' ?(?:ها|های|هایی)(?!\pL)')) {
            return 5;
        }
        $value = Values::number($rows[0], $spec);

        return $value === null ? 1 : max(1, min(5, count(array_filter($rows, fn (array $row): bool => Values::number($row, $spec) === $value))));
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>> بی ردیف‌هایی که مقدار ندارند
     */
    private function sort(array $rows, string $spec, bool $descending): array
    {
        $time = preg_match('/\|(money|rial|count|percent|area|floor)$/', $spec) !== 1 && array_filter($rows, fn (array $row): bool => Values::moment($row, $spec) !== null) !== [];
        $value = fn (array $row): float|string|null => $time ? Values::moment($row, $spec) : Values::number($row, $spec);
        $rows = array_values(array_filter($rows, fn (array $row): bool => $value($row) !== null));
        usort($rows, fn (array $a, array $b): int => ($descending ? -1 : 1) * (($value($a) <=> $value($b)) ?: ((int) ($a['id'] ?? 0) <=> (int) ($b['id'] ?? 0))));

        return $rows;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  array{key: string, sum: list<string>, names: string}  $merge
     * @return list<array<string, mixed>>
     */
    private function merge(array $rows, array $merge): array
    {
        $merged = [];
        foreach ($rows as $row) {
            $key = (string) data_get($row, $merge['key']);
            if (! isset($merged[$key])) {
                $merged[$key] = $row;

                continue;
            }
            foreach ($merge['sum'] as $sum) {
                $merged[$key][$sum] = (float) $merged[$key][$sum] + (float) ($row[$sum] ?? 0);
            }
            $names = explode('، ', (string) $merged[$key][$merge['names']]);
            $merged[$key][$merge['names']] = implode('، ', array_unique([...$names, (string) $row[$merge['names']]]));
        }
        uksort($merged, strnatcmp(...));

        return array_values($merged);
    }

    /**
     * «کدام دسته بیشترین هزینه را داشته»، «هر ماه چقدر».
     *
     * @param  list<array<string, mixed>>  $rows
     */
    private function grouped(Finding $finding, array $rows): ?ToolResult
    {
        $data = $finding->data;
        $inquiry = $finding->inquiry;
        $by = (string) $inquiry->by;
        $spec = $by === 'month' ? $data->role('time') : $data->role($by);
        // «کدام واحد بیشترین بدهی» وقتی هر ردیف خودش یک واحد است، گروه نمی‌خواهد
        if ($spec === null || ($spec === $data->role('title') && $data->get('merge') === null)) {
            return null;
        }
        $groups = [];
        foreach ($rows as $row) {
            $moment = $by === 'month' ? Values::moment($row, $spec) : null;
            $name = $by === 'month' ? ($moment === null ? null : Jalali::periodLabel(str_replace('/', '-', substr($moment, 0, 7)))) : Values::show($row, $spec, 60);
            if ($name === null) {
                continue;
            }
            $groups[$name] ??= ['count' => 0, 'sum' => 0.0, 'order' => $moment ?? $name];
            $groups[$name]['count']++;
            $groups[$name]['sum'] += $finding->money === null ? 0 : (Values::number($row, $finding->money) ?? 0);
        }
        // هر نفر یا واحد خودش یک ردیف است: گروه چیزی نمی‌افزاید و ستون‌های دیگرش گم می‌شود
        if ($groups === [] || (in_array($by, ['who', 'unit'], true) && count($groups) === count($rows))) {
            return null;
        }
        $byMoney = $finding->money !== null && ! $inquiry->is(Inquiry::COUNT);
        if ($by === 'month' && $byMoney && $inquiry->is(Inquiry::AVERAGE)) {
            return ToolResult::found(
                'میانگین ماهانه‌ی '.$finding->plural().': '.Teller::amount(array_sum(array_column($groups, 'sum')) / count($groups), (string) $finding->money).' (از '.Jalali::digits((string) count($groups)).' ماهی که '.$data->noun.' ثبت شده).',
                array_map(fn (string $name, array $group): array => ToolResult::fact($name, Teller::amount($group['sum'], (string) $finding->money)), array_map(strval(...), array_keys($groups)), array_values($groups)),
            );
        }
        $measure = $byMoney ? 'sum' : 'count';
        $least = $inquiry->is(Inquiry::MIN) || $inquiry->says('\S*\s*کمتر');
        $extreme = $least || $inquiry->is(Inquiry::MAX) || $inquiry->says('\S*\s*بیشتر');
        uasort($groups, fn (array $a, array $b): int => $by === 'month' && ! $extreme ? strcmp((string) $b['order'], (string) $a['order']) : ($least ? 1 : -1) * ($a[$measure] <=> $b[$measure]));

        return $this->teller->groups($finding, $groups, ['month' => 'ماه', 'type' => 'دسته', 'unit' => 'واحد', 'who' => 'نام'][$by], $byMoney, $extreme, $least);
    }

    /** همین بازه با بازه‌ی پیش از آن */
    private function compare(Finding $finding): ToolResult
    {
        $data = $finding->data;
        $inquiry = $finding->inquiry;
        $months = in_array($data->get('window'), ['month', 'range'], true);
        // «نسبت به ماه قبل» یعنی ماهِ جاری با ماهِ قبل، نه ماهِ قبل با پیش از آن
        $now = match (true) {
            $inquiry->says('\S*\s*(?:پارسال|سال (?:قبل|گذشته|پیش)|امسال)') => $this->periods->year((int) substr($this->periods->currentMonth()->periods[0], 0, 4)),
            $finding->said && ! $inquiry->says('\S*\s*(?:ماه|دوره|هفته) ?(?:ی )?(?:قبل|گذشته|پیش)') && $finding->period !== null => $finding->period,
            default => $this->periods->currentMonth(),
        };
        $then = $this->periods->before($now);
        $read = function (Period $of) use ($finding, $data, $months): array {
            $during = $finding->during($of);

            return $this->named($data, $this->filter($during, $this->table->rows($data, $months ? $of : null) ?? [], ! $months || $this->shorter($of)), $finding->rest);
        };
        [$new, $old] = [$read($now), $read($then)];
        $money = $finding->money;
        [$a, $b] = $money === null ? [count($new), count($old)] : [Teller::sum($new, $money), Teller::sum($old, $money)];
        $show = fn (float|int $value): string => $money === null ? Jalali::digits((string) $value).' '.$finding->noun() : Teller::amount($value, $money);
        $change = $a - $b;
        $percent = $b > 0 ? ' ('.Jalali::digits((string) round(abs($change) / $b * 100)).'٪)' : '';
        $what = $money !== null && $money !== $data->role('money') ? $data->label($money) : $finding->plural();
        $what .= $finding->rest === [] ? '' : ' «'.$finding->named().'»';
        $count = fn (array $rows): string => $money === null || $data->get('covers') !== null ? '' : '، '.Jalali::digits(count($rows)).' مورد';

        return ToolResult::found(
            abs($change) < 0.5
                ? $what.' در '.$now->label.' و '.$then->label.' برابر بود: '.$show($a).'.'
                : $what.' در '.$now->label.'، '.$show(abs($change)).$percent.' '.($change > 0 ? 'بیشتر' : 'کمتر').' از '.$then->label.' است.',
            [ToolResult::fact($now->label, $show($a).$count($new)), ToolResult::fact($then->label, $show($b).$count($old))],
        );
    }
}
