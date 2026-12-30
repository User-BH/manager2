<?php

namespace App\Services\Assistant\Understanding;

use App\Services\Assistant\Dashboard\Words;
use App\Services\Assistant\Question;
use App\Support\Jalali;

/**
 * پرسش چه **کاری** روی داده می‌خواهد («جزئیات ۶»، بندِ ۳): شمردن، جمع، بیشترین، آخرین، «هست یا نه»، مقایسه، یا یک ویژگیِ یک چیز
 * («مبلغش»، «شماره‌اش»، «کی تمام می‌شود»). فقط متن را می‌خواند؛ اینکه درباره‌ی کدام جدول است کارِ `Analyst` است.
 */
final class Inquiry
{
    public const COUNT = 'count';

    public const SUM = 'sum';

    public const AVERAGE = 'average';

    public const MAX = 'max';

    public const MIN = 'min';

    public const LATEST = 'latest';

    public const FIRST = 'first';

    public const NEXT = 'next';

    public const EXISTS = 'exists';

    public const COMPARE = 'compare';

    public const PERCENT = 'percent';

    public const LIST = 'list';

    /** واژه‌ی کار ← الگو؛ ترتیب مهم است: «بیشترین تعداد» بیشترین است */
    private const OPERATIONS = [
        self::PERCENT => 'چند درصد|درصد',
        self::COMPARE => 'مقایسه|نسبت به (?:ماه|سال|هفته|دوره)|بیشتر شده|کمتر شده|زیاد شده|کم شده|افزایش (?:داشته|پیدا)|کاهش (?:داشته|پیدا)|تغییری? کرده',
        self::AVERAGE => 'میانگین|متوسط|معدل',
        self::MAX => 'بیشترین\S*|بیشتر از همه|از همه بیشتر|بیشتر از بقیه|بالاترین|گران ?تر\S*|گرون ?تر\S*|بزرگ ?تر\S*|سنگین ?تر\S*|پر ?(?:هزینه|درامد|خرج|بازدید|کار|متراژ) ?تر\S*|بدهکار ?تر\S*|بیشترین|محبوب ?ترین|بهترین|بلندترین|پرامتیازترین',
        self::MIN => 'کمترین\S*|کمتر از همه|از همه کمتر|کمتر از بقیه|پایین ?ترین|ارزان ?تر\S*|ارزون ?تر\S*|کوچک ?تر\S*|کم ?(?:هزینه|درامد|خرج) ?تر\S*|بدترین',
        self::LATEST => 'اخرین|اخرینش|اخری|جدیدترین|جدید ترین|تازه ?ترین|اخیرترین',
        self::FIRST => 'اولین|قدیمی ?ترین',
        self::NEXT => 'بعدی\S*|نزدیک ?ترین|زودتر|زودترین|زودتر از همه|رو به پایان|رو به اتمام|در حال اتمام|پیش رو',
        self::COUNT => 'چند ?تا|چن ?تا|چندتاست|چند نفر\S*|چند مورد|تعداد|چند عدد',
        self::SUM => 'مجموع|جمع|جمعا|سرجمع|روی هم|رو هم|کلا|در کل|مبلغ کل|کل مبلغ',
    ];

