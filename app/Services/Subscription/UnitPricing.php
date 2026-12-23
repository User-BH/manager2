<?php

namespace App\Services\Subscription;

use App\Enums\ComplexType;
use App\Enums\PlanTier;
use App\Exceptions\DomainException;
use App\Models\Complex;
use App\Models\Plan;
use App\Models\TermDiscount;
use Illuminate\Support\Collection;

/**
 * تعرفه‌ی واحدمحور (مرحلهٔ ۱۶ · فاز ۲؛ سندِ «اولیه») — تنها جایی که مبلغِ خریدِ اشتراک حساب می‌شود.
 *
 *   مبلغِ اصلی = قیمتِ هر واحد در ماه × تعدادِ واحد × ماه
 *   مبلغِ پرداختی = مبلغِ اصلی × (۱۰۰ − درصدِ تخفیفِ مدت) ÷ ۱۰۰
 *
 * شش مدت ثابت‌اند و درصدشان را سوپر ادمین در «تنظیمات حساب» می‌گذارد (۱۶/۱۲، `PriceBook`)؛ مقدارِ سند: ۱ ماه ۰٪، ۲ ماه ۱۰٪، ۳ ماه ۲۰٪، ۶ ماه ۳۰٪، ۹ ماه ۴۰٪، ۱۲ ماه ۵۰٪. مثالِ سند: ۱۰۰ واحدِ مسکونیِ
 * پایه، ۱۲ ماه = ۶۰٬۰۰۰٬۰۰۰ ← ۳۰٬۰۰۰٬۰۰۰؛ ۹ ماه = ۴۵٬۰۰۰٬۰۰۰ ← ۲۷٬۰۰۰٬۰۰۰.
 *
 * ⚠️ فقط عددِ صحیح (تومان، بی float) و فقط در سرور: رابط همین را از `/subscription/quotes` می‌گیرد و نشان می‌دهد؛
 * مبلغی که به درگاه می‌رود هنگامِ ساختِ قصد از نو از همین‌جا حساب می‌شود، نه از درخواست.
 */
final class UnitPricing
{
    /** @var array<int, int> ماه ← درصدِ سند: مقدارِ آغازین، و تخفیفِ خریدهای پیش از ثبتِ درصد روی ردیف */
    public const DISCOUNTS = [1 => 0, 2 => 10, 3 => 20, 6 => 30, 9 => 40, 12 => 50];

    /** سقفِ واحد در یک خرید: بزرگ‌ترین مجتمعِ واقعی کمتر است و مبلغ از سقفِ درگاه نمی‌گذرد */
    public const MAX_UNITS = 2000;

    /** @return list<int> */
    public static function durations(): array
    {
        return array_keys(self::DISCOUNTS);
    }

    /** @return array<int, int> ماه ← درصدِ تخفیفِ امروز */
    public function discounts(): array
    {
        $stored = TermDiscount::query()->pluck('percent', 'months');
        $discounts = [];
        foreach (self::DISCOUNTS as $months => $percent) {
            $discounts[$months] = (int) ($stored[$months] ?? $percent);
        }

        return $discounts;
    }

    /**
     * سه پلنِ خریدنیِ این نوع، به ترتیبِ سطح — پلنِ مخصوصِ نوع بر پلنِ مشترک مقدم.
     *
     * @return Collection<int, Plan>
     */
    public function plans(ComplexType $type): Collection
    {
        return Plan::query()->where('is_active', true)->whereNotNull('tier')->whereNotNull('unit_price')
            ->where('unit_price', '>', 0)->forComplexType($type)->orderBy('sort_order')->orderBy('id')->get()
            ->sortBy(fn (Plan $p) => [$p->tier?->rank(), $p->complex_type === null ? 1 : 0, $p->sort_order, $p->id])
            ->unique(fn (Plan $p) => $p->tier?->value)
            ->values();
    }

