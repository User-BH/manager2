<?php

namespace App\Services\Assistant\Understanding;

use App\Services\Assistant\Dashboard\Words;
use App\Services\Assistant\Period;
use App\Support\Jalali;

/** پرسش روی یک جدول: کدام ردیف‌ها، کدام بازه و کدام ستون‌ها خواسته شده — و نامِ فارسیِ همان («شکایت باز واحد ۳ در دی ۱۴۰۵»). */
final class Finding
{
    /** ستونِ عددِ اصلی؛ «درآمد این ماه» روی جدولِ تراز ستونِ درآمد است، نه تراز */
    public readonly ?string $money;

    /**
     * @param  list<array<int, mixed>>  $views
     * @param  list<string>  $asked  ستون‌هایی که با نام پرسیده شده
     * @param  list<string>  $rest  واژه‌هایی که نامِ چیزی درونِ ردیف‌هاست
     */
    public function __construct(
        public readonly Dataset $data,
        public readonly Inquiry $inquiry,
        public readonly array $views,
        public readonly array $asked,
        public readonly array $rest,
        public readonly ?Period $period,
        /** خودِ کاربر بازه را گفته بود */
        public readonly bool $said,
        /** ردیف‌ها به واحد یا شخص جمع شده‌اند */
        public readonly bool $merged = false,
    ) {
        $money = $data->role('money');
        foreach ($data->get('moneyBy', []) as $pattern => $spec) {
            if ($inquiry->says($pattern)) {
                $money = $spec;
                break;
            }
        }
        $this->money = $money;
    }

    public function during(?Period $period): self
    {
        return new self($this->data, $this->inquiry, $this->views, $this->asked, $this->rest, $period, $this->said, $this->merged);
    }

    public function merged(): self
    {
        return new self($this->data, $this->inquiry, $this->views, $this->asked, $this->rest, $this->period, $this->said, true);
    }

    /** «شکایت حل‌نشده»؛ حالتی که خودش نام است («=مستأجر») جای نام می‌نشیند */
    public function noun(): string
    {
        $noun = $this->merged ? $this->data->get('merge')['noun'] : $this->data->noun;
        $names = [];
        foreach ($this->views as $view) {
            $name = $this->merged ? strtr(ltrim($view[1], '='), ['قبض ' => '', 'نشده' => 'نکرده', 'شده' => 'کرده']) : $view[1];
            if (str_starts_with($name, '=')) {
                $names[] = substr($name, 1);
            } elseif ($name !== '') {
                $noun .= ' '.$name;
            }
        }

        return $names === [] ? $noun : implode(' و ', $names);
    }

    public function plural(): string
    {
        $many = $this->data->many;
        $names = [];
        foreach ($this->views as $view) {
            if (str_starts_with($view[1], '=')) {
                $names[] = substr($view[1], 1).'‌ها';
            } elseif ($view[1] !== '') {
                $many .= (preg_match('/ها$/u', $many) === 1 ? 'ی ' : ' ').$view[1];
            }
        }

        return $names === [] ? $many : implode(' و ', $names);
    }

    /** «شکایت حل‌نشده‌ای»، «پرداختی» */
    public function any(): string
    {
        [$noun, $tail] = [...explode(' از طرف ', $this->noun(), 2), ''];

        return $noun.match (true) {
            str_ends_with($noun, 'ه') => '‌ای',
            str_ends_with($noun, 'ا'), str_ends_with($noun, 'و') => 'یی',
            str_ends_with($noun, 'ی') => '',
            default => 'ی',
        }.($tail === '' ? '' : ' از طرف '.$tail);
    }

    /** نامِ جمعِ مبلغ: «بدهی شما»، «هزینه‌های مجتمع» */
    public function total(): ?string
    {
        foreach ($this->data->get('totals', []) as $pattern => $name) {
            if ($this->inquiry->says($pattern)) {
                return $name;
            }
        }

        return $this->data->get('total');
    }

    /** « واحد ۳ در دی ۱۴۰۵» */
    public function scope(): string
    {
        $unit = $this->inquiry->question->unit !== null && $this->data->role('unit') !== null && ! $this->merged ? ($this->noun() === 'واحد' ? ' ' : ' واحد ').Jalali::digits($this->inquiry->question->unit) : '';
        $shown = $this->shown();

        return $unit.($shown === null ? '' : ' در '.$shown->label);
    }

    /** بازه فقط وقتی گفته می‌شود که ردیف‌ها را واقعاً محدود کرده باشد */
    public function shown(): ?Period
    {
        $window = $this->data->get('window');
        if ($this->period === null || ($window === null || $window === 'each') && $this->data->role('time') === null) {
            return null;
        }

        // «آخرین قبض» از دوازده ماه پیدا شده؛ گفتنش چیزی نمی‌افزاید
        return ! $this->said && $this->inquiry->is(Inquiry::LATEST, Inquiry::NEXT) ? null : $this->period;
    }

    /**
     * ستون‌هایی که پرسش می‌خواهد: نامِ خودِ ستون، وگرنه نقش («شماره‌اش»، «کی»، «کجا»).
     *
     * @return list<string>
     */
    public function wanted(): array
    {
        $specs = $this->asked;
        $wants = $this->inquiry->wants;
        // «شماره‌ش چنده» مبلغ نمی‌خواهد؛ «مال کیه» صاحب را می‌خواهد، نه ساکن را
        $wants = array_diff($wants, in_array('phone', $wants, true) ? ['money'] : [], in_array('whose', $wants, true) ? ['who'] : []);
        foreach ($wants as $want) {
            // «چه زمانی تمام می‌شود» پایان است، نه شروع
            $role = match (true) {
                $want === 'when' && $this->data->role('end') !== null && $this->inquiry->says('\S*\s*(?:تموم|تمام|پایان|منقضی|مهلت|سررسید|اتمام|تا کی|وقت دار)') => 'end',
                $want === 'when' && $this->data->role('next') !== null => 'next',
                $want === 'when' => 'time',
                $want === 'whose' && $this->data->role('whose') === null => 'who',
                default => $want,
            };
            $spec = $want === 'money' ? $this->money : $this->data->role($role);
            if ($spec !== null && ! ($this->asked !== [] && $want === 'when')) {
                $specs[] = $spec;
            }
        }

        return array_values(array_unique($specs));
    }

    /** همان واژه‌ها، همان‌طور که کاربر نوشته بود */
    public function named(): string
    {
        return implode(' ', array_unique(array_filter(explode(' ', $this->inquiry->question->text), fn (string $word): bool => array_intersect(Words::of($word), $this->rest) !== [])));
    }
}
