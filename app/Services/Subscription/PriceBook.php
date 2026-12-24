<?php

namespace App\Services\Subscription;

use App\Enums\ComplexType;
use App\Enums\PlanTier;
use App\Exceptions\DomainException;
use App\Models\Plan;
use App\Models\TermDiscount;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;

/**
 * «تنظیمات حساب» ِ سوپر ادمین (۱۶/۱۲؛ سندِ «ادمین»): قیمتِ هر واحد برای سه سطح در دو نوعِ مجتمع، و درصدِ تخفیفِ شش مدت.
 *
 * ─── اثرِ تغییر ─────────────────────────────────────────────────────────
 * فقط خریدِ تازه: `UnitPricing` همین دو جدول را هنگامِ ساختِ هر خرید، تمدید، تغییرِ پلن و افزایشِ واحد می‌خواند و حاصل روی
 * همان ردیف می‌ماند. هیچ ردیفِ پیشینی — حتی خریدی که همین حالا پشتِ درگاه است — بازنویسی نمی‌شود.
 *
 * ─── دو ادمینِ هم‌زمان ──────────────────────────────────────────────────
 * فرم نسخه‌ی چیزی را که دیده می‌فرستد؛ اگر در این فاصله کسی قیمت را عوض کرده باشد ۴۰۹ می‌گیرد، نه بازنویسیِ بی‌خبر.
 */
final class PriceBook
{
    /** تومان. کف همان کفِ تراکنشِ درگاه‌هاست؛ سقف فقط برای ردِ صفرِ اضافه */
    public const MIN_PRICE = 1_000;

    public const MAX_PRICE = 100_000_000;

    /** تخفیفِ ۱۰۰٪ یعنی خریدِ صفر تومانی، که درگاه ندارد؛ هدیه از «فعال‌سازیِ دستی» است */
    public const MAX_PERCENT = 95;

    /** @return array{prices: array<string, array<string, int>>, discounts: array<int, int>} */
    public function current(): array
    {
        $prices = [];
        foreach (ComplexType::cases() as $type) {
            foreach (PlanTier::cases() as $tier) {
                $prices[$type->value][$tier->value] = (int) $this->plan($type, $tier)->unit_price;
            }
        }

        return ['prices' => $prices, 'discounts' => app(UnitPricing::class)->discounts()];
    }

    /** @param  array{prices: array<string, array<string, int>>, discounts: array<int, int>}  $state */
    public static function version(array $state): string
    {
        return substr(hash('sha256', (string) json_encode($state)), 0, 16);
    }

    /**
     * همه یا هیچ، با قیمت‌ها و درصدهای پیش و پس در لاگِ فعالیت.
     *
     * @param  array<string, array<string, int>>  $prices
     * @param  array<int, int>  $discounts
     */
    public function update(array $prices, array $discounts, string $version): bool
    {
        return DB::transaction(function () use ($prices, $discounts, $version): bool {
            // قفلِ همه‌ی ردیف‌ها پیش از خواندنِ نسخه: دو ذخیره‌ی هم‌زمان پشتِ هم می‌آیند و دومی نسخه‌ی کهنه دارد
            Plan::query()->whereIn('id', Plan::query()->whereNotNull('tier')->pluck('id'))->orderBy('id')->lockForUpdate()->get();
            TermDiscount::query()->orderBy('id')->lockForUpdate()->get();

            $before = $this->current();
            if (! hash_equals(self::version($before), $version)) {
                throw DomainException::conflict('قیمت‌ها بعد از بازکردن این صفحه عوض شده‌اند. صفحه را دوباره بارگذاری کنید و دوباره ذخیره کنید.', 'pricing.stale');
            }

            foreach (ComplexType::cases() as $type) {
                foreach (PlanTier::cases() as $tier) {
                    $this->plan($type, $tier)->forceFill(['unit_price' => (int) $prices[$type->value][$tier->value]])->save();
                }
            }
            foreach (UnitPricing::durations() as $months) {
                TermDiscount::query()->updateOrCreate(['months' => $months], ['percent' => (int) $discounts[$months]]);
            }

            $after = $this->current();
            if ($after === $before) {
                return false;
            }

            Audit::log('pricing.updated', 'تغییر قیمت واحد یا تخفیف اشتراک', null, ['before' => $before, 'after' => $after]);

            return true;
        }, attempts: 3);
    }

    /** پلنِ این نوع و سطح — فعال مقدم؛ غیرفعال هم قیمت دارد تا پس از فعال‌شدن با قیمتِ درست فروخته شود */
    private function plan(ComplexType $type, PlanTier $tier): Plan
    {
        return Plan::query()->where('complex_type', $type)->where('tier', $tier)
            ->orderByDesc('is_active')->orderBy('sort_order')->orderBy('id')->first()
            ?? throw DomainException::invalid("پلن «{$tier->label()}» {$type->label()} تعریف نشده است.", 'pricing.plan_missing');
    }
}
