<?php

namespace App\Services\Assistant\Dashboard;

use App\Services\Assistant\AssistantContext;
use App\Services\Assistant\Question;
use App\Services\Assistant\ToolDescriptor;
use App\Services\Assistant\ToolResult;
use App\Services\Assistant\Tools\Tool;

/**
 * کدام بخشِ داشبورد به این پرسش جواب می‌دهد («جزئیات ۵»، بندِ ۱۵) — پیش و پس از ماژول‌های محاسبه‌ای (`Tools`).
 *
 * ماژول‌های محاسبه‌ای (بدهی، پرداخت، اشخاص…) برای پرسش‌های خودشان می‌مانند؛ هر چه بیرون از آن‌هاست از همان صفحه‌ی داشبورد خوانده
 * می‌شود، و هر پاسخ دکمه‌ی باز کردنِ همان صفحه را دارد.
 */
final class Navigator
{
    /** ماژول ← بخش‌هایی که همان داده را نشان می‌دهند، به ترتیبِ داشبوردها */
    private const TOOL_SECTIONS = [
        'complex.info' => ['complex-information', 'platform-complexes'],
        'complex.managers' => ['managers', 'community-managers', 'platform-complexes'],
        'unit.info' => ['unit-information', 'residents'],
        'unit.people' => ['residents', 'unit-information'],
        'person.lookup' => ['residents', 'platform-users'],
        'finance.payments' => ['payments', 'my-bills'],
        'finance.expenses' => ['expenses'],
        'finance.incomes' => ['incomes'],
        'finance.debt' => ['bills', 'my-bills'],
        'notifications' => ['notifications', 'platform-notifications'],
        'requests.membership' => ['invitations'],
        'cases' => ['incidents', 'complaints'],
        'messenger' => ['messenger'],
        'announcements' => ['announcements', 'platform-announcements'],
        'calendar' => ['calendar'],
    ];

    /** بخشِ آخر از ماژولِ رقیب به پرسش نزدیک‌تر بود */
    public bool $stronger = false;

    public function __construct(
        private readonly Sections $sections,
        private readonly SectionData $data,
        private readonly Guide $guide,
    ) {}

    /** پرسشِ «چطور»، «یعنی چه» و «باز کن» — متنِ راهنماست و هیچ داده‌ای نمی‌خواند */
    public function guide(AssistantContext $context, Question $question): ?SectionAnswer
    {
        $intent = Intent::of($question->text);
        if ($intent === Intent::Data) {
            return null;
        }
        $words = Words::of($question->text);
        $all = $this->sections->for($context);
        $open = array_filter($all, fn (Section $s): bool => $s->open());

        // بخشی که پرسیده شده ولی باز نیست دلیلش را می‌گوید، نه راهنمای بخشِ دیگر
        $closest = $this->guide->closest($all, $words);
        $best = $this->guide->closest($open, $words);
        if ($closest !== null && ! $closest->open() && $closest->score($words) > ($best?->score($words) ?? 0)) {
            return $this->closed($closest);
        }
        // کاری که فقط در داشبوردِ دیگری است: «چطور قبض صادر کنم» از داشبوردِ واحد
        if ($intent === Intent::How && $this->guide->task($this->sections->elsewhere($context, $all), $words)[0] > max(6, $this->guide->task($open, $words)[0])
            && ($elsewhere = $this->absent($context, $all, $words, task: true)) !== null) {
            return $elsewhere;
        }

        $result = match ($intent) {
            Intent::How => $this->guide->how($open, $words),
            Intent::Open => $this->guide->about($best),
            default => $this->guide->explain($open, $words, preg_match('/دکمه|فیلد|گزینه|کادر|ستون|ایکن|ایکون/u', $question->text) === 1),
        };
        if ($result === null) {
            return $this->absent($context, $all, $words);
        }

        return new SectionAnswer($result, ToolDescriptor::section('guide', 'راهنمای داشبورد', false, 'رابط داشبورد'));
    }