    /** نقشِ خواسته‌شده ← الگو */
    private const WANTS = [
        'phone' => 'شماره ?(?:اش|ش|تلفن|تماس|موبایل|همراه)\S*|تلفن\S*|موبایل\S*|زنگ بزن\S*|تماس بگیر\S*|شماره(?= (?!کارت|پلاک|واحد|قبض|قرارداد|حساب|شبا|پیگیری|\d))',
        'whose' => 'مال (?:کی\S*|چه کس\S*)|صاحب\S*|به نام کی\S*',
        'who' => 'کیست|کیه|کیا|کیان|کیند|چه کس\S*|کدام (?:شخص|نفر|فرد)|کدوم (?:شخص|نفر|فرد)|مال کی|برای کیه|از کی|با کی|به کی|توسط|از طرف',
        'when' => 'چه زمان\S*|چه تاریخ\S*|چه روز\S*|چه موقع|کی هست|تا کی|از کی تا|چه وقت|مهلت\S*|سررسید\S*|تاریخ\S*',
        'hour' => 'ساعت چند|چه ساعت\S*|چه ساعتی',
        'where' => 'کجا\S*|محل\S*|کدام (?:طبقه|قسمت)',
        'money' => 'چقدر\S*|چقد\S*|چه مبلغ\S*|مبلغ\S*|قیمت\S*|چنده|چند است|چند شد\S*|چند میشه|چند می شود|چند بود\S*|هزینه اش|هزینش',
        'text' => 'متن\S*|شرح\S*|توضیح\S*|جزییات\S*|چی نوشته|چه نوشته|چی گفته',
        'state' => 'وضعیت\S*|در چه حال\S*|به کجا رسید\S*',
        'type' => 'چه نوع\S*|نوعش|دسته ?اش|از چه نوع',
    ];

    /** «کی» با این‌ها زمان است و بی این‌ها شخص */
    private const TIME_VERBS = '/تموم|تمام|شروع|میاد|می ?اید|میشه|می ?شود|برگزار|صادر شد|ثبت شد|منقضی|می ?رسد|میرسه|است$|هست$|بود$|باید|تا چه|سررسید|مهلت|انجام می ?شود|انجام میشه|شده$/u';

    private const PERSON_VERBS = '/داده|کرده(?!ایم)|انجام مید|انجام می ?ده|گفته|نوشته|فرستاده|ساخته|گرفته|زده|بدهکار|طلبکار|نداده|نکرده|ثبت کرد|پرداخت کرد|رزرو کرد|مسئول|ساکن|زندگی|می ?نشیند|میشینه/u';

    /** عدد، فعلِ «می…» و «چه روزایی»: هیچ‌کدام نامِ چیزی نیست */
    private const NOISE = '/^[\d:.,]+$|^ن?می(?!ز$|لاد|نا$|دان|ترا|لگرد|وه|خ)\pL{2,}|^روز(?!نامه)|^تر$|^پر(?:هزینه|خرج|درامد|سود)|^(?:گران|گرون|ارزان|ارزون|بزرگ|کوچک|سنگین|زود|پر|کم)\pL*.?تره?$/u';

    private const PERIOD_WORDS = ['امروز', 'دیروز', 'پریروز', 'فردا', 'پسفردا', 'هفته', 'ماه', 'سال', 'امسال', 'پارسال', 'گذشته', 'اینده', 'جار', 'قبل', 'قبلی', 'پیش', 'بعد', 'بعدی', 'اخیر', 'دوره', 'روز', 'فروردین', 'فرورد', 'اردیبهشت', 'خرداد', 'تیر', 'مرداد', 'شهریور', 'مهر', 'ابان', 'اذر', 'دی', 'بهمن', 'اسفند', 'تاکنون', 'تاالان', 'ابتدا', 'اول', 'شب'];

    /** @param  list<string>  $words
     * @param  list<string>  $wants
     * @param  list<string>  $ignore
     */
    private function __construct(
        public readonly Question $question,
        public readonly string $letters,
        public readonly array $words,
        public readonly string $operation,
        public readonly array $wants,
        /** «۳ هزینه‌ی آخر»، «پنج بدهکارِ اول» */
        public readonly ?int $top,
        /** «بیشتر از ۵ میلیون»: [کمینه، بیشینه، یکا] @var array{0: float|null, 1: float|null, 2: string}|null */
        public readonly ?array $range,
        /** پرسش صریحاً همه‌ی زمان‌ها را خواسته */
        public readonly bool $ever,
        public readonly ?string $by,
        private readonly array $ignore,
    ) {}

