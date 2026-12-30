<?php

namespace App\Services\Assistant;

use App\Models\Complex;
use App\Models\ComplexMembership;
use App\Services\Assistant\Dashboard\Catalog;
use App\Services\Assistant\Dashboard\Words;
use Illuminate\Support\Collection;

/**
 * «مجتمعِ X» در متنِ پرسش (بندِ ۴.۸).
 *
 * سیاستِ محصول: در داشبوردِ یک مجتمع دستیار **فقط** همان مجتمع را می‌خواند. پرسش درباره‌ی مجتمعِ دیگر — حتی
 * مجتمعِ دیگرِ همین حساب — پاسخِ داده نمی‌گیرد، بلکه راهنمایی: زمینه با تعویضِ صریحِ مجتمع (منوی آدمک) عوض می‌شود و
 * همه‌ی مجوزها از نو سنجیده می‌شوند. نامِ مجتمعی که کاربر عضوش نیست بازگو نمی‌شود (نه «هست» نه «نیست»).
 * فقط سوپر ادمین در زمینه‌ی سکو مجتمع را با نام می‌جوید — با audit.
 */
final class ComplexMention
{
    /** واژه‌هایی که پس از «مجتمع» نام نیستند */
    private const NOT_A_NAME = 'من|ما|خود|خودم|خودمان|فعلی|جاری|این|همین|را|رو|در|از|چه|چند|کجا|کجاست|کیست|چیست|چیه|است|هست|و|به|با|برای|که|تا|کی|چرا|داریم|دارد|دارم|دارید|هستند|هستیم|تمام|خالی|معلق|فعال|شد|شده|می|باز|بسته|نو|جدید|تازه|دیگر|دیگری';

    /** واژه‌هایی که پس از نام می‌آیند */
    private const AFTER = 'چه|کیست|کیه|چیست|چیه|کجاست|کجا|را|رو|است|هست|در|از|کدام|چند|مدیر|مدیران|آدرس|نوع|تلفن|شماره|واحد|اطلاعات|مشخصات|و';

    private const VERBS = ['کیا', 'کیان', 'چیا', 'تموم', 'تمام', 'بدهی', 'میده', 'هستن', 'بدونم', 'بدانم', 'طبقه', 'سود', 'سال', 'ماه', 'امروز', 'دیروز', 'فردا', 'باز', 'تعطیل', 'بسته'];

    /** پیشوندهای عمومیِ نامِ مجتمع؛ «آفتاب» همان «مجتمع مسکونی آفتاب» است */
    private const GENERIC = ['مجتمع', 'مسکونی', 'تجاری', 'برج', 'ساختمان', 'شهرک', 'اداری'];

    public function phrase(Question $question): ?string
    {
        $pattern = '/مجتمع\s+(?!(?:'.self::NOT_A_NAME.')(?!\pL))(.{2,40}?)(?=\s+(?:'.self::AFTER.')(?!\pL)|\s*$)/u';

        return preg_match($pattern, $question->text, $m) === 1 && ! $this->ordinary($m[1]) ? trim($m[1]) : null;
    }

    /** پرسش در زمینه‌ی یک مجتمع، درباره‌ی مجتمعی دیگر است؟ پاسخِ «اجازه نیست» با راهنما، وگرنه null */
    public function crossContext(AssistantContext $context, Question $question): ?ToolResult
    {
        $phrase = $this->phrase($question);
        if ($context->complex === null || $phrase === null || $this->names($context->complex->name, $phrase)) {
            return null;
        }

        $active = $context->complex->name;
        // عضویت‌های خودِ حساب در **همه‌ی** مجتمع‌ها — دامنه‌ی مستأجر فقط مجتمعِ فعال را نشان می‌داد
        $own = ComplexMembership::withoutGlobalScopes()->where('user_id', $context->user->id)->whereIn('status', ComplexMembership::LIVE)
            ->join('complexes', 'complexes.id', '=', 'complex_memberships.complex_id')
            ->pluck('complexes.name')
            ->first(fn (string $name) => $this->names($name, $phrase));

        return ToolResult::forbidden($own !== null
            ? "این پرسش درباره‌ی «{$own}» است و دستیار در این داشبورد فقط داده‌ی «{$active}» را می‌خواند. برای پرسش درباره‌ی «{$own}»، از منوی حساب به همان مجتمع بروید."
            : "دستیار در این داشبورد فقط داده‌ی «{$active}» را می‌خواند؛ درباره‌ی مجتمع دیگری پاسخ نمی‌دهد.");
    }

    /**
     * مجتمع‌هایی که سوپر ادمین در زمینه‌ی سکو با نام پرسیده — داده‌ی آزمایشی فقط بیرون از Production و برای حسابِ
     * آزمایشی (`AssistantContext::includesDemoData`).
     *
     * @return Collection<int, Complex>
     */
    public function forPlatform(AssistantContext $context, Question $question): Collection
    {
        $phrase = $this->phrase($question);
        if ($phrase === null) {
            return new Collection;
        }

        return Complex::query()
            ->when(! $context->includesDemoData(), fn ($q) => $q->operational())
            ->where('name', 'like', '%'.$this->distinctive($phrase).'%')
            ->orderBy('name')
            ->limit(6)
            ->get();
    }

    /** «مجتمع کیا هستن»، «مجتمع شماره تلفنش چنده»: واژه‌ی بعد از «مجتمع» نامِ یک بخش یا فعل است، نه نامِ مجتمع */
    private function ordinary(string $phrase): bool
    {
        /** @var array<string, true>|null $known */
        static $known = null;
        if ($known === null) {
            $lists = array_map(fn (array $section): string => $section['words'] ?? '', Catalog::sections());
            $known = array_fill_keys([...Words::of(str_replace('،', ' ', implode(' ', $lists))), ...self::VERBS], true);
        }
        if (Words::of($phrase) === []) {
            return array_intersect(explode(' ', $phrase), self::GENERIC) === [];
        }
        // همان واژه‌ی نوشته‌شده، نه ریشه‌اش: «نمایشی» نامِ یک مجتمع است، «نمایش» نه
        $words = array_values(array_filter(explode(' ', Words::letters($phrase)), fn (string $word): bool => ! in_array($word, self::GENERIC, true)));

        $first = $words[0] ?? '';

        return isset($known[$first]) || (str_ends_with($first, 'ه') && isset($known[mb_substr($first, 0, -1)]));
    }

    /** «آفتاب» با «مجتمع مسکونی آفتاب» یکی است */
    private function names(string $complexName, string $phrase): bool
    {
        $name = QuestionParser::compact($this->distinctive($complexName));
        $said = QuestionParser::compact($this->distinctive($phrase));

        return $said !== '' && $name !== '' && (str_contains($name, $said) || str_contains($said, $name));
    }

    private function distinctive(string $name): string
    {
        $words = array_filter(explode(' ', QuestionParser::normalize($name)), fn (string $w) => ! in_array($w, self::GENERIC, true));

        return trim(implode(' ', $words));
    }
}
