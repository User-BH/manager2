<?php

namespace App\Services\Assistant;

use App\Support\Jalali;
use Carbon\CarbonImmutable;
use Morilog\Jalali\CalendarUtils;
use Morilog\Jalali\Jalalian;

/**
 * «آبان»، «ماهِ قبل»، «امسال»، «۱۴۰۵/۰۸/۱۰» → بازه‌ی واقعی (بندِ ۴.۱۰).
 *
 * سیاستِ زمانیِ صریح — همان که پاسخ بازگو می‌کند:
 * - همه‌چیز به وقتِ تهران و با تقویمِ شمسیِ همان `morilog/jalali` ِ سرور؛
 * - «ماهِ قبل/گذشته/پیش» = ماهِ شمسیِ پیش از ماهِ جاری (نه سی روزِ اخیر)؛ «این ماه/این دوره» = ماهِ جاری؛
 * - نامِ ماه بی سال = نزدیک‌ترین همان ماه که آغازش گذشته (آبان در مهر یعنی آبانِ پارسال)؛
 * - «این هفته» = شنبه تا جمعه‌ی جاری.
 */
final class PeriodResolver
{
    public function resolve(string $text, ?CarbonImmutable $now = null): ?Period
    {
        $now = ($now ?? CarbonImmutable::now())->setTimezone(Jalali::zone());
        $today = Jalalian::fromDateTime($now);

        if (preg_match('/(1[34]\d{2})[\/\-](\d{1,2})[\/\-](\d{1,2})/u', $text, $m) === 1) {
            return $this->day((int) $m[1], (int) $m[2], (int) $m[3]);
        }

        // «سه ماه گذشته»، «۳۰ روز آینده»، «از آبان تا دی» — پیش از «ماه گذشته» و نامِ ماه
        if (($span = $this->span($text, $now, $today)) !== null) {
            return $span;
        }

        foreach (['پس ?فردا' => 2, 'پریروز' => -2, 'امروز' => 0, 'امشب' => 0, 'دیروز' => -1, 'دیشب' => -1, 'فردا' => 1] as $word => $shift) {
            if ($this->has($text, $word)) {
                $day = Jalalian::fromDateTime($now->addDays($shift));

                return $this->day($day->getYear(), $day->getMonth(), $day->getDay());
            }
        }

        if (preg_match('/هفته\s*(?:ی\s*)?(قبل|گذشته|پیش)/u', $text) === 1) {
            return $this->week($now->subWeek(), 'هفته‌ی گذشته');
        }
        if (preg_match('/(این|همین)\s*هفته|هفته\s*(?:ی\s*)?جاری/u', $text) === 1) {
            return $this->week($now, 'هفته‌ی جاری');
        }

        if (preg_match('/هفته\s*(?:ی\s*)?(بعد|آینده|دیگر|دیگه)/u', $text) === 1) {
            return $this->week($now->addWeek(), 'هفته‌ی آینده');
        }

        foreach (Jalali::MONTHS as $number => $name) {
            // «آبان»، «آبان‌ماه»، «آبان ماهِ ۱۴۰۴»، «آبانِ سالِ ۱۴۰۴» — نه «دی» درونِ «دیروز» یا «بعدی»
            if (preg_match('/(?<!\pL)'.$name.'(?:\x{200C}?\s*ماه)?(?!\pL)\s*(?:سال\s*)?(1[34]\d{2})?/u', $text, $m) === 1) {
                if (isset($m[1])) {
                    return $this->month((int) $m[1], $number);
                }
                // ماهی که هنوز آغاز نشده مالِ سالِ پیش است
                $year = $number > $today->getMonth() ? $today->getYear() - 1 : $today->getYear();
                $note = $year !== $today->getYear() ? 'سال گفته نشده بود؛ نزدیک‌ترین '.$name.' گذشته در نظر گرفته شد.' : null;

                return $this->month($year, $number, $note);
            }
        }

        if (preg_match('/ماه\s*(?:ی\s*)?(قبل|گذشته|پیش|قبلی)/u', $text) === 1) {
            [$y, $mo] = $this->shift($today->getYear(), $today->getMonth(), -1);

            return $this->month($y, $mo, '«ماه قبل» یعنی ماه شمسی قبل از ماه جاری.');
        }
        if (preg_match('/ماه\s*(?:ی\s*)?(بعد|بعدی|آینده|دیگر|دیگه)(?!\pL)/u', $text) === 1) {
            return $this->month(...$this->shift($today->getYear(), $today->getMonth(), 1));
        }
        if (preg_match('/(این|همین)\s*(ماه|دوره)|(ماه|دوره)\s*(?:ی\s*)?جاری/u', $text) === 1) {
            return $this->month($today->getYear(), $today->getMonth());
        }

        if (preg_match('/سال\s*(1[34]\d{2})/u', $text, $m) === 1) {
            return $this->year((int) $m[1]);
        }
        if ($this->has($text, 'پارسال') || preg_match('/سال\s*(?:ی\s*)?(قبل|گذشته|پیش)/u', $text) === 1) {
            return $this->year($today->getYear() - 1);
        }
        if ($this->has($text, 'امسال') || preg_match('/(این|همین|کل|تمام|طول|در)\s*سال|سال\s*(?:ی\s*)?جاری|^(?!.*(?:هر|چند|\d)\s*سال).*(?:درآمد|درامد|هزینه|سود|خرج|پرداخت)\S*\s*سال\s*$/u', $text) === 1) {
            return $this->year($today->getYear());
        }

        return null;
    }

