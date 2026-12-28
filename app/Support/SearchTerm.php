<?php

namespace App\Support;

use App\Enums\ResidentRelation;
use App\Support\Information\UnitNumber;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Support\Facades\DB;

/**
 * عبارتِ جست‌وجوی مدیر، یکدست و خوانده (مرحلهٔ ۱۰ · فاز ۸؛ بندهای ۲۰ و ۴۱ ِ فایلِ معماری).
 *
 * فایلِ معماری چهار نمونه می‌آورد: «۱۰»، «مالک واحد ۱۰»، «علی احمدی» و «مستأجر واحد ۲۵». پیش از این فاز
 * دو تای آخر به `LIKE '%مالک واحد ۱۰%'` روی نام می‌رسیدند و هیچ‌چیز پیدا نمی‌شد؛ «۱۰» با ارقامِ فارسی هم
 * با شماره‌ی واحدِ لاتینِ «10» جور نمی‌شد. این‌جا عبارت یک بار یکدست می‌شود و اگر به شکلِ «[نقش] واحد N»
 * باشد، به جای متن، **واحد** و **نسبت** خوانده می‌شود — هر دو بعد درونِ همان مجتمع پرسیده می‌شوند.
 *
 * ⚠️ این کلاس هیچ پرسشی نمی‌زند و مرزِ مجتمع را نمی‌شناسد؛ آن کارِ پرسنده است.
 */
final class SearchTerm
{
    /** شماره‌ی واحد می‌تواند پسوندِ حرفی داشته باشد («۵ب»، «۵ ب»؛ `UnitNumber`). «مالک»، «مستأجر/مستاجر»، «ساکن» — با «ِ» ِ اضافه هم، چون پیش از خواندن حذف می‌شود. */
    private const PATTERN = '/^(?:(مالک|مستاجر|ساکن)\s*)?(واحد\s*)?([0-9A-Za-z][0-9A-Za-z\/-]{0,19}|[0-9]{1,6}[\s\x{200C}\-]*[آابپتثجچحخدذرزژسشصضطظعغفقکگلمنوهی]{1,3}|[0-9]{1,6}[\s\x{200C}\-]*(?:شرقی|غربی|شمالی|جنوبی|میانی|تجاری|همکف))$/u';

    private function __construct(
        /** عبارتِ یکدست برای جست‌وجوی متنی (نام، عنوان، متن). */
        public readonly string $text,
        /** همان با ارقامِ لاتین — برای شماره‌ی واحد، تلفن و کدِ ملی. */
        public readonly string $digits,
        /** شماره‌ی واحدی که عبارت به آن اشاره کرد، یا null. */
        public readonly ?string $unit,
        /** «واحد N» یا «مالک واحد N»: فقط همان واحد. «N» ِ تنها: هر واحدی که N در شماره‌اش هست. */
        public readonly bool $exactUnit,
        /** «مالک» یا «مستأجر»؛ «ساکن» یعنی هر دو (null). */
        public readonly ?ResidentRelation $relation,
    ) {}

    public static function parse(string $raw): self
    {
        $text = self::normalize($raw);
        $digits = (string) Digits::toLatin($text);

        $matched = preg_match(self::PATTERN, str_replace('أ', 'ا', $digits), $m) === 1;
        $keyword = $matched && ($m[1] !== '' || $m[2] !== '');

        // «ali» ِ تنها شماره‌ی واحد نیست؛ بی کلیدواژه، شماره باید رقم داشته باشد
        if (! $matched || (! $keyword && preg_match('/\d/', $m[3]) !== 1)) {
            return new self($text, $digits, null, false, null);
        }

        $relation = match ($m[1]) {
            'مالک' => ResidentRelation::Owner,
            'مستاجر' => ResidentRelation::Tenant,
            default => null,
        };

        return new self($text, $digits, $m[3], $keyword, $relation);
    }

    /** دو نویسه کمینه است — همان قاعده‌ی پیشین؛ «۱۰» دو نویسه است. */
    public function isSearchable(): bool
    {
        return mb_strlen($this->text) >= 2;
    }

