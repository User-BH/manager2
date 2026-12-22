<?php

namespace App\Support;

use App\Enums\ComplexType;
use App\Enums\Feature;
use App\Enums\PlanTier;
use App\Models\Plan;
use App\Models\PlanPrice;

/**
 * کارت‌های پلن برای «تنظیماتِ حساب» (مرحلهٔ ۱۳ · فاز ۶؛ ایرادات ۱۰، بندهای ۱۱ تا ۱۶) — از ۱۴/۱ از کاتالوگِ قابلیت.
 *
 * سه منبع، با مرزِ روشن:
 *
 *   ① **قابلیت‌های سطح** (`capabilities`) — از `App\Enums\Feature`، همان کلیدهایی که سرور با `Entitlements` اعمال
 *      می‌کند، به‌علاوه‌ی سقفِ واحدِ همین پلن و سهمیه‌ی پیامکِ سطح (د-۲). کارتِ بالاتر «همه‌ی امکاناتِ سطحِ قبل» را
 *      یک خط می‌گوید و فقط افزوده‌های خودش را می‌شمارد (سندِ اولیه ۷.۱–۷.۳). پلنِ پیشینه‌ی بی سطح همان ستون‌های قدیمش.
 *   ② **امکاناتِ مشترک** (`BASE`) — قابلیت‌های ساخته‌شده‌ی سطحِ پایه که هر پلن دارد؛ یک بار بالای کارت‌ها.
 *   ③ **متنِ کارت** (`features`، `description`) — نوشته‌ی سوپر ادمین (بندِ ۶).
 *
 * قابلیتِ ساخته‌نشده هرگز در ① نیست (۷.۱)؛ در `upcoming` با برچسبِ «به‌زودی» می‌آید تا کارت دروغ نگوید و پنهان هم نکند.
 */
final class PlanCatalog
{
    /** @return list<string> امکاناتِ ساخته‌شده‌ای که هیچ پلنی در هیچ نوعی محدودشان نمی‌کند (ماتریسِ ۱۶) */
    public static function base(): array
    {
        $common = array_values(array_filter(
            Feature::introducedIn(PlanTier::Basic, ComplexType::Residential),
            fn (Feature $f) => $f->tierFor(ComplexType::Commercial) === PlanTier::Basic,
        ));

        return self::labels($common, built: true);
    }

    /** @return list<array<string, mixed>> */
    public static function cards(ComplexType $type, ?int $currentPlanId = null): array
    {
        return Plan::catalogFor($type)->map(fn (Plan $p) => self::card($p, $currentPlanId))->values()->all();
    }

    /** @return array<string, mixed> */
    public static function card(Plan $plan, ?int $currentPlanId = null): array
    {
        $capabilities = self::capabilities($plan);

        return [
            'slug' => $plan->slug,
            // عنوان و توضیحِ منتشرشده (۱۴/۹)
            'name' => $plan->publishedCard->title ?? $plan->name,
            'description' => $plan->publishedCard ? $plan->publishedCard->description : ($plan->description ?: $plan->tier?->cardDescription()),
            'tagline' => $plan->tier?->tagline(),
            'badge' => $plan->publishedCard?->badge,
            'tier' => $plan->tier?->value,
            'tierLabel' => $plan->tier?->label(),
            'complexType' => $plan->complex_type?->value,
            'capabilities' => $capabilities,
            'upcoming' => self::upcoming($plan),
            // متنِ سوپر ادمین، بی تکرارِ آنچه ① گفته است
            'features' => $plan->publishedCard ? [] : array_values(array_diff($plan->features ?? [], $capabilities)),
            'includesEverything' => self::unlimited($plan),
            'prices' => $plan->prices
                ->filter(fn (PlanPrice $price) => $price->isPurchasable() && in_array($price->months, PlanTier::DURATIONS, true))
                ->map(fn (PlanPrice $price) => [
                    'months' => $price->months,
                    'price' => $price->price,
                    'priceLabel' => Jalali::money($price->price),
                ])->values()->all(),
            'isCurrent' => $currentPlanId !== null && $plan->id === $currentPlanId,
        ];
    }

