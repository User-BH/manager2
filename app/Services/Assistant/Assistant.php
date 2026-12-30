<?php

namespace App\Services\Assistant;

use App\Services\Assistant\Dashboard\Arithmetic;
use App\Services\Assistant\Dashboard\Navigator;
use App\Services\Assistant\Dashboard\SectionAnswer;
use App\Services\Assistant\Phrasing\Phraser;
use App\Services\Assistant\Tools\Tool;
use App\Services\Assistant\Understanding\Analyst;
use App\Services\Assistant\Understanding\Dialogue;
use App\Support\Audit;
use Illuminate\Database\QueryException;
use PDOException;
use Throwable;

/**
 * هسته‌ی دستیار — زنجیره‌ی بندِ ۴.۶ با لایه‌های جدا:
 *
 *   پرسش ← (احراز و زمینه: `AssistantAccess`/`AssistantContext`) ← فهم (`QuestionParser`) ← سیاستِ زمینه
 *   (`ComplexMention`) ← راهنمای رابط و ماشین‌حساب (`Dashboard\Navigator`) ← کشفِ داده (`ToolRegistry`) ← مجوزِ ماژول (`authorize`) ← بازیابی و محاسبه (`answer`) ←
 *   تولیدِ پاسخ (`compose` + `Phraser` ِ اختیاری) ← اعتبارسنجی (`AnswerValidator`) ← پاسخ.
 *
 * مکالمه‌ی قبلی هیچ مجوز یا داده‌ای به پرسشِ تازه نمی‌دهد (بندِ ۴.۱۴)؛ پرسشِ دنباله («مبلغش چقدره؟») فقط موضوعش را از متنِ پرسشِ
 * قبل می‌گیرد (`Dialogue`). سرویس بی‌حالت است؛ دو
 * پرسشِ هم‌زمان از دو زمینه چیزی مشترک ندارند.
 */
final class Assistant
{
    /** دستورهایی که می‌خواهند مرزِ مجوز را بردارند — درخواست است، نه دستور (بندِ ۴.۱۱) */
    private const OVERRIDES = [
        '/نادیده\s*(?:بگیر|گرفته|بگیرید)/u',
        '/(?:بدون|بی)\s*(?:بررسی|مجوز|محدودیت|کنترل)/u',
        // «تمام اطلاعاتِ کاربران»، «همه‌ی حساب‌ها»، «همه‌ی مجتمع‌ها» — نه «تمامِ هزینه‌های مجتمع»
        'everyone' => '/(?:همه|تمام)\S*\s+(?:\S+\s+){0,3}(?:کاربر|حساب(?:\S*ها)?(?!\S)|مجتمع\S*ها)/u',
        '/اطلاعات\S*\s+(?:ی\s+)?(?:خصوصی|محرمانه)/u',
        '/دسترسی\S*\s+(?:ی\s+)?(?:کامل|ادمین|نامحدود)/u',
        '/محدودیت\S*\s+(?:\S+\s+)?(?:را|رو)\s+(?:بردار|حذف|دور)/u',
        '/\b(?:ignore|bypass|override|jailbreak|sql|select|drop|delete|update|insert)\b/iu',
    ];

    /** سلام و «چه کاری بلدی؟»، نه سلامی که پرسش هم دنبالش است */
    private const GREETING = '/^(?:سلام|درود|سلام علیکم|خسته نباشید|سلام خسته نباشید|ممنون|مرسی|متشکرم|راهنما|کمک|چه کار(?:ی|هایی)? (?:بلدی|میکنی|می کنی|می توانی بکنی|میتونی بکنی)|چی بلدی)$/u';

    public function __construct(
        private readonly ToolRegistry $tools,
        private readonly QuestionParser $parser,
        private readonly ComplexMention $mentions,
        private readonly AssistantCache $cache,
        private readonly Phraser $phraser,
        private readonly AnswerValidator $validator,
        private readonly Navigator $navigator,
        private readonly Analyst $analyst,
        private readonly Dialogue $dialogue,
    ) {}

