<?php

namespace App\Services\Assistant\Dashboard;

/** یک بخشِ داشبورد همان‌طور که همین حساب می‌بیندش: عنوانِ منو، وضعیت و صفحه‌هایی که برایش باز است. */
final class Section
{
    /** ریشه‌هایی که خودشان صفحه ندارند ← صفحه‌ای که ردیف‌هایشان را دارد */
    private const NO_PAGE = ['/pay' => '/my-bills', '/units' => '/residents'];

    /**
     * @param  array<string, array{0: string, 1: string}>  $pages  نشانی ← [نام، کارها]
     * @param  list<array<string, mixed>>  $reads
     * @param  list<array{0: string, 1: string, 2: string}>  $asks
     */
    public function __construct(
        public readonly string $key,
        public readonly string $title,
        /** `open`، `locked` (پلنِ بالاتر)، `soon`، `blocked`، `absent` (در داشبوردِ این حساب نیست) */
        public readonly string $state,
        public readonly ?string $tier,
        public readonly string $words,
        public readonly string $about,
        public readonly array $pages,
        public readonly array $reads,
        public readonly array $asks,
        public readonly ?string $home,
        public readonly bool $sensitive,
        /** @var array<string, string> گام‌های آماده‌ی صفحه‌هایی که فرم نیستند */
        public readonly array $how = [],
    ) {}

    public function open(): bool
    {
        return $this->state === 'open';
    }

    /** @param  list<string>  $question */
    public function score(array $question): int
    {
        return Catalog::score($this->words, $question);
    }

    /**
     * نشانیِ قابلِ بازکردن: صفحه‌ی یک ردیف (`:id`) از فهرستِ خودش باز می‌شود.
     */
    public static function reachable(string $path): string
    {
        $path = rtrim(str_replace('/*', '', $path), '/');
        // «/contracts/people» هم مثلِ «/contracts/people/:id» خودش صفحه نیست
        while (str_contains($path, ':') || ($path !== '' && ! isset(self::NO_PAGE[$path]) && Catalog::area($path) === null && Catalog::area($path.'/*') === null)) {
            $path = substr($path, 0, (int) strrpos($path, '/'));
        }

        return self::NO_PAGE[$path] ?? ($path === '' ? '/dashboard' : $path);
    }
}
