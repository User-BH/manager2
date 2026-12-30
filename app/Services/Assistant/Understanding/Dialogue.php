<?php

namespace App\Services\Assistant\Understanding;

use App\Models\AssistantMessage;
use App\Services\Assistant\AssistantContext;
use App\Services\Assistant\Dashboard\Words;
use App\Services\Assistant\Question;
use App\Services\Assistant\QuestionParser;

/**
 * پرسشِ دنباله: «مبلغش چقدره؟»، «ماه قبل چطور؟»، «واحد ۳ چی؟» پس از پرسشی دیگر.
 *
 * فقط **متنِ** پرسش‌های قبلیِ همین حساب در همین زمینه خوانده می‌شود و پرسشِ کامل از نو سنجیده می‌شود؛ نه پاسخ، نه داده و نه مجوزی از
 * گذشته می‌آید (بندِ ۴.۱۴).
 */
final class Dialogue
{
    /** گفت‌وگوی کهنه‌تر دنباله‌ی این پرسش نیست */
    private const MINUTES = 20;

    private const BACK = 5;

    /** واژه‌هایی که به‌تنهایی موضوع نیستند (ریشه‌ها) */
    private const POINTERS = 'مبلغ تلفن شماره تاریخ زمان مهلت ساعت بیشترین کمترین اخرین اولین میانگین شخص کیا چیا چیز یکی همین همون اونی قبلی بعدی تموم اتمام صدور ایجاد انجام اسامی جزییات جزئیات کامل دقیق بیشتر گران ارزان دیگه دیگر شرح متن نفر چنده شماره‌ش باشه بابت خاطر اونا اینا قبلش';

    private const PERIODS = '/^(?:امروز|دیروز|پریروز|فردا|پسفردا|هفته|ماه|سال|امسال|پارسال|گذشته|اینده|جار|قبل|پیش|بعد|اخیر|دوره|روز|فروردین|فرورد|اردیبهشت|خرداد|تیر|مرداد|شهریور|مهر|ابان|اذر|دی|بهمن|اسفند)$/u';

    public function __construct(private readonly QuestionParser $parser, private readonly Analyst $analyst) {}

    /** پرسشِ کامل: خودش، یا همان با موضوعِ پرسشِ پیش از آن */
    public function complete(AssistantContext $context, Question $question): Question
    {
        if (! $this->follows($context, $question)) {
            return $question;
        }
        $said = [$question->text];
        $earlier = AssistantMessage::where('user_id', $context->user->id)->where('context_key', $context->key())
            ->where('created_at', '>=', now()->subMinutes(self::MINUTES))->latest('id')->limit(self::BACK)->pluck('question');
        foreach ($earlier as $text) {
            $previous = $this->parser->parse((string) $text);
            array_unshift($said, $previous->text);
            if (! $this->follows($context, $previous)) {
                return $this->join($question, $previous, array_slice($said, 1, -1));
            }
        }

        return $question;
    }

    private function follows(AssistantContext $context, Question $question): bool
    {
        $letters = Words::letters($question->text);
        if ($letters === '' || count(explode(' ', $letters)) > 7
            // «واحد ۳ مال کیه»، «واحد ۳ چند متره» خودش کامل است
            || preg_match('/(?<!\pL)مال (?:کی|چه کس)/u', $letters) === 1) {
            return false;
        }
        static $pointers = null;
        $pointers ??= [...Words::of(self::POINTERS), ...explode(' ', Words::letters(self::POINTERS))];
        $own = array_filter(Words::of($question->text), fn (string $word): bool => ! in_array($word, $pointers, true) && preg_match(self::PERIODS, $word) !== 1 && preg_match('/^\d/', $word) !== 1 && ! ($word === 'واحد' && $question->unit !== null));

        return $own === [] && $question->person === null && $this->analyst->certainty($context, $question) < 8
            && preg_match('/چقد|چند|کی|چی|چطور|کجا|چه|کدام|کدوم|شماره|مبلغ|تاریخ|ماه|سال|هفته|روز|واحد|بیشتر|کمتر|اخر|جزی|متن|تلفن|قبل|بعد/u', $letters) === 1;
    }

    /** @param  list<string>  $between  دنباله‌های میانی، قدیمی اول */
    private function join(Question $question, Question $previous, array $between): Question
    {
        $parsed = [$previous, ...array_map($this->parser->parse(...), $between), $question];
        $period = $unit = $person = null;
        foreach ($parsed as $one) {
            $period = $one->period ?? $period;
            $unit = $one->unit ?? $unit;
            $person = $one->person ?? $person;
        }
        // «ماه قبل چطور؟» «چطور» ِ راهنما نیست
        $last = trim((string) preg_replace('/(?<!\pL)(?:چطور\S*|چه طور|چی|چیه|پس)(?!\pL)/u', ' ', $question->text));
        $text = trim((string) preg_replace('/\s+/u', ' ', $previous->text.' '.$last));

        return new Question($question->original, $text, QuestionParser::compact($text), $unit, $period, $person, $previous->wantsContact || $question->wantsContact);
    }
}
