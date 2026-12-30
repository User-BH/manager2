<?php

namespace App\Services\Assistant\Understanding;

use App\Services\Assistant\ToolResult;
use App\Support\Jalali;
use Illuminate\Support\Arr;

/** جمله‌ی پاسخ: اول همان که پرسیده شد، بعد مشخصات یا جدولِ ردیف‌ها. هیچ عدد و نامی جز آنچه در ردیف‌هاست نمی‌سازد. */
final class Teller
{
    private const ROWS = 10;

    private const ALL_ROWS = 30;

    /** ستونِ جدول در پنجره‌ی باریکِ دستیار */
    private const COLUMNS = 4;

    private const NEGATIVE = ['هست' => 'وجود ندارد', 'دارید' => 'ندارید', 'ثبت شده' => 'ثبت نشده است', 'صادر شده' => 'صادر نشده است'];

    /**
     * یک ردیف.
     *
     * @param  array<string, mixed>  $row
     * @param  string|null  $by  ستونی که ردیف با آن برگزیده شده؛ مقدارش هم در جمله می‌آید
     */
    public function one(Finding $finding, array $row, ?string $lead = null, bool $told = false, ?string $by = null): ToolResult
    {
        $data = $finding->data;
        $title = (string) $data->role('title');
        $single = (bool) $data->get('single', false);
        $name = Values::show($row, $title, 90) ?? $data->noun;
        $quoted = $data->get('titled') === null ? '«'.$name.'»' : $data->get('titled').$name;

        $direct = [];
        $wanted = $told ? [] : $finding->wanted();
        foreach (array_diff($wanted, $single ? [] : [$title]) as $spec) {
            $direct[$spec] = ToolResult::fact($data->label($spec) ?: 'مقدار', Values::show($row, $spec, 400) ?? 'ثبت نشده');
        }
        // آنچه همیشه همراهِ نام گفته می‌شود: ساعتِ شیفت
        $along = [...$direct];
        foreach ($told ? [] : [...($by === null || $by === $title ? [] : [$by]), ...$data->get('tell', [])] as $spec) {
            if (! isset($along[$spec]) && ($value = Values::show($row, $spec)) !== null) {
                $along[$spec] = ToolResult::fact($data->label($spec), $value);
            }
        }

        $facts = [];
        foreach ($data->fields as $spec => $label) {
            $value = isset($along[$spec]) || ($spec === $title && ! $told) ? null : Values::show($row, $spec, 600);
            if ($value !== null) {
                $facts[] = ToolResult::fact($label, $value);
            }
        }

        $said = implode('، ', array_map(fn (array $fact): string => str_starts_with($fact['value'], $fact['label']) ? $fact['value'] : $fact['label'].($single ? ': ' : ' ').$fact['value'], array_values($along)));
        $yes = $lead === null && ! $single && $finding->inquiry->yesNo() && ($finding->views !== [] || $finding->inquiry->is(Inquiry::EXISTS)) ? 'بله، ' : '';
        $what = $finding->noun().$finding->scope();
        $headline = match (true) {
            $told => (string) $lead,
            $single => $said === '' ? $data->noun.':' : $said.'.',
            $lead !== null => $lead.': '.$quoted.($said === '' ? '' : ' — '.$said).'.',
            // «نگهبان امروز کیست»: خودِ نام جواب است
            in_array($title, $wanted, true) => $what.': '.$name.($said === '' ? '' : ' — '.$said).'.',
            $said !== '' => $yes.$quoted.' — '.$said.'.',
            $finding->rest !== [] || $finding->inquiry->question->unit !== null || $finding->inquiry->question->person !== null => $yes.$what.': '.$quoted.'.',
            default => $yes.'یک '.$what.' '.$data->get('verb', 'هست').': '.$quoted.'.',
        };
        $result = ToolResult::found($headline, $facts, period: $finding->shown());

        return $data->get('open') !== null && isset($row['id']) ? $result->linked('باز کردن «'.$name.'»', str_replace('{id}', (string) $row['id'], (string) $data->get('open'))) : $result;
    }

    /**
     * @param  non-empty-list<array<string, mixed>>  $rows
     * @param  list<array{label: string, value: string}>  $facts
     */
    public function many(Finding $finding, array $rows, string $headline, array $facts, bool $complete): ToolResult
    {
        $data = $finding->data;
        // نام، بعد آنچه پرسیده شد، بعد بقیه
        $title = $finding->merged ? $data->get('merge')['key'] : (string) $data->role('title');
        $columns = [$title => $data->label($title)];
        foreach ([...$finding->wanted(), ...array_keys($data->columns())] as $spec) {
            $columns[$spec] ??= $data->label($spec);
        }
        $columns = array_filter($columns, fn (string $label, string $spec): bool => $label !== '' && Arr::first($rows, fn (array $row): bool => Values::show($row, $spec) !== null) !== null, ARRAY_FILTER_USE_BOTH);
        $columns = array_slice($columns, 0, self::COLUMNS, true);

        $limit = $finding->inquiry->says('همه|تمام|کل|کلیه|کامل|لیست|فهرست') ? self::ALL_ROWS : self::ROWS;
        if (! $complete) {
            $facts[] = ToolResult::fact('توجه', 'ردیف‌ها خیلی زیاد بود و همه خوانده نشد؛ عدد دقیق در خود صفحه است');
        }

        return ToolResult::found(
            $headline,
            $facts,
            period: $finding->shown(),
            columns: array_values($columns),
            rows: array_map(fn (array $row): array => array_map(fn (string $spec): string => Values::show($row, $spec, 70) ?? '—', array_keys($columns)), array_slice($rows, 0, $limit)),
            more: count($rows) > $limit,
        );
    }