    /** @return list<string> */
    public static function capabilities(Plan $plan): array
    {
        // ۱۴/۹: متنِ منتشرشده‌ی سوپر ادمین، فقط نمایش؛ Entitlement جدا و از `Entitlements` است
        $published = $plan->publishedCard;
        if ($published !== null && $plan->tier !== null) {
            $lines = array_column(self::cardOptions($plan), 'label', 'key');

            return array_values(array_filter(array_map(fn (string $key) => $lines[$key] ?? null, $published->items)));
        }

        $units = $plan->unit_limit === null ? 'واحدِ نامحدود' : 'تا '.Jalali::digits($plan->unit_limit).' واحد';

        // پلنِ پیشینه‌ی بی سطح: همان سه ستونی که پیش از ۱۴/۱ اعمال می‌شد
        if ($plan->tier === null) {
            return array_values(array_filter([
                $units,
                $plan->real_gateway ? 'درگاهِ پرداختِ بانکی برای ساکنین' : null,
                $plan->excel_export ? 'خروجیِ Excel ِ قبض‌ها' : null,
            ]));
        }

        $previous = match ($plan->tier) {
            PlanTier::Professional => 'همه‌ی امکاناتِ پلنِ پایه',
            PlanTier::Advanced => 'همه‌ی امکاناتِ پلنِ پایه و حرفه‌ای',
            default => null,
        };

        return array_values(array_filter([
            $units,
            $previous,
            ...self::labels(Feature::introducedIn($plan->tier, self::typeOf($plan)), built: true),
            self::smsLine($plan->tier),
        ]));
    }

    /**
     * قابلیت‌هایی که این پلن واقعاً دارد و می‌تواند روی کارت بیاید (سند ۹، ۱۱): کارت چیزی بیرون از سطحِ پلن وعده نمی‌دهد.
     *
     * @return list<array{key: string, label: string}>
     */
    public static function cardOptions(Plan $plan): array
    {
        if ($plan->tier === null) {
            return [];
        }

        $rows = [['key' => 'units', 'label' => $plan->unit_limit === null ? 'واحدِ نامحدود' : 'تا '.Jalali::digits($plan->unit_limit).' واحد']];
        foreach (Feature::includedIn($plan->tier, self::typeOf($plan)) as $feature) {
            if ($feature->built()) {
                $rows[] = ['key' => $feature->value, 'label' => $feature->label()];
            }
        }
        $rows[] = ['key' => 'sms', 'label' => self::smsLine($plan->tier)];

        return $rows;
    }

    /** @return list<string> قابلیت‌های سطح‌های همین پلن که هنوز ساخته نشده‌اند */
    public static function upcoming(Plan $plan): array
    {
        if ($plan->tier === null) {
            return [];
        }

        return self::labels(Feature::includedIn($plan->tier, self::typeOf($plan)), built: false);
    }

    public static function unlimited(Plan $plan): bool
    {
        return $plan->tier === null
            ? $plan->unit_limit === null && $plan->real_gateway && $plan->excel_export
            : $plan->tier === PlanTier::Advanced && $plan->unit_limit === null;
    }

    /** نوعِ مجتمعِ پلن؛ پکیجِ قدیمیِ بی نوع کاتالوگِ مسکونی را می‌گیرد (همان پیش‌فرضِ `ComplexType::default`) */
    private static function typeOf(Plan $plan): ComplexType
    {
        return $plan->complex_type ?? ComplexType::default();
    }

    /** سهمیه‌ی پیامکِ یادآوری (د-۲)، با معنای دقیقِ «بی‌محدودیت» روی خودِ کارت (سندِ اولیه ۷.۳) */
    private static function smsLine(PlanTier $tier): string
    {
        $quota = $tier->smsReminderQuota();

        return $quota === null
            ? 'پیامکِ یادآوریِ شارژ بی‌محدودیتِ ماهانه (حداکثر '.Jalali::digits(PlanTier::SMS_DAILY_CAP).' ارسال در روز، برای جلوگیری از مزاحمت)'
            : 'پیامکِ یادآوریِ شارژ: '.Jalali::digits($quota).' بار در ماه';
    }

    /**
     * @param  list<Feature>  $features
     * @return list<string>
     */
    private static function labels(array $features, bool $built): array
    {
        return array_values(array_map(
            fn (Feature $f) => $f->label(),
            array_filter($features, fn (Feature $f) => $f->built() === $built),
        ));
    }
}
