<?php

namespace App\Services\Subscription;

use App\Enums\ComplexType;
use App\Enums\Feature;
use App\Enums\PlanTier;
use App\Models\Complex;
use App\Models\Subscription;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * «این مجتمع این قابلیت را دارد؟» — تنها پاسخ، برای مسیر، کنترلر، Job، فایل و `/me` (مرحلهٔ ۱۴/۱؛ ماتریسِ مرحلهٔ ۱۶).
 *
 * قاعده‌ها:
 *   ① قابلیتی که به **نوعِ** این مجتمع عرضه نمی‌شود (`Feature::tierFor` = null — مثلاً اجاره‌بها برای مسکونی، یا کلیدِ
 *      بازنشسته) هرگز باز نیست، با هیچ پلنی. پاسخش ۴۰۳ است نه ۴۰۲: خریدِ پلنِ بالاتر بازش نمی‌کند.
 *   ② بقیه با سطحِ اشتراکِ **فعالِ همان مجتمع** (`plans.tier`)، سلسله‌مراتبی. پلنِ یک مجتمع با تعویضِ زمینه به مجتمعِ
 *      دیگر نمی‌رود: ورودی خودِ مجتمع است، نه حساب.
 *   ③ بی اشتراکِ فعال، و پلنِ بی سطح، «پایه» حساب می‌شود. قفلِ کاملِ اشتراکِ منقضی کارِ `DashboardLock` است (یک
 *      سرچشمه برای ترتیبِ قفل‌ها)، نه این کلاس — این‌جا فقط «کدام قابلیت در کدام سطح».
 *
 * دسترسیِ «پیشینه» ِ ۱۴/۱ (تصمیمِ د-۱) با تصمیمِ ت-۳ ِ مرحلهٔ ۱۶ برداشته شد: همه‌ی داشبوردها فوراً به ماتریسِ تازه
 * درمی‌آیند.
 *
 * بستنِ قابلیت هیچ داده‌ای را پاک نمی‌کند: فقط ساختن و تغییر از مسیرهای همان قابلیت رد می‌شود.
 */
final class Entitlements
{
    public function __construct(private readonly PlanGate $plans) {}

    public function allows(?Complex $complex, Feature $feature): bool
    {
        // بی مجتمع (نوعِ نامعلوم) فقط آنچه برای همه‌ی نوع‌ها پایه است
        if ($complex === null) {
            return self::basicEverywhere($feature);
        }

        return $this->decide($complex->type, $this->tierOf($this->plans->activeSubscription($complex)), $feature);
    }

    /** سطحِ مؤثر: بی اشتراکِ فعال یا پلنِ بی سطح «پایه» */
    public function tierFor(?Complex $complex): PlanTier
    {
        return $complex === null ? PlanTier::Basic : $this->tierOf($this->plans->activeSubscription($complex));
    }

    /** @return list<string> کلیدهای مجاز برای رابط (`/me`)؛ ساخته‌نشده‌ها هم هستند تا رابطِ فازِ بعد همین را بخواند */
    public function allowedKeys(?Complex $complex): array
    {
        if ($complex === null) {
            return array_values(array_map(fn (Feature $f) => $f->value, array_filter(Feature::cases(), self::basicEverywhere(...))));
        }

        // یک بار خواندنِ اشتراک برای همه‌ی کلیدها — `/me` بودجه‌ی کوئری دارد
        $tier = $this->tierOf($this->plans->activeSubscription($complex));

        return array_values(array_map(
            fn (Feature $f) => $f->value,
            array_filter(Feature::cases(), fn (Feature $f) => $this->decide($complex->type, $tier, $f)),
        ));
    }

    /** ردِ یکدست: ۴۰۲ با پیشنهادِ ارتقا اگر پلنِ بالاتر بازش می‌کند، وگرنه ۴۰۳ */
    public function assert(?Complex $complex, Feature $feature): void
    {
        if (! $this->allows($complex, $feature)) {
            $type = $complex->type ?? ComplexType::default();

            throw new HttpResponseException(response()->json(
                self::denial($feature, $type),
                $feature->availableFor($type) ? 402 : 403,
            ));
        }
    }

    /** @return array<string, mixed> */
    public static function denial(Feature $feature, ComplexType $type): array
    {
        $tier = $feature->tierFor($type);

        if ($tier === null) {
            return [
                'message' => "«{$feature->label()}» در داشبوردِ مجتمع‌های {$type->label()} وجود ندارد.",
                'code' => 'plan.feature_unavailable',
                'upgradeRequired' => false,
                'feature' => $feature->value,
            ];
        }

        return [
            'message' => "این آیتم برای مجتمعِ شما فعال نیست و برای استفاده نیاز به پلنِ {$tier->label()} دارد.",
            'code' => 'plan.feature_required',
            'upgradeRequired' => true,
            'feature' => $feature->value,
            'requiredTier' => $tier->value,
            'requiredTierLabel' => $tier->label(),
        ];
    }

    private function decide(ComplexType $type, PlanTier $tier, Feature $feature): bool
    {
        $required = $feature->tierFor($type);

        return $required !== null && $tier->rank() >= $required->rank();
    }

    private function tierOf(?Subscription $subscription): PlanTier
    {
        // `plans.tier` به enum cast می‌شود؛ پلنِ بی سطح (قدیمی) «پایه» است (ت-۳)
        return $subscription->planRef->tier ?? PlanTier::Basic;
    }

    private static function basicEverywhere(Feature $feature): bool
    {
        foreach (ComplexType::cases() as $type) {
            if ($feature->tierFor($type) !== PlanTier::Basic) {
                return false;
            }
        }

        return true;
    }
}
