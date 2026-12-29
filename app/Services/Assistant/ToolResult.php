<?php

namespace App\Services\Assistant;

/**
 * نتیجه‌ی یک ابزار — لایه‌های بازیابی و محاسبه (بندِ ۴.۶، لایه‌های ۵ و ۶) و سه حالتِ پاسخ (بندِ ۴.۱۵).
 *
 * `headline` و `facts` فقط از داده‌ی همان بازیابی ساخته می‌شوند؛ هیچ ابزاری متنِ کلی و حدسی («احتمالاً…») نمی‌سازد.
 * حالتِ `forbidden` و `not_found` هرگز داده‌ای همراه ندارد.
 */
final class ToolResult
{
    public const FOUND = 'found';

    public const NOT_FOUND = 'not_found';

    public const FORBIDDEN = 'forbidden';

    /** پرسش مبهم است (چند شخصِ هم‌نام، واحدِ ناگفته) — سؤالِ تکمیلی */
    public const CLARIFY = 'clarify';

    /**
     * @param  list<array{label: string, value: string}>  $facts
     * @param  list<list<string>>  $rows
     * @param  list<string>  $columns
     * @param  list<string>  $options  گزینه‌های سؤالِ تکمیلی
     * @param  list<string>  $details  جمله‌ها یا گام‌های راهنما
     * @param  list<array{label: string, path: string, mark: string|null}>  $links  دکمه‌هایی که همان محتوا را در داشبورد باز می‌کنند
     */
    private function __construct(
        public readonly string $status,
        public readonly string $headline,
        public readonly array $facts = [],
        public readonly array $columns = [],
        public readonly array $rows = [],
        public readonly ?string $basis = null,
        public readonly ?Period $period = null,
        public readonly array $options = [],
        public readonly bool $more = false,
        public readonly array $details = [],
        public readonly array $links = [],
    ) {}

    /**
     * @param  list<array{label: string, value: string}>  $facts
     * @param  list<string>  $columns
     * @param  list<list<string>>  $rows
     */
    public static function found(string $headline, array $facts = [], ?string $basis = null, ?Period $period = null, array $columns = [], array $rows = [], bool $more = false): self
    {
        return new self(self::FOUND, $headline, $facts, $columns, $rows, $basis, $period, more: $more);
    }

    public static function notFound(string $headline, ?Period $period = null): self
    {
        return new self(self::NOT_FOUND, $headline, period: $period);
    }

    public static function forbidden(string $headline = 'اجازه‌ی دیدن این اطلاعات را در این داشبورد ندارید.'): self
    {
        return new self(self::FORBIDDEN, $headline);
    }

    /** @param  list<string>  $options */
    public static function clarify(string $headline, array $options = []): self
    {
        return new self(self::CLARIFY, $headline, options: $options);
    }

    /**
     * راهنما: «چطور…»، «این دکمه چیست؟» («جزئیات ۵»، بندِ ۱۵) — متنِ خودِ رابط، نه داده.
     *
     * @param  list<string>  $details
     */
    public static function guide(string $headline, array $details = []): self
    {
        return new self(self::FOUND, $headline, details: $details);
    }

    /** دکمه‌ی «باز کردن» زیرِ پاسخ؛ `mark` نوشته‌ای است که در آن صفحه پیدا و روشن می‌شود */
    public function linked(string $label, string $path, ?string $mark = null): self
    {
        foreach ($this->links as $link) {
            if ($link['path'] === $path) {
                return $this;
            }
        }

        return new self($this->status, $this->headline, $this->facts, $this->columns, $this->rows, $this->basis, $this->period, $this->options, $this->more, $this->details,
            [...$this->links, ['label' => $label, 'path' => $path, 'mark' => $mark]]);
    }

    /** @return array{label: string, value: string} */
    public static function fact(string $label, string $value): array
    {
        return ['label' => $label, 'value' => $value];
    }
}
