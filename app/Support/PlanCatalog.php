<?php

namespace App\Support;

use App\Enums\ComplexType;
use App\Enums\Feature;
use App\Enums\PlanTier;
use App\Models\Plan;

/**
 * فهرستِ خواندنیِ قابلیت‌های یک پلن (۱۳/۶؛ از ۱۴/۱ از کاتالوگِ `Feature`، همان کلیدهایی که سرور با `Entitlements` اعمال
 * می‌کند). کارت‌های خرید متنِ سند را نشان می‌دهند (`planCopy.ts`)؛ این‌جا سنجه‌ی سرور است تا وعده و اعمال از هم دور نشوند
 * (`EntitlementTest`). سطحِ بالاتر «همه‌ی امکاناتِ سطحِ قبل» را یک خط می‌گوید و فقط افزوده‌های خودش را می‌شمارد.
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

    /** @return list<string> */
    public static function capabilities(Plan $plan): array
    {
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

    /** @return list<string> قابلیت‌های سطح‌های همین پلن که هنوز ساخته نشده‌اند */
    public static function upcoming(Plan $plan): array
    {
        if ($plan->tier === null) {
            return [];
        }

        return self::labels(Feature::includedIn($plan->tier, self::typeOf($plan)), built: false);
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