    /** @param  list<string>  $ignore  واژه‌هایی که نامِ خودِ همین مجتمع‌اند، نه نامِ یک ردیف */
    public static function of(Question $question, array $ignore = []): self
    {
        $letters = Words::letters($question->text);
        $wants = [];
        foreach (self::WANTS as $role => $pattern) {
            if (preg_match('/(?<!\pL)(?:'.$pattern.')(?!\pL)/u', $letters) === 1) {
                $wants[] = $role;
            }
        }
        if (preg_match('/(?<!\pL)کی(?!\pL)/u', $letters) === 1 && ! in_array('who', $wants, true) && ! in_array('when', $wants, true)) {
            $wants[] = preg_match(self::PERSON_VERBS, $letters) === 1 || preg_match(self::TIME_VERBS, $letters) !== 1 ? 'who' : 'when';
        }

        return new self($question, $letters, Words::of($question->text), self::operation($letters, $wants), $wants, self::top($letters), self::range($letters),
            preg_match('/(?<!\pL)(?:تا ?کنون|تا ?حالا|تا الان|از اول|از ابتدا|کل دوره|همیشه|هیچ وقت|تا به حال)(?!\pL)/u', $letters) === 1, self::by($letters), $ignore);
    }

    /** پرسش کاری فراتر از «نشان بده» می‌خواهد */
    public function analytic(): bool
    {
        return $this->operation !== self::LIST || $this->wants !== [] || $this->range !== null || $this->top !== null || $this->by !== null;
    }

    public function is(string ...$operations): bool
    {
        return in_array($this->operation, $operations, true);
    }

    public function wants(string $role): bool
    {
        return in_array($role, $this->wants, true);
    }

    public function says(string $pattern): bool
    {
        return preg_match('/(?<!\pL)(?:'.$pattern.')/u', $this->letters) === 1;
    }

    /**
     * واژه‌هایی که نه کارِ پرسش‌اند، نه زمان، نه نامِ جدول و ستون: نامِ چیزی درونِ ردیف‌ها.
     *
     * @param  list<string>  $known
     * @return list<string>
     */
    public function rest(array $known, bool $timed): array
    {
        $fluff = [...self::fluff(), ...$this->ignore, ...($timed ? self::PERIOD_WORDS : [])];

        return array_values(array_unique(array_filter($this->words, fn (string $w): bool => preg_match(self::NOISE, $w) !== 1 && ! in_array($w, $fluff, true) && ! Words::has($w, $known))));
    }

    /** «واحد ۳ شارژ آذر را داده؟» — پاسخش با «بله» یا «خیر» شروع می‌شود */
    public function yesNo(): bool
    {
        return $this->is(self::EXISTS) || ($this->is(self::LIST) && $this->wants === [] && preg_match('/[؟?]|^\s*آیا/u', $this->question->original) === 1
            && ! $this->says('چه|چی\S*|چند\S*|چقد\S*|کی\S*|کجا\S*|کدام\S*|کدوم\S*|چطور\S*|چرا'));
    }

    /** @param  list<string>  $wants */
    private static function operation(string $letters, array $wants): string
    {
        // «کدام واحد اجاره‌ی بیشتری می‌دهد»؛ «بیشتر از ۵ میلیون» شرط است
        if (preg_match('/(?<!\pL)(?:کدام|کدوم|چه کس\S*|کی|از کجا|از چی)(?!\pL).*(?<!\pL)(بیشتر|کمتر)ی?(?!\pL)(?! از)/u', $letters, $m) === 1) {
            return $m[1] === 'بیشتر' ? self::MAX : self::MIN;
        }
        foreach (self::OPERATIONS as $operation => $pattern) {
            if (preg_match('/(?<!\pL)(?:'.$pattern.')(?!\pL)/u', $letters) === 1) {
                // «بیشتر از ۵ میلیون» شرط است، نه بیشترین؛ «سرویس بعدی کی است» یک ویژگی از نوبتِ بعد
                return $operation;
            }
        }
        // «چند واحد داریم» شمردن است؛ «چند روز مانده»، «چند متر» و «چند است» ویژگیِ یک چیز
        if (preg_match('/(?<!\pL)چند (?!روز|متر|ریال|تومان|ساعت|درصد|سال|ماه|است|شد|میشه|می شود|بود|وقت)\pL/u', $letters) === 1 && preg_match('/ساعت چند/u', $letters) !== 1) {
            return self::COUNT;
        }
        if ($wants === [] && (preg_match('/^ایا /u', $letters) === 1 || preg_match('/(?<!\pL)(?:داریم|دارم|دارد|داره|دارن|دارند|هست|هستش|هستن|مونده|مانده|وجود دارد|وجود داره)$/u', $letters) === 1)
            && preg_match('/(?<!\pL)(?:چه|چی|کدام|کدوم|چطور|همه|تمام|لیست|فهرست)(?!\pL)|هایی که|کسانی|اونایی/u', $letters) !== 1) {
            return self::EXISTS;
        }

        return self::LIST;
    }