    public function nothing(Finding $finding): ToolResult
    {
        $unit = $finding->inquiry->question->unit;
        if ($unit !== null && $finding->views === [] && $finding->data->noun === 'واحد') {
            return ToolResult::notFound('واحد '.Jalali::digits($unit).' در این مجتمع ثبت نشده است.');
        }
        $verb = (string) $finding->data->get('verb', 'هست');
        $what = $finding->noun().$finding->scope();
        $empty = $finding->views === [] && $finding->scope() === '' ? $finding->data->get('empty') : null;

        return ToolResult::notFound(
            ($finding->inquiry->is(Inquiry::EXISTS) || ($finding->views !== [] && $finding->inquiry->yesNo()) ? 'خیر، ' : '').($empty ?? (str_contains($verb, 'شده') ? 'هیچ '.$finding->any().$finding->scope() : $what).' '.(self::NEGATIVE[$verb] ?? 'وجود ندارد').'.'),
            $finding->shown(),
        );
    }

    /**
     * «واحد ۳ شارژ آذر را داده؟» ← خیر، و وضعِ واقعیِ همان قبض‌ها.
     *
     * @param  non-empty-list<array<string, mixed>>  $rows  همان ردیف‌ها بی شرطِ حالت
     */
    public function instead(Finding $finding, array $rows): ToolResult
    {
        $denial = $this->nothing($finding);
        $data = $finding->data;
        // «واحد ۳ خالی است؟»
        if ($finding->inquiry->question->unit !== null && $data->role('title') === $data->role('unit') && $data->get('merge') === null && $finding->views[0][1] !== '') {
            return $this->one(new Finding($data, $finding->inquiry, [], [], [], null, false), $rows[0], ($finding->inquiry->yesNo() ? 'خیر، ' : '').'واحد '.Jalali::digits($finding->inquiry->question->unit).' '.$finding->views[0][1].' نیست.', told: true);
        }
        $headline = ($finding->inquiry->yesNo() && ! str_starts_with($denial->headline, 'خیر') ? 'خیر، ' : '').$denial->headline;
        $plain = new Finding($finding->data, $finding->inquiry, [], [], $finding->rest, $finding->period, $finding->said);

        return count($rows) === 1 ? $this->one($plain, $rows[0], $headline, told: true) : $this->many($plain, $rows, $headline, [], true);
    }

    /** نامی که در این جدول نیست @param  list<array<string, mixed>>  $rows */
    public function missing(Finding $finding, array $rows): ?ToolResult
    {
        $said = $finding->named();
        $total = count($rows);

        return $said === '' ? null : ToolResult::notFound(
            'در '.$finding->plural().$finding->scope().' چیزی با «'.$said.'» پیدا نشد'.($total === 0 ? '.' : '؛ '.Jalali::digits($total).' '.$finding->noun().' دیگر هست.'),
            $finding->shown(),
        );
    }

    /**
     * گروه‌ها، بزرگ‌ترین یا تازه‌ترین اول.
     *
     * @param  non-empty-array<string, array{count: int, sum: float}>  $groups
     */
    public function groups(Finding $finding, array $groups, string $label, bool $byMoney, bool $extreme, bool $least): ToolResult
    {
        $show = fn (array $group): string => $byMoney ? self::amount($group['sum'], (string) $finding->money) : Jalali::digits($group['count']).' '.$finding->data->noun;
        $first = array_key_first($groups);
        $rows = [];
        foreach (array_slice($groups, 0, 12, true) as $name => $group) {
            $rows[] = $byMoney ? [(string) $name, self::amount($group['sum'], (string) $finding->money), Jalali::digits($group['count'])] : [(string) $name, Jalali::digits($group['count'])];
        }

        return ToolResult::found(
            $extreme ? ($least ? 'کمترین ' : 'بیشترین ').$finding->noun().$finding->scope().': «'.$first.'» با '.$show($groups[$first]).'.' : $finding->plural().$finding->scope().' به تفکیک '.$label.':',
            period: $finding->shown(),
            columns: $byMoney ? [$label, 'مبلغ', 'تعداد'] : [$label, 'تعداد'],
            rows: $rows,
            more: count($groups) > 12,
        );
    }

    /**
     * سهمِ هر دسته از یک جمع، بزرگ‌ترین اول.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array{label: string, value: string}>
     */
    public function shares(Finding $finding, array $rows): array
    {
        $facts = array_map(fn (string $spec): array => ToolResult::fact('جمع '.$finding->data->label($spec), self::amount(self::sum($rows, $spec), $spec)), $finding->data->get('sumsOf', []));
        $type = $finding->data->role('type');
        if ($facts !== [] || $type === null || count($rows) < 2) {
            return $facts;
        }
        $sums = [];
        foreach ($rows as $row) {
            $name = Values::show($row, $type, 40) ?? 'سایر';
            $sums[$name] = ($sums[$name] ?? 0) + (Values::number($row, (string) $finding->money) ?? 0);
        }
        arsort($sums);
        foreach (count($sums) < 2 ? [] : array_slice($sums, 0, 5, true) as $name => $sum) {
            $facts[] = ToolResult::fact((string) $name, self::amount($sum, (string) $finding->money));
        }

        return $facts;
    }

    /** @param  list<array<string, mixed>>  $rows */
    public static function sum(array $rows, string $spec): float
    {
        return array_sum(array_map(fn (array $row): float => Values::number($row, $spec) ?? 0.0, $rows));
    }

    public static function amount(float|int $value, string $spec): string
    {
        if (str_ends_with($spec, '|area')) {
            return Jalali::quantity(round($value, 1)).' متر';
        }

        return preg_match('/\|(?:money|rial)$/', $spec) === 1 ? Jalali::money($value).' ریال' : Jalali::quantity(round($value, 1));
    }
}
