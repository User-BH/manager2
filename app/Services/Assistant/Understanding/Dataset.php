<?php

namespace App\Services\Assistant\Understanding;

use App\Services\Assistant\Dashboard\Catalog;
use App\Services\Assistant\Dashboard\Section;
use App\Services\Assistant\Dashboard\Words;

/**
 * یک جدولِ داشبورد به زبانِ دستیار: ردیف‌ها از کدام صفحه می‌آید، هر ستون چیست و چه نقشی دارد (نام، شخص، تلفن، مبلغ، زمان…) و
 * کدام واژه‌ها حالتِ ردیف را می‌گویند («باز»، «خالی»، «پرداخت‌نکرده»). توصیفش در `resources/assistant/datasets.php` است؛ جدولی که
 * آن‌جا نیست از همان ستون‌های `catalog.php` ساخته می‌شود، پس صفحه‌ی تازه بی دستیار نمی‌ماند.
 *
 * @phpstan-type View array{0: string, 1: string, 2: string, 3: string, 4?: mixed}
 */
final class Dataset
{
    /** برچسبِ ستون ← نقشِ آن، برای جدول‌هایی که نقش‌هایشان نوشته نشده */
    private const ROLE_OF_LABEL = [
        'who' => '/^(?:نام|پرداخت.کننده|گیرنده|مستأجر|مالک|خریدار|فرستنده|مجری|رابط|از طرف|کاربر|ثبت.کننده|صاحب)/u', 'phone' => '/موبایل|تلفن/u', 'unit' => '/واحد|محل/u',
        'state' => '/وضعیت|فعال|معلق|نمایش/u', 'type' => '/دسته|نوع|موضوع|نقش|سمت/u', 'place' => '/محل|نشانی/u', 'text' => '/متن|توضیح|شرح/u',
    ];

    /**
     * @param  array<string, string>  $fields  «کلید|قالب» ← عنوان
     * @param  array<string, string>  $roles  نقش ← «کلید|قالب»
     * @param  list<View>  $views  [الگو، نام، کلید، شرط، مقدار]
     * @param  array<string, mixed>  $spec
     */
    private function __construct(
        public readonly string $key,
        public readonly Section $section,
        public readonly string $noun,
        public readonly string $many,
        public readonly array $fields,
        public readonly array $roles,
        public readonly array $views,
        private readonly array $spec,
        /** نوشته‌شده در `datasets.php`، نه ساخته از کاتالوگ */
        public readonly bool $described,
    ) {}

    /** @param  array<string, mixed>  $spec */
    public static function make(string $key, Section $section, array $spec, bool $described): self
    {
        $fields = $spec['fields'] ?? $spec['columns'];
        $noun = (string) $spec['noun'];

        return new self($key, $section, $noun, (string) ($spec['many'] ?? self::plural($noun)), $fields, [...self::infer($fields, $spec), ...($spec['roles'] ?? [])], $spec['views'] ?? [], $spec, $described);
    }

    public function get(string $option, mixed $default = null): mixed
    {
        return $this->spec[$option] ?? $default;
    }

    /** ستون‌های جدولِ پاسخ */
    public function columns(): array
    {
        $show = $this->spec['show'] ?? null;

        return $show === null ? $this->fields : array_filter($this->fields, fn (string $spec): bool => in_array(explode('|', $spec)[0], $show, true), ARRAY_FILTER_USE_KEY);
    }

    public function role(string $role): ?string
    {
        return $this->roles[$role] ?? null;
    }

    public function label(string $spec): string
    {
        return $this->fields[$spec] ?? '';
    }

    /** @param  list<string>  $words */
    public function score(array $words, string $letters): int
    {
        if (isset($this->spec['not']) && preg_match('/'.$this->spec['not'].'/u', $letters) === 1) {
            return 0;
        }
        $score = Catalog::score((string) ($this->spec['words'] ?? $this->section->words.'، '.($this->spec['on'] ?? '').'، '.$this->noun), $words);
        if (isset($this->spec['like']) && preg_match('/(?<!\pL)(?:'.$this->spec['like'].')/u', $letters) === 1) {
            $score += 8;
        }

        return $score;
    }

    /** واژه‌هایی از پرسش که خودِ این جدول را نام برده‌اند، نه چیزی درونش @param  list<string>  $words
     * @return list<string>
     */
    public function own(array $words): array
    {
        $own = [...Words::of($this->noun), ...Words::of($this->section->title), ...Words::of((string) ($this->spec['also'] ?? ''))];
        foreach (Catalog::phrases((string) ($this->spec['words'] ?? $this->section->words.'، '.($this->spec['on'] ?? ''))) as $phrase) {
            if (Words::allIn($phrase, $words)) {
                $own = [...$own, ...$phrase];
            }
        }

        return array_values(array_unique($own));
    }

    /**
     * نقش‌هایی که از قالب و عنوانِ ستون پیداست.
     *
     * @param  array<string, string>  $fields
     * @param  array<string, mixed>  $spec
     * @return array<string, string>
     */
    private static function infer(array $fields, array $spec): array
    {
        $roles = ['title' => (string) array_key_first($fields)];
        foreach ($fields as $key => $label) {
            foreach (self::ROLE_OF_LABEL as $role => $pattern) {
                if (! isset($roles[$role]) && preg_match($pattern, $label) === 1) {
                    $roles[$role] = $key;
                }
            }
            if (! isset($roles['money']) && str_ends_with($key, '|money')) {
                $roles['money'] = $key;
            }
            if (! isset($roles['time']) && preg_match('/زمان|تاریخ|انتشار|صدور|ثبت|ساخت|شروع/u', $label) === 1 && ! str_contains($key, '|bool')) {
                $roles['time'] = $key;
            }
        }
        if (isset($spec['amount'])) {
            foreach (array_keys($fields) as $key) {
                if (explode('|', $key)[0] === $spec['amount']) {
                    $roles['money'] = $key;
                }
            }
        }

        return $roles;
    }

    private static function plural(string $noun): string
    {
        [$first, $rest] = [...explode(' ', $noun, 2), ''];

        return $first.(preg_match('/[اودذرزژ]$/u', $first) === 1 ? '' : '‌').'ها'.($rest === '' ? '' : 'ی '.$rest);
    }
}