    /**
     * داده‌ی یک بخش. `$tool` ماژولِ محاسبه‌ایِ برنده و امتیازش؛ null یعنی همان ماژول بهتر است.
     */
    public function data(AssistantContext $context, Question $question, ?string $tool, int $toolScore): ?SectionAnswer
    {
        $this->stronger = false;
        $words = Words::of($question->text);
        $all = $this->sections->for($context);
        $section = $this->guide->closest($all, $words);
        if ($section === null) {
            return $tool === null ? $this->absent($context, $all, $words) : $this->hidden($context, $all, $words, $tool);
        }

        $score = $section->score($words);
        $exact = $this->data->specific($section, $words);
        $named = array_diff(Words::of($section->title), $words) === [];
        $this->stronger = ($named || max($score, $exact) > $toolScore) && $question->person === null;
        if ($tool !== null && ! $this->beats($section, $score, $exact, $tool, $toolScore, $question)) {
            return $this->hidden($context, $all, $words, $tool);
        }
        if (! $section->open()) {
            return $this->closed($section);
        }
        // «اگر واحد اضافه کنم چقدر باید بدهم؟» عدد می‌خواهد ولی پاسخش قاعده است
        [$rule, $told] = $this->guide->rule($section, $words);
        if ($told !== null && $rule > max($score, $exact)) {
            return new SectionAnswer($told, ToolDescriptor::section($section->key, $section->title, false, 'راهنمای داشبورد'));
        }
        if ($tool === null) {
            $elsewhere = $this->absent($context, $all, $words, $score + 2);
            if ($elsewhere !== null) {
                return $elsewhere;
            }
        }

        return $this->read($context, $question, $section, $words);
    }

    /**
     * ماژول چیزی پیدا نکرد یا پرسش را مبهم دید: شاید در ردیف‌های همان بخش هست («مغازه‌ی پوشاک مالِ کیست؟»). فقط پاسخِ دقیق پذیرفته می‌شود.
     */
    public function retry(AssistantContext $context, Question $question, string $tool): ?SectionAnswer
    {
        if ($question->unit !== null || $question->person !== null && $tool === 'person.lookup') {
            return null;
        }
        $words = Words::of($question->text);
        $all = $this->sections->for($context);
        $candidates = array_filter([$this->guide->closest($all, $words), ...array_map(fn (string $key): ?Section => $all[$key] ?? null, self::TOOL_SECTIONS[$tool] ?? [])]);
        foreach ($candidates as $section) {
            if (! $section->open() || $section->reads === []) {
                continue;
            }
            $answer = $this->read($context, $question, $section, $words);
            if ($answer === null) {
                continue;
            }
            $found = $answer->result->status === ToolResult::FOUND;
            $accepted = match (true) {
                $this->data->matched => $found,
                $this->data->named => false,
                // «چند مجتمع داریم؟» بی نامِ مجتمع: فهرست
                $section->key === 'platform-complexes' => true,
                // صفحه‌ی اعلان‌ها اطلاعیه‌های نخوانده را هم می‌شمارد
                $section->key === 'notifications' => $found && array_filter($answer->result->facts, fn (array $f): bool => $f['label'] === 'خوانده‌نشده' && $f['value'] !== '۰') !== [],
                default => false,
            };
            if ($accepted) {
                return $answer;
            }
        }

        return null;
    }

    /** @param  list<string>  $words */
    private function read(AssistantContext $context, Question $question, Section $section, array $words): ?SectionAnswer
    {
        if ($section->reads === []) {
            $about = $this->guide->about($section);

            return $about === null ? null : new SectionAnswer($about, ToolDescriptor::section($section->key, $section->title, false, 'رابط داشبورد'));
        }

        return new SectionAnswer(
            $this->data->answer($context, $question, $section, $words),
            ToolDescriptor::section($section->key, $section->title, $section->sensitive, (string) $section->reads[0]['get']),
        );
    }

    /** ماژولِ محاسبه‌ای برای پرسشِ خودش می‌ماند؛ بخش وقتی می‌برد که پرسش دقیقاً مالِ آن باشد */
    private function beats(Section $section, int $score, int $exact, string $tool, int $toolScore, Question $question): bool
    {
        $same = in_array($section->key, self::TOOL_SECTIONS[$tool] ?? [], true);

        // «مالکِ واحدِ ۵» پرسشِ همان واحد است؛ اجاره و قراردادش در صفحه‌ی خودشان
        if ($question->unit !== null && in_array($tool, ['unit.people', 'unit.info'], true)) {
            return in_array($section->key, ['rent', 'contracts'], true);
        }
        // «شماره‌ی نگهبان» نامِ شخص نیست؛ «آقای عسگری» هست
        if ($tool === 'person.lookup' && $question->person !== null) {
            return preg_match('/آقای|اقای|خانم|جناب/u', $question->text) !== 1 && max($score, $exact) > 3;
        }
        // «چه کسانی پرداخت نکرده‌اند» بدهکارها هستند، نه رسیدهای رسیده
        if ($tool === 'finance.debt' && $section->key === 'payments') {
            return false;
        }
        // خسارت و شکایت دو صفحه‌اند؛ جمعِ هر دو و «باز»ها کارِ ماژول است
        if ($tool === 'cases') {
            return ! $question->mentions('باز', 'بسته', 'حل نشده') && $question->mentions('شکایت', 'شکایات') !== $question->mentions('خسارت', 'خسارات', 'حادثه', 'حوادث');
        }

        // «پیامک» در متنِ خودش «پیام» را هم دارد؛ نامِ کاملِ بخش مقدم است
        $named = array_diff(Words::of($section->title), Words::of($question->text)) === [];

        return $same ? $exact > max($toolScore, 6) : ($named ? max($score, $exact) >= $toolScore : max($score, $exact) > $toolScore);
    }