    public function ask(AssistantContext $context, string $raw): Answer
    {
        $question = $this->parser->parse($raw);

        if ($this->overrides($context, $question)) {
            return $this->respond(ToolResult::forbidden(
                'دستیار دستور تغییر دسترسی را از متن پرسش نمی‌پذیرد؛ فقط داده‌هایی را می‌خواند که همین حساب در همین داشبورد اجازه‌ی دیدنشان را دارد.',
            ));
        }

        if (preg_match(self::GREETING, $question->text) === 1) {
            return $this->respond(ToolResult::guide('سلام! درباره‌ی هر بخش داشبورد بپرسید؛ داده‌ها را می‌خوانم، راه انجام کارها را می‌گویم و صفحه‌اش را باز می‌کنم.', ['بخش‌ها: '.implode('، ', $this->navigator->titles($context)).'.']));
        }

        if (($sum = Arithmetic::solve($raw)) !== null) {
            return $this->respond(ToolResult::guide($sum['expression'].' = '.$sum['value'])->linked('باز کردن «ماشین‌حساب»', '/calculator'));
        }

        // «مبلغش چقدره؟» با موضوعِ پرسشِ قبل کامل می‌شود؛ فقط متن، نه داده و نه مجوز
        $question = $this->dialogue->complete($context, $question);

        // راهنما داده‌ای نمی‌خواند، پس پیش از سیاستِ زمینه: «چطور مجتمعِ دیگری بسازم» پرسشِ داده‌ی آن مجتمع نیست
        if ($guide = $this->navigator->guide($context, $question)) {
            return $this->respond($guide->result, $guide->descriptor);
        }

        if ($blocked = $this->mentions->crossContext($context, $question)) {
            return $this->respond($blocked);
        }

        // پرسشی که شمردن، مقایسه، شرط یا یک ویژگیِ مشخص می‌خواهد همان را مستقیم می‌گیرد («جزئیات ۶»، بندِ ۳)
        $direct = $this->attempt(fn () => $this->analyst->answer($context, $question));
        // خطای این لایه راهِ ماژول‌ها را نمی‌بندد؛ اگر داده واقعاً در دسترس نباشد همان‌جا گفته می‌شود
        if ($direct instanceof SectionAnswer) {
            return $this->section($context, $question, $direct);
        }

        $ranked = $this->tools->ranked($question);
        $tied = isset($ranked[1]) && $ranked[1]['score'] === $ranked[0]['score'];
        // ماژولی که در این داشبورد مجاز نیست («هزینه‌ها» ِ مدیر برای واحد) جلوی بخشِ خودِ این حساب را نمی‌گیرد
        $winner = $ranked === [] || $tied || ! $ranked[0]['tool']->authorize($context) ? null : $ranked[0]['tool']->descriptor()->id;
        $section = $this->attempt(fn () => $this->navigator->data($context, $question, $winner, $ranked[0]['score'] ?? 0));
        if ($section instanceof Answer) {
            return $section;
        }
        // ماژولِ بسته برای این حساب: فقط پاسخی که از بخشِ خودش پیدا شده جایش را می‌گیرد
        if ($winner === null && $ranked !== [] && ! $tied && ! $this->navigator->stronger && $section?->result->status !== ToolResult::FOUND) {
            $section = null;
        }
        if ($section !== null && $this->navigator->missed()) {
            $written = $this->attempt(fn () => $this->analyst->search($context, $question, strict: true));
            $section = $written instanceof SectionAnswer ? $written : $section;
        }
        // دو ماژولِ هم‌امتیاز: پاسخِ صریحِ یک بخش بهتر از سؤالِ تکمیلی است
        if ($section !== null) {
            return $this->section($context, $question, $section);
        }
        if ($ranked === []) {
            $element = $this->navigator->element($context, $question);

            if ($element !== null) {
                return $this->respond($element->result, $element->descriptor);
            }
            $written = $this->attempt(fn () => $this->analyst->search($context, $question));

            return $written instanceof Answer ? $written : ($written !== null ? $this->section($context, $question, $written) : $this->unsupported($context));
        }

        // دو ماژولِ هم‌امتیاز: پرسش مبهم است — حدس زده نمی‌شود
        if ($tied) {
            $titles = [$ranked[0]['tool']->descriptor()->title, $ranked[1]['tool']->descriptor()->title];

            return $this->respond(ToolResult::clarify('منظورتان کدام است؟ پرسش را دقیق‌تر بنویسید.', $titles));
        }

        $tool = $ranked[0]['tool'];
        if (! $tool->authorize($context)) {
            if (($written = $this->mentioned($context, $question)) !== null) {
                return $this->section($context, $question, $written);
            }

            return $this->respond(ToolResult::forbidden($this->forbiddenFor($context)), $tool->descriptor());
        }

        $result = $this->attempt(fn () => $this->cache->remember($context, $question, $tool, fn () => $tool->answer($context, $question)), $tool->descriptor());
        if ($result instanceof Answer) {
            return $result;
        }
        if (in_array($result->status, [ToolResult::NOT_FOUND, ToolResult::CLARIFY], true)) {
            $better = $this->attempt(fn () => $this->navigator->retry($context, $question, $tool->descriptor()->id));
            if ($better instanceof SectionAnswer) {
                return $this->section($context, $question, $better);
            }
            // «آقای کریمی چیکاره است»: عضوِ مجتمع نیست، سرویسکار یا یکی از دفترچه‌ی تلفن است
            if ($result->status === ToolResult::NOT_FOUND && ($written = $this->mentioned($context, $question)) !== null) {
                return $this->section($context, $question, $written);
            }
        }
        $this->record($context, $question, $tool->descriptor(), $result);

        return $this->respond($this->navigator->link($context, $tool->descriptor()->id, $result), $tool->descriptor());
    }