    /**
     * یکدست‌سازیِ امن برای `LIKE`.
     *
     * - `%`، `_` و `\` حذف می‌شوند (دلیل در `SearchController::stripLikeWildcards`)؛
     * - «ي/ى/ك» ِ عربی ← «ی/ک»: نام‌ها با همین شکل ذخیره می‌شوند (`PersianName`)؛
     * - اعرابِ کوتاه (مثلِ «ِ» در «مالکِ واحدِ») حذف می‌شود؛ در هیچ نام و شماره‌ای معنا ندارد؛
     * - فاصله‌های پیاپی یکی می‌شوند.
     *
     * ⚠️ نیم‌فاصله **حذف نمی‌شود**: نامِ ذخیره‌شده آن را دارد و حذفش «LIKE» را بی‌نتیجه می‌کرد.
     */
    public static function normalize(string $raw): string
    {
        $text = str_replace(['%', '_', '\\'], '', $raw);
        $text = strtr($text, ['ي' => 'ی', 'ى' => 'ی', 'ك' => 'ک']);
        $text = (string) preg_replace('/[\x{064B}-\x{065F}\x{0670}]/u', '', $text);

        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    /** شکل‌های یک حرف؛ در متنِ ذخیره‌شده و در عبارتِ کاربر هر دو به ستونِ راست برمی‌گردند */
    private const SAME = [
        'أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ٱ' => 'ا', 'ي' => 'ی', 'ى' => 'ی', 'ئ' => 'ی', 'ؤ' => 'و',
        'ك' => 'ک', 'ة' => 'ه', 'ۀ' => 'ه', 'ء' => '', "\u{0654}" => '', "\u{200C}" => '', ' ' => '',
        '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
    ];

    /**
     * جست‌وجوی منعطفِ متن («جزئیات ۳»، بندهای ۱۱ و ۱۲): «مستاجر» همان «مستأجر» است، «محمد رضا» همان «محمدرضا»، و ترتیبِ واژه‌ها
     * مهم نیست؛ هر واژه باید در یکی از ستون‌ها باشد. ستون هنگامِ پرس‌وجو یکدست می‌شود، پس در MySQL و SQLite یک نتیجه می‌دهد و
     * داده‌ی ذخیره‌شده دست نمی‌خورد.
     *
     * @template TQuery of \Illuminate\Contracts\Database\Query\Builder
     *
     * @param  TQuery  $query
     * @param  array<int|string, string|Expression|list<string|Expression>>  $columns  نامِ ستون یا عبارتِ SQL، یا «رابطه ⇒ ستون‌هایش»
     * @return TQuery
     */
    public static function loose($query, array $columns, string $raw)
    {
        foreach (self::words($raw) as $word) {
            $query->where(function ($group) use ($columns, $word): void {
                foreach ($columns as $relation => $column) {
                    if (is_array($column)) {
                        $group->orWhereHas($relation, fn ($related) => $related->where(function ($inner) use ($column, $word): void {
                            foreach ($column as $name) {
                                self::orContains($inner, $name, $word);
                            }
                        }));
                    } else {
                        self::orContains($group, $column, $word);
                    }
                }
            });
        }

        return $query;
    }

    /**
     * جست‌وجوی آدم‌ها: نام، موبایل، «واحد N» و نقش، دقیقاً همان‌طور که در جدول دیده می‌شوند («مستاجر»، «علی مالک»، «مالک واحد ۱۰»).
     *
     * شماره‌ی کوتاه شماره‌ی واحد است، نه تکه‌ای از هر موبایلی: «۱۲» نباید همه‌ی ۰۹۱۲ها را بیاورد.
     *
     * @template TQuery of \Illuminate\Contracts\Database\Query\Builder
     *
     * @param  TQuery  $query
     * @param  array{name: string, phone: string, unit: string, role: string, labels: array<string, string>, extra?: list<string|Expression>}  $columns
     *                                                                                                                                                   `unit` و `role` عبارتِ SQL ِ ثابت‌اند، نه ورودیِ کاربر
     * @return TQuery
     */
    public static function people($query, array $columns, string $raw)
    {
        $term = self::parse($raw);
        if ($term->text === '') {
            return $query;
        }

        $unit = $columns['unit'];
        if ($term->exactUnit) {
            return $query->whereRaw(self::unitSql($unit).' = ?', [UnitNumber::key((string) $term->unit)])
                ->when($term->relation, fn ($q, ResidentRelation $relation) => $q->whereRaw($columns['role'].' = ?', [$relation->value]));
        }

        // موبایلی که با فاصله، خط تیره یا ۹۸+ نوشته شده یک شماره است، نه چند واژه
        if (preg_match('/^[\d\s\-+()]{5,}$/', $term->digits) === 1) {
            $digits = (string) preg_replace('/^(?:0098|98)(?=9)/', '', (string) preg_replace('/\D/', '', $term->digits));

            return $query->where(function ($group) use ($columns, $digits): void {
                $group->where($columns['phone'], 'like', '%'.$digits.'%');
                foreach ($columns['extra'] ?? [] as $extra) {
                    self::orContains($group, $extra, $digits);
                }
            });
        }

        $role = self::labels($columns['role'], $columns['labels']);
        foreach (self::words($raw) as $word) {
            $query->where(function ($group) use ($columns, $word, $unit, $role): void {
                foreach ([$columns['name'], $role, ...($columns['extra'] ?? [])] as $column) {
                    self::orContains($group, $column, $word);
                }
                if ($word === 'واحد') {
                    $group->orWhereRaw($unit.' is not null');
                } elseif (preg_match('/\d/', $word) === 1) {
                    $group->orWhereRaw(self::unitSql($unit).' = ?', [UnitNumber::key($word)]);
                    // شماره‌ی کوتاه (۱۲۵) کامل است؛ چهار رقمِ آخرِ موبایل هم نشانه‌ی رایجی است
                    $group->orWhere($columns['phone'], $word);
                    if (preg_match('/^\d{4}$/', $word) === 1) {
                        $group->orWhere($columns['phone'], 'like', '%'.$word);
                    }
                }
            });
        }

        return $query;
    }

    /** ستونِ شماره‌ی واحد به شکلِ `UnitNumber::key`: «2 شرقی» همان «2شرقی» و «5 a» همان «5A» است */
    public static function unitSql(string $column): string
    {
        return "upper(replace({$column}, ' ', ''))";
    }

    /** همان قاعده‌ی `loose` برای متنی که در دیتابیس نیست */
    public static function matches(string $text, string $raw): bool
    {
        $target = strtr((string) Digits::toLatin($text), self::SAME);

        return array_all(self::words($raw), fn (string $word): bool => str_contains($target, $word));
    }

    /**
     * برچسبِ فارسیِ یک ستونِ کلیدی در خودِ SQL، تا با همان واژه‌ای که در جدول دیده می‌شود پیدا شود.
     *
     * @param  array<int|string, string>  $labels  مقدارِ ستون ⇒ برچسب؛ همه از کد، نه از کاربر
     */
    public static function labels(string $column, array $labels): Expression
    {
        $quote = fn (int|string $text): string => "'".str_replace("'", "''", (string) $text)."'";
        $cases = array_map(fn (int|string $value, string $label): string => 'when '.$quote($value).' then '.$quote($label), array_keys($labels), $labels);

        return DB::raw('case '.$column.' '.implode(' ', $cases)." else '' end");
    }

    /** نامِ ماه و سالِ دوره‌ی `YYYY-MM` («دی ۱۴۰۵») */
    public static function periodLabel(string $column): Expression
    {
        $months = [];
        foreach (Jalali::MONTHS as $number => $name) {
            $months[sprintf('%02d', $number)] = $name;
        }

        return self::labels('substr('.$column.', 6, 2)', $months);
    }

    /** @return list<string> واژه‌های یکدست‌شده‌ی عبارت، بی `%` و `_` */
    public static function words(string $raw): array
    {
        $words = array_map(fn (string $word): string => strtr($word, self::SAME), explode(' ', self::normalize((string) Digits::toLatin($raw))));

        return array_slice(array_values(array_unique(array_filter($words, fn (string $w): bool => $w !== ''))), 0, 6);
    }

    /**
     * ستون فقط تا جایی یکدست می‌شود که به همین واژه مربوط است: شکل‌های حرفی که در واژه نیست نتیجه را عوض نمی‌کنند.
     *
     * ⚠️ همه‌ی جایگزینی‌ها با هم ۲۷ پرانتزِ تودرتو بودند و SQLite ِ پیش از ۳٫۴۶ با «parser stack overflow» رد می‌کرد (CI ِ e87654c)؛
     * MySQL هم برای هر ردیف کارِ بیهوده می‌کرد.
     *
     * @param  Builder  $query
     */
    private static function orContains($query, string|Expression $column, string $word): void
    {
        $sql = $query->getGrammar()->wrap($column);
        $bindings = [];
        foreach (self::SAME as $from => $to) {
            if ($to !== '' && ! str_contains($word, $to)) {
                continue;
            }
            $sql = 'replace('.$sql.', ?, ?)';
            array_push($bindings, $from, $to);
        }

        $query->orWhereRaw($sql.' like ?', [...$bindings, '%'.$word.'%']);
    }
}