    private static function top(string $letters): ?int
    {
        return preg_match('/(?<!\d)(\d{1,2})\s*(?:تا(?:ی)?|مورد|نفر|\pL+)?\s*(?:\pL+\s*){0,2}(?:اخر|اخیر|اول|برتر|بدهکارتر)(?!\pL)/u', $letters, $m) === 1
            || preg_match('/(?:اخرین|اولین|بیشترین|کمترین|بالاترین)\s*(\d{1,2})(?!\d)/u', $letters, $m) === 1 ? max(1, min(30, (int) $m[1])) : null;
    }

    /** @return array{0: float|null, 1: float|null, 2: string}|null */
    private static function range(string $letters): ?array
    {
        $amount = Numbers::AMOUNT;
        if (preg_match('/بین\s*'.$amount.'\s*(?:تا|و)\s*'.$amount.'/u', $letters, $m) === 1) {
            $scale = $m[2] !== '' ? $m[2] : ($m[5] ?? '');
            $unit = $m[3] !== '' ? $m[3] : ($m[6] ?? '');

            return [Numbers::amount($m[1], $scale, $unit), Numbers::amount($m[4], $m[5] ?? '', $m[6] ?? $unit), $unit];
        }
        if (preg_match('/(?:بیشتر|بالاتر|بالا|بیش|زیادتر|بزرگ ?تر|گران ?تر)\s*(?:از\s*)?(?:ی\s*)?'.$amount.'/u', $letters, $m) === 1 || preg_match('/'.$amount.'\s*به بالا/u', $letters, $m) === 1) {
            return [Numbers::amount($m[1], $m[2] ?? '', $m[3] ?? ''), null, $m[3] ?? ''];
        }
        if (preg_match('/(?:کمتر|پایین ?تر|زیر|کوچک ?تر|ارزان ?تر)\s*(?:از\s*)?(?:ی\s*)?'.$amount.'/u', $letters, $m) === 1 || preg_match('/'.$amount.'\s*به پایین/u', $letters, $m) === 1) {
            return [null, Numbers::amount($m[1], $m[2] ?? '', $m[3] ?? ''), $m[3] ?? ''];
        }

        return null;
    }