    /** چند ماه یا چند روزِ پیوسته */
    private function span(string $text, CarbonImmutable $now, Jalalian $today): ?Period
    {
        if (preg_match('/(\d{1,2})\s*ماه(?:\s*ی)?\s*(?:گذشته|اخیر|قبل|آخر|پیش)/u', $text, $m) === 1 && (int) $m[1] > 1) {
            return $this->months($today->getYear() * 12 + $today->getMonth() - (int) $m[1], $today->getYear() * 12 + $today->getMonth() - 1, Jalali::digits($m[1]).' ماه اخیر');
        }
        if (preg_match('/(\d{1,2})\s*ماه(?:\s*ی)?\s*(?:آینده|بعد|بعدی|دیگر|دیگه)/u', $text, $m) === 1) {
            $start = $now->startOfDay();
            $end = $start->addDays(30 * (int) $m[1] + 1);

            return new Period(Period::WEEK, Jalali::digits($m[1]).' ماه آینده', $start, $end, $this->between($start, $end));
        }
        if (preg_match('/(\d{1,3})\s*روز(?:\s*ی)?\s*(گذشته|اخیر|قبل|آخر|آینده|بعد|بعدی|دیگر|دیگه)/u', $text, $m) === 1) {
            $ahead = in_array($m[2], ['آینده', 'بعد', 'بعدی', 'دیگر', 'دیگه'], true);
            $start = $ahead ? $now->startOfDay() : $now->startOfDay()->subDays((int) $m[1] - 1);
            $end = $start->addDays((int) $m[1] + ($ahead ? 1 : 0));

            return new Period(Period::WEEK, Jalali::digits($m[1]).' روز '.($ahead ? 'آینده' : 'اخیر'), $start, $end, $this->between($start, $end));
        }

        $names = implode('|', Jalali::MONTHS);
        // «مهر یا آبان»: دو ماهِ پشتِ هم
        if (preg_match('/(?<!\pL)('.$names.')(?:\s*ماه)?\s*(?:و|یا)\s*('.$names.')(?!\pL)/u', $text, $m) === 1) {
            $from = (int) array_search($m[1], Jalali::MONTHS, true);
            $to = (int) array_search($m[2], Jalali::MONTHS, true);
            $year = $to > $today->getMonth() ? $today->getYear() - 1 : $today->getYear();
            if ($to - $from === 1) {
                return $this->months($year * 12 + $from - 1, $year * 12 + $to - 1, $m[1].' و '.$m[2].' '.Jalali::digits($year));
            }
        }
        if (preg_match('/(?<!\pL)(?:از\s*|بین\s*)('.$names.')(?:\s*ماه)?\s*(1[34]\d{2})?\s*(?:تا|و)\s*('.$names.')(?:\s*ماه)?(?!\pL)\s*(1[34]\d{2})?/u', $text, $m) === 1) {
            $from = (int) array_search($m[1], Jalali::MONTHS, true);
            $to = (int) array_search($m[3], Jalali::MONTHS, true);
            $year = ($m[4] ?? '') !== '' ? (int) $m[4] : ($to > $today->getMonth() ? $today->getYear() - 1 : $today->getYear());
            $first = $m[2] !== '' ? (int) $m[2] : ($from > $to ? $year - 1 : $year);
            if ($first * 12 + $from <= $year * 12 + $to) {
                return $this->months($first * 12 + $from - 1, $year * 12 + $to - 1, $m[1].' تا '.$m[3].' '.Jalali::digits($year));
            }
        }

        return null;
    }

    /** ماه‌های پیوسته؛ شمارِ ماه = سال×۱۲ + ماه − ۱ */
    private function months(int $first, int $last, string $label): Period
    {
        $first = max($first, $last - 23);

        return new Period(Period::YEAR, $label, $this->startOf(intdiv($first, 12), $first % 12 + 1, 1), $this->startOf(intdiv($last + 1, 12), ($last + 1) % 12 + 1, 1),
            array_map(fn (int $n): string => sprintf('%04d-%02d', intdiv($n, 12), $n % 12 + 1), range($first, $last)));
    }

    /** دوازده ماهِ منتهی به ماهِ جاری — وقتی پرسش بازه ندارد و پاسخ در ماهِ جاری نیست */
    public function lastYear(?CarbonImmutable $now = null): Period
    {
        $today = Jalalian::fromDateTime(($now ?? CarbonImmutable::now())->setTimezone(Jalali::zone()));
        $last = $today->getYear() * 12 + $today->getMonth() - 1;

        return $this->months($last - 11, $last, '۱۲ ماه اخیر');
    }