    /** پلنِ خریدنیِ این نوع با این slug، یا خطای روشن (پلنِ سایه‌خورده‌ی نوعِ دیگر هم نه) */
    public function plan(string $slug, ComplexType $type): Plan
    {
        return $this->plans($type)->firstWhere('slug', $slug)
            ?? throw DomainException::invalid('این پلن برای این نوع مجتمع خریدنی نیست.', 'subscription.invalid_plan');
    }

    /** @param  array<int, int>|null  $discounts  درصدهای خوانده‌شده، وقتی چند مبلغ با هم حساب می‌شود (`quotes`) */
    public function quote(Plan $plan, int $units, int $months, ?array $discounts = null): PriceQuote
    {
        if (! array_key_exists($months, self::DISCOUNTS)) {
            throw DomainException::invalid('مدتِ اشتراک باید یکی از ۱، ۲، ۳، ۶، ۹ یا ۱۲ ماه باشد.', 'subscription.invalid_duration');
        }
        if ($units < 1 || $units > self::MAX_UNITS) {
            throw DomainException::invalid('تعدادِ واحد باید بینِ ۱ و '.self::MAX_UNITS.' باشد.', 'subscription.invalid_units');
        }
        $unitPrice = (int) $plan->unit_price;
        if ($unitPrice <= 0 || $plan->tier === null) {
            throw DomainException::invalid('این پلن با تعرفه‌ی واحدمحور خریدنی نیست.', 'subscription.invalid_plan');
        }

        $list = $unitPrice * $units * $months;
        $discount = ($discounts ?? $this->discounts())[$months];

        return new PriceQuote(
            tier: $plan->tier,
            units: $units,
            months: $months,
            unitPrice: $unitPrice,
            listAmount: $list,
            discountPercent: $discount,
            amount: intdiv($list * (100 - $discount), 100),
        );
    }

    /**
     * مبلغِ هر شش مدت برای یک پلن.
     *
     * @param  array<int, int>|null  $discounts
     * @return list<array<string, int>>
     */
    public function quotes(Plan $plan, int $units, ?array $discounts = null): array
    {
        $discounts ??= $this->discounts();

        return array_map(fn (int $months) => $this->quote($plan, $units, $months, $discounts)->toArray(), self::durations());
    }

    /**
     * تعدادِ واحدی که تمدید و تغییرِ پلن با آن حساب می‌شود (۱۶/۳؛ ت-۲): همان تعدادِ ویرایش‌شده‌ی مدیر — چه افزایش، چه
     * کاهش. مجتمعِ پیش از ۱۶/۱ (بی `units_purchased`) با واحدهای ثبت‌شده‌اش، و دست‌کم یک واحد.
     */
    public function renewalUnits(Complex $complex): int
    {
        if ($complex->units_purchased !== null) {
            return max(1, (int) $complex->units_purchased);
        }

        return max(1, min(self::MAX_UNITS, app(PlanGate::class)->unitCount($complex)));
    }

    /**
     * همه‌ی کارت‌های مرحله‌ی پلن و مدت برای یک نوع و تعدادِ واحد — همان که رابط نشان می‌دهد.
     *
     * `$except`: «خریدِ پلنِ جدید» (۱۶/۳) پلنِ فعلی را نشان نمی‌دهد — دو کارتِ دیگر از سه سطح.
     *
     * @return list<array{slug: string, tier: string, name: string, unitPrice: int, quotes: list<array<string, int>>}>
     */
    public function catalog(ComplexType $type, int $units, ?PlanTier $except = null): array
    {
        $discounts = $this->discounts();

        return $this->plans($type)->reject(fn (Plan $plan) => $except !== null && $plan->tier === $except)->map(fn (Plan $plan) => [
            'slug' => $plan->slug,
            'tier' => (string) $plan->tier?->value,
            'name' => (string) $plan->tier?->label(),
            'unitPrice' => (int) $plan->unit_price,
            'quotes' => $this->quotes($plan, $units, $discounts),
        ])->values()->all();
    }
}