    /** «به تفکیکِ دسته»، «هر ماه چقدر»، «کدام واحد بیشترین…» */
    private static function by(string $letters): ?string
    {
        $groups = ['month' => 'ماه', 'type' => 'دسته|نوع|بابت|مورد|بخش|زمینه|چیز\S*', 'unit' => 'واحد', 'who' => 'کس\S*|نفر|شخص|مالک|مستاجر|ساکن|کی'];
        foreach ($groups as $by => $words) {
            if (preg_match('/(?:به تفکیک|بر ?اساس|برحسب|به ازای)\s*(?:هر\s*)?(?:'.$words.')(?!\pL)|(?<!\pL)هر (?:'.$words.') (?:چقدر|چند|چه)|(?<!\pL)(?:کدام|کدوم|چه|توی چه|برای چه|تو چه) ?(?:'.$words.')(?!\pL).*(?<!\pL)(?:بیشتر\S*|کمتر\S*|پر\S* ?تر\S*)/u', $letters) === 1) {
                return $by;
            }
        }

        if (preg_match('/(?<!\pL)(?:از|سر) (?:کجا|چی|چه چیز\S*)(?!\pL).*(?:بیشتر|کمتر)(?!\pL|ین)/u', $letters) === 1) {
            return 'type';
        }
        // «بین آذر و دی کدام پرهزینه‌تر بود»
        $month = '(?:'.implode('|', array_map(Words::letters(...), Jalali::MONTHS)).')';
        if (preg_match('/(?<!\pL)'.$month.' (?:و|یا) '.$month.'(?!\pL)/u', $letters) === 1 && preg_match('/کدام|کدوم/u', $letters) === 1) {
            return 'month';
        }

        return preg_match('/(?<!\pL)(?:ماه به ماه|ماهانه چقدر|ماهیانه چقدر)|(?:میانگین|متوسط).*(?:ماهانه|ماهیانه|هر ماه|در ماه)|(?:ماهانه|ماهیانه).*(?:میانگین|متوسط)/u', $letters) === 1 ? 'month' : (preg_match('/(?<!\pL)(?:به تفکیک|دسته بندی)/u', $letters) === 1 ? 'type' : null);
    }

    /** @return list<string> */
    private static function fluff(): array
    {
        static $fluff = null;

        if ($fluff !== null) {
            return $fluff;
        }
        $said = 'توی تو بهش بهم باهاش زنگ بزنم بزنیم تماس بگیرم بگیریم چیکار چیکارست چکاره وقت پولی بار باری باره بین درصد وضع خبر مورد ثبت انجام مسئول نسبت همسایه وصول دریافت بازیم تا مهمترین مهم '
            .'مجتمع ساختمان واحد نفر فعلا مبلغ شماره تلفن ریال تومان تومن مشخص اطلاع خبر دیدن ایجاد ثبت تغییر گرفتن ارسال پرداخت بیشترین کمترین بیشتر کمتر اخرین اولین گران گرون ارزان میانگین متوسط مقایسه نسبت تفکیک اساس '
            .'ساعت تاریخ زمان کس کسی کسانی شخص فرد افراد من شما موجود کنونی کلا روی هم سر جمع مونده مانده باقی چنده چقدره چیا چیاست چیان کدومه کدوما کدوماست کیا کیان باشد باشه بوده گفته نوشته چطوره شماره‌ش '
            .'بدانم بدونم بده لیستش همشون همشو کامل دقیق جزییات جزئیات بیار بذار نشونم نشون بفهمم خوانده بررسی حدود تقریبا دیگه دیگر هنوز اصلا واقعا الانه همین همون همان اونا اینا مثلا یعنی بابت خاطر سمت طرف میخواد خواسته زودتر بهترین بدترین بزرگ کوچک پر هزینه‌ش درصد نسبت رقم عدد حساب گزارش خلاصه امار '
            .'میلیون ملیون میلیارد هزار دارن ندارن دارند دادم دادیم کردم کردیم میکنم میکنن میکنه میدم گرفتم داشتم زندگی کسایی نفره رقم ولی اما البته چون فقط هستیم تموم اتمام یکی اونی انهایی انها اینها بگید دقیقا مجموعشون شون خالص کنه کردیم کردن شدن شدند کردند داشتند نفرات الباقی اسمش اسمشون اسامی نامشان واسه رو تک شخصی '
            .'سه چهار پنج بریز ببین چک صادر صادره صدور صادرشده انجام میده میدن میدهد میاد اومده امده رفته هستش هستن بودن داشتن داشتیم داشته داشتم مربوطه مربوط مجموعا بگین بفرما بفرمایید عزیز جان میگی میشه';

        // هم ریشه و هم شکلِ نوشته‌شده: ریشه‌ی «ثبتش» «ثبت» است و ریشه‌ی «ثبت» «ایجاد»
        return $fluff = array_values(array_unique([...Words::of($said), ...explode(' ', Words::letters($said))]));
    }
}