    /** از امروز تا چند روز بعد — «چه برنامه‌ای داریم» آینده را می‌خواهد */
    public function ahead(int $days, ?CarbonImmutable $now = null): Period
    {
        $start = ($now ?? CarbonImmutable::now())->setTimezone(Jalali::zone())->startOfDay();
        if ($days === 1) {
            $today = Jalalian::fromDateTime($start);

            return $this->day($today->getYear(), $today->getMonth(), $today->getDay());
        }

        return new Period(Period::WEEK, Jalali::digits($days).' روز آینده', $start, $start->addDays($days), $this->between($start, $start->addDays($days)));
    }

    /** همان بازه، یک دوره عقب‌تر — برای «نسبت به قبل» */
    public function before(Period $period): Period
    {
        if ($period->kind === Period::DAY) {
            $day = Jalalian::fromDateTime($period->start->subDay());

            return $this->day($day->getYear(), $day->getMonth(), $day->getDay());
        }
        if ($period->kind === Period::WEEK) {
            $length = (int) $period->start->diffInDays($period->end);

            return new Period(Period::WEEK, 'هفته‌ی قبل از آن', $period->start->subDays($length), $period->start, $this->between($period->start->subDays($length), $period->start));
        }
        [$year, $month] = array_map(intval(...), explode('-', $period->periods[0]));
        $count = count($period->periods);
        if ($count === 1) {
            return $this->month(...$this->shift($year, $month, -1));
        }

        return $this->months($year * 12 + $month - 1 - $count, $year * 12 + $month - 2, $count === 12 && $month === 1 ? 'سال '.Jalali::digits($year - 1) : 'دوره‌ی قبل');
    }

    /** @return list<string> */
    private function between(CarbonImmutable $start, CarbonImmutable $end): array
    {
        $periods = [];
        for ($day = $start; $day < $end; $day = $day->addDays(20)) {
            $periods[] = Jalali::period($day->toMutable());
        }

        return array_values(array_unique([...$periods, Jalali::period($end->subDay()->toMutable())]));
    }

    /** پیش‌فرضِ پرسشِ مالیِ بی بازه: ماهِ جاری — و پاسخ همین را صریح می‌گوید */
    public function currentMonth(?CarbonImmutable $now = null): Period
    {
        $today = Jalalian::fromDateTime(($now ?? CarbonImmutable::now())->setTimezone(Jalali::zone()));

        return $this->month($today->getYear(), $today->getMonth(), 'بازه گفته نشده بود؛ ماه جاری در نظر گرفته شد.');
    }

    public function month(int $year, int $month, ?string $note = null): Period
    {
        [$ny, $nm] = $this->shift($year, $month, 1);

        return new Period(
            Period::MONTH,
            Jalali::MONTHS[$month].' '.Jalali::digits($year),
            $this->startOf($year, $month, 1),
            $this->startOf($ny, $nm, 1),
            [sprintf('%04d-%02d', $year, $month)],
            $note,
        );
    }

    public function year(int $year): Period
    {
        return new Period(
            Period::YEAR,
            'سال '.Jalali::digits($year),
            $this->startOf($year, 1, 1),
            $this->startOf($year + 1, 1, 1),
            array_map(fn (int $m) => sprintf('%04d-%02d', $year, $m), range(1, 12)),
        );
    }

    private function day(int $year, int $month, int $day): Period
    {
        $start = $this->startOf($year, $month, $day);

        return new Period(
            Period::DAY,
            Period::jalali($start, 'l j F Y'),
            $start,
            $start->addDay(),
            [sprintf('%04d-%02d', $year, $month)],
        );
    }

    private function week(CarbonImmutable $moment, string $label): Period
    {
        // شنبه آغازِ هفته‌ی ایرانی است
        $start = $moment->startOfDay()->subDays(($moment->dayOfWeek + 1) % 7);
        $end = $start->addDays(7);
        $periods = array_values(array_unique([Jalali::period($start->toMutable()), Jalali::period($end->subDay()->toMutable())]));

        return new Period(Period::WEEK, $label, $start, $end, $periods);
    }

    private function startOf(int $year, int $month, int $day): CarbonImmutable
    {
        [$gy, $gm, $gd] = CalendarUtils::toGregorian($year, $month, $day);

        return CarbonImmutable::create($gy, $gm, $gd, 0, 0, 0, Jalali::zone());
    }

    /** @return array{0: int, 1: int} */
    private function shift(int $year, int $month, int $by): array
    {
        $index = $year * 12 + ($month - 1) + $by;

        return [intdiv($index, 12), $index % 12 + 1];
    }

    private function has(string $text, string $word): bool
    {
        return preg_match('/(?<!\pL)'.$word.'(?!\pL)/u', $text) === 1;
    }
}