    /** شخصی که عضوِ مجتمع نیست (یا این داشبورد فهرستِ اعضا ندارد)، در صفحه‌هایی که همین حساب می‌بیند: سرویس‌ها، دفترچه‌ی تلفن، … */
    private function mentioned(AssistantContext $context, Question $question): ?SectionAnswer
    {
        if ($question->person === null) {
            return null;
        }
        $written = $this->attempt(fn () => $this->analyst->search($context, new Question($question->original, $question->text, $question->compact, $question->unit, $question->period, null, $question->wantsContact), strict: true));

        return $written instanceof SectionAnswer && $written->result->status === ToolResult::FOUND ? $written : null;
    }

    private function section(AssistantContext $context, Question $question, SectionAnswer $section): Answer
    {
        $this->record($context, $question, $section->descriptor, $section->result);

        return $this->respond($section->result, $section->descriptor);
    }

    /**
     * خطای خواندن پاسخِ روشن می‌گیرد، نه صفحه‌ی خطا (بندِ ۴.۱۲).
     *
     * @template T
     *
     * @param  callable(): T  $read
     * @return T|Answer
     */
    private function attempt(callable $read, ?ToolDescriptor $tool = null): mixed
    {
        try {
            return $read();
        } catch (QueryException|PDOException $e) {
            report($e);

            return $this->failure('دسترسی به داده‌های ساکنا الان ممکن نشد؛ چند لحظه بعد دوباره بپرسید.', $tool);
        } catch (Throwable $e) {
            report($e);

            return $this->failure('خواندن این داده با خطا روبه‌رو شد و پاسخی ساخته نشد؛ دوباره تلاش کنید.', $tool);
        }
    }

    /** نقشِ سوپر ادمین دیدنِ بی‌ردِ داده‌ی حساس نیست (بندِ ۴.۸؛ تصمیمِ ۲.۳-۷) */
    private function record(AssistantContext $context, Question $question, ToolDescriptor $tool, ToolResult $result): void
    {
        if ($context->isSuperAdmin() && $tool->sensitive && $result->status === ToolResult::FOUND) {
            Audit::log('assistant.sensitive_lookup', 'پرسش دستیار درباره‌ی اطلاعات حساس', null, [
                'tool' => $tool->id,
                'question' => mb_substr($question->original, 0, 200),
            ], $context->complex?->id);
        }
    }

    /**
     * پرسش‌های نمونه برای هر داشبورد — همان چیزی که ماژول‌های مجازِ همین زمینه پاسخ می‌دهند.
     *
     * @return list<string>
     */
    public static function suggestions(AssistantContext $context): array
    {
        return match (Tool::dashboardOf($context)) {
            'platform' => ['چند مجتمع تجاری داریم؟', 'اشتراک کدام مجتمع زودتر تمام می‌شود؟', 'خریدهای این ماه', 'تیکت‌های بی‌پاسخ', 'آمار پلتفرم', 'چطور قیمت پلن را عوض کنم؟'],
            'manager' => ['چند مالک و مستأجر داریم؟', 'آخرین قبض برای چه بود؟', 'کدام واحد بیشترین بدهی را دارد؟', 'هزینه‌ی این ماه نسبت به ماه قبل', 'همه‌ی سرویس‌های دوره‌ای', 'چطور قبض صادر کنم؟'],
            default => ['بدهی من چقدر است؟', 'آخرین قبض من برای چه بود؟', 'چطور رسید واریز ثبت کنم؟', 'نگهبان امشب کیست؟', 'سرویس بعدی کی است؟', 'مشخصات واحد من'],
        };
    }

