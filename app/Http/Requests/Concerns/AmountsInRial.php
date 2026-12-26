<?php

namespace App\Http\Requests\Concerns;

/**
 * فرمِ مالی که مدیر در آن **ریال** می‌نویسد («جزئیات ۲»، بندهای ۱۳ و ۱۴)، در حالی که قبض به واحدِ پولِ مجتمع ثبت می‌شود.
 *
 * کلاینت با `amounts_in=rial` می‌گوید عددهایش ریال‌اند؛ `validated()` همان را به واحدِ مجتمع برمی‌گرداند. درخواستِ بی این کلید
 * (تبِ بازِ نسخه‌ی پیش) همچنان به واحدِ مجتمع خوانده می‌شود، پس هیچ عددی ده برابر یا یک‌دهم نمی‌شود.
 */
trait AmountsInRial
{
    private ?int $rialFactor = null;

    /** @return list<string> کلیدهای مبلغ؛ آرایه یعنی همه‌ی خانه‌هایش */
    abstract protected function moneyKeys(): array;

    /** چند ریال یک واحدِ پولِ مجتمع است: ۱۰ برای مجتمعِ تومانی، ۱ وقتی چیزی عوض نمی‌شود */
    protected function rialFactor(): int
    {
        return $this->rialFactor ??= $this->input('amounts_in') === 'rial' && $this->currentComplex()?->currency !== 'rial' ? 10 : 1;
    }

    /** @return list<string> کمینه و بیشینه به واحدِ پولِ مجتمع‌اند */
    protected function money(int $min, int $max): array
    {
        return ['integer', 'min:'.$min * $this->rialFactor(), 'max:'.$max * $this->rialFactor(), ...$this->wholeRial()];
    }

    /** @return list<string> مجتمعِ تومانی کسرِ تومان ندارد */
    protected function wholeRial(): array
    {
        return $this->rialFactor() > 1 ? ['multiple_of:'.$this->rialFactor()] : [];
    }

    /** @return array<string, string> */
    protected function rialMessages(): array
    {
        return array_fill_keys(
            [...array_map(fn (string $key): string => $key.'.multiple_of', $this->moneyKeys()), 'shares.*.multiple_of', 'amounts.*.multiple_of'],
            'مبلغ به ریال باید مضرب ۱۰ باشد.',
        );
    }

    public function validated($key = null, $default = null): mixed
    {
        $data = parent::validated();
        unset($data['amounts_in']);

        if ($this->rialFactor() > 1) {
            foreach ($this->moneyKeys() as $name) {
                if (isset($data[$name])) {
                    $data[$name] = is_array($data[$name]) ? array_map($this->fromRial(...), $data[$name]) : $this->fromRial($data[$name]);
                }
            }
        }

        return $key === null ? $data : data_get($data, $key, $default);
    }

    private function fromRial(mixed $value): mixed
    {
        return is_numeric($value) ? intdiv((int) $value, $this->rialFactor()) : $value;
    }
}