    /** هیچ بخش و ماژولی نخورد: شاید نامِ دکمه، فیلد یا کارتی است */
    public function element(AssistantContext $context, Question $question): ?SectionAnswer
    {
        $words = Words::of($question->text);
        $result = $this->guide->element($this->sections->for($context), $words, count($words) < 3 ? 0.99 : 0.75);

        return $result === null ? null : new SectionAnswer($result, ToolDescriptor::section('guide', 'راهنمای داشبورد', false, 'رابط داشبورد'));
    }

    /** دکمه‌ی «باز کردن» برای پاسخِ ماژول‌های محاسبه‌ای */
    public function link(AssistantContext $context, string $tool, ToolResult $result): ToolResult
    {
        if (! in_array($result->status, [ToolResult::FOUND, ToolResult::NOT_FOUND], true)) {
            return $result;
        }
        $sections = $this->sections->for($context);
        foreach (self::TOOL_SECTIONS[$tool] ?? [] as $key) {
            $section = $sections[$key] ?? null;
            if ($section !== null && $section->open() && $section->home !== null) {
                return $result->linked('باز کردن «'.$section->title.'»', Section::reachable($section->home));
            }
        }

        return $result;
    }

    /**
     * نزدیک‌ترین بخش‌ها برای پرسشی که فهمیده نشد.
     *
     * @return list<string>
     */
    public function titles(AssistantContext $context): array
    {
        return array_values(array_map(fn (Section $s): string => $s->title, array_filter($this->sections->for($context), fn (Section $s): bool => $s->open())));
    }

    /** پاسخِ بخش «موردی با … پیدا نشد» بود: نام مالِ بخشِ دیگری است */
    public function missed(): bool
    {
        return $this->data->named && ! $this->data->matched;
    }

    public function closed(Section $section): SectionAnswer
    {
        $result = match ($section->state) {
            'soon' => ToolResult::guide('«'.$section->title.'» هنوز آماده نیست.', [$section->about]),
            'locked' => ToolResult::forbidden('«'.$section->title.'» در پلن فعلی مجتمع باز نیست'.($section->tier !== null ? ' و با پلن «'.$section->tier.'» باز می‌شود.' : '.')),
            default => ToolResult::forbidden('«'.$section->title.'» الان بسته است؛ پیام بالای داشبورد می‌گوید برای باز شدنش چه چیزی را کامل کنید.'),
        };
        if ($section->state === 'soon' && $section->home !== null) {
            $result = $result->linked('باز کردن صفحه‌ی مرتبط', Section::reachable($section->home));
        }

        return new SectionAnswer($result, ToolDescriptor::section($section->key, $section->title, false, 'منوی داشبورد'));
    }

    /**
     * «اشتراکِ مجتمع» از داشبوردِ واحد: مشخصاتِ مجتمع پاسخِ آن نیست.
     *
     * @param  array<string, Section>  $own
     * @param  list<string>  $words
     */
    private function hidden(AssistantContext $context, array $own, array $words, string $tool): ?SectionAnswer
    {
        return $tool === 'complex.info' && Tool::dashboardOf($context) === 'unit'
            ? $this->absent($context, $own, array_values(array_diff($words, ['مجتمع'])))
            : null;
    }

    /**
     * بخشی که در داشبوردِ این حساب نیست (ساکنینِ مجتمع برای واحد)، اگر از هر بخشِ خودش به پرسش نزدیک‌تر است.
     *
     * @param  array<string, Section>  $own
     * @param  list<string>  $words
     */
    private function absent(AssistantContext $context, array $own, array $words, int $score = 0, bool $task = false): ?SectionAnswer
    {
        $section = $this->guide->closest($this->sections->elsewhere($context, $own), $words);
        if ($section === null || (! $task && $section->score($words) <= $score)) {
            return null;
        }
        $message = match (Tool::dashboardOf($context)) {
            'unit' => '«'.$section->title.'» فقط در داشبورد مدیر مجتمع است و در داشبورد واحد دیده نمی‌شود.',
            'platform' => 'برای دیدن «'.$section->title.'» اول مجتمع را از «مجتمع‌ها» انتخاب کنید تا بخش‌هایش زیر منو باز شود.',
            default => '«'.$section->title.'» در داشبورد این مجتمع نیست.',
        };

        return new SectionAnswer(ToolResult::forbidden($message), ToolDescriptor::section($section->key, $section->title, false, 'منوی داشبورد'));
    }
}