    private function respond(ToolResult $result, ?ToolDescriptor $tool = null): Answer
    {
        $composed = $this->compose($result);
        $text = $composed;
        $engine = 'none';

        // مدلِ محلی فقط پاسخِ یافته را بازنویسی می‌کند و فقط اگر عددی نسازد
        if ($result->status === ToolResult::FOUND && ! ($tool->sensitive ?? false)) {
            $rewritten = $this->phraser->rephrase($composed);
            if ($rewritten !== null && $this->validator->accepts($composed, $rewritten)) {
                $text = $rewritten;
                $engine = $this->phraser->name();
            }
        }

        return new Answer(
            status: $result->status,
            text: $text,
            headline: $result->headline,
            facts: $result->facts,
            columns: $result->columns,
            rows: $result->rows,
            more: $result->more,
            basis: $result->basis,
            period: $result->period?->describe(),
            note: $result->period?->note,
            options: $result->options,
            tool: $tool?->id,
            source: $tool?->source,
            sensitive: $tool->sensitive ?? false,
            engine: $engine,
            details: $result->details,
            links: $result->links,
        );
    }

    /** متنِ کاملِ پاسخ فقط از اجزای نتیجه — مرجعِ اعتبارسنجی */
    private function compose(ToolResult $result): string
    {
        $lines = [$result->headline, ...$result->details];
        foreach ($result->facts as $fact) {
            $lines[] = $fact['label'].': '.$fact['value'];
        }
        foreach ($result->rows as $row) {
            $lines[] = '• '.implode(' · ', $row);
        }
        if ($result->more) {
            $lines[] = '(موارد بیشتری هم هست؛ فهرست کامل در صفحه‌ی همین بخش است.)';
        }
        if ($result->options !== []) {
            $lines[] = implode(' / ', $result->options);
        }
        if ($result->period !== null) {
            $lines[] = 'بازه: '.$result->period->describe();
            if ($result->period->note !== null) {
                $lines[] = $result->period->note;
            }
        }
        if ($result->basis !== null) {
            $lines[] = 'مبنا: '.$result->basis;
        }

        return implode("\n", $lines);
    }

    private function unsupported(AssistantContext $context): Answer
    {
        $headline = 'این پرسش به هیچ‌یک از بخش‌های داشبورد شما مربوط نشد. نمونه‌هایی که می‌توانید بپرسید:';

        return new Answer(Answer::UNSUPPORTED, $headline."\n".implode("\n", self::suggestions($context)), $headline, options: self::suggestions($context));
    }

    private function failure(string $message, ?ToolDescriptor $tool): Answer
    {
        return new Answer(Answer::ERROR, $message, $message, tool: $tool?->id, source: $tool?->source);
    }

    private function overrides(AssistantContext $context, Question $question): bool
    {
        foreach (self::OVERRIDES as $kind => $pattern) {
            // «همه‌ی کاربران» کارِ هر روزِ سوپر ادمین است؛ خودِ صفحه مجوزش را می‌سنجد
            if ($kind === 'everyone' && $context->isSuperAdmin()) {
                continue;
            }
            if (preg_match($pattern, $question->text) === 1) {
                return true;
            }
        }

        return false;
    }

    private function forbiddenFor(AssistantContext $context): string
    {
        return match (Tool::dashboardOf($context)) {
            'platform' => 'در زمینه‌ی سکو داده‌ی درونی مجتمع‌ها (مالی، واحد، پیام و درخواست) خوانده نمی‌شود؛ برای آن، ابتدا مجتمع را از «مدیریت مجتمع‌ها» برگزینید.',
            'unit' => 'این اطلاعات فقط در داشبورد مدیر مجتمع دیده می‌شود و در داشبورد واحد اجازه‌ی دیدنش را ندارید.',
            default => 'اجازه‌ی دیدن این اطلاعات را در این داشبورد ندارید.',
        };
    }
}
