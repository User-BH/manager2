<?php

namespace App\Services\Subscription;

use App\Enums\Feature;
use App\Enums\PlanTier;
use App\Models\Complex;
use App\Models\Subscription;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * «این مجتمع این قابلیت را دارد؟» — تنها پاسخ، برای مسیر، کنترلر، Job، فایل و `/me` (مرحلهٔ ۱۴/۱؛ سندِ اولیه ۷.۴–۷.۶).
 *
 * قاعده‌ها:
 *   ① قابلیتِ پایه برای هر مجتمع باز است — بی اشتراک هم (همان رفتارِ «بی اشتراکِ فعال = پایه» ِ `PlanGate`).
 *   ② بقیه با سطحِ اشتراکِ **فعالِ همان مجتمع** (`plans.tier`)، سلسله‌مراتبی: حرفه‌ای همه‌ی پایه را دارد و پیشرفته همه را.
 *      پلنِ یک مجتمع با تعویضِ زمینه به مجتمعِ دیگر نمی‌رود: ورودی خودِ مجتمع است، نه حساب.
 *   ③ اشتراکِ «پیشینه» (فعال در لحظه‌ی مهاجرتِ ۱۴/۱، یا پلنِ بی سطح) تا پایانِ دوره‌اش دسترسیِ امروزش را نگه می‌دارد
 *      (تصمیمِ د-۱): قابلیت‌هایی که تا دیروز برای همه باز بودند باز می‌مانند، و دروازه‌های قدیم (Excel و درگاه) همان
 *      ستون‌های پلنِ خودشان را می‌خوانند. تمدید اشتراکِ تازه می‌سازد و این پرچم را ندارد.
 *
 * بستنِ قابلیت هیچ داده‌ای را پاک نمی‌کند (۷.۹): فقط ساختن و تغییر از مسیرهای همان قابلیت رد می‌شود.
 */
final class Entitlements
{
    public function __construct(private readonly PlanGate $plans) {}

    public function allows(?Complex $complex, Feature $feature): bool
    {
        if ($feature->tier() === PlanTier::Basic) {
            return true;
        }

        return $complex !== null && $this->decide($this->plans->activeSubscription($complex), $feature);
    }

    /**
     * سطحِ مؤثر: بی اشتراکِ فعال «پایه»؛ اشتراکِ پلنِ بی سطح (enum ِ قدیمی یا پکیجِ بی `tier`) null — یعنی فقط قاعده‌ی
     * پیشینه.
     */
    public function tierFor(?Complex $complex): ?PlanTier
    {
        return $complex === null ? PlanTier::Basic : $this->tierOf($this->plans->activeSubscription($complex));
    }

    /** @return list<string> کلیدهای مجاز برای رابط (`/me`)؛ ساخته‌نشده‌ها هم هستند تا رابطِ فازِ بعد همین را بخواند */
    public function allowedKeys(?Complex $complex): array
    {
        // یک بار خواندنِ اشتراک برای همه‌ی کلیدها — `/me` بودجه‌ی کوئری دارد
        $subscription = $complex === null ? null : $this->plans->activeSubscription($complex);

        return array_values(array_map(
            fn (Feature $f) => $f->value,
            array_filter(Feature::cases(), fn (Feature $f) => $f->tier() === PlanTier::Basic
                || ($complex !== null && $this->decide($subscription, $f))),
        ));
    }

    /** ردِ یکدست با ۴۰۲، همان شکلِ `PlanGate` تا رابط پیشنهادِ ارتقا نشان دهد */
    public function assert(?Complex $complex, Feature $feature): void
    {
        if (! $this->allows($complex, $feature)) {
            throw new HttpResponseException(response()->json(self::denial($feature), 402));
        }
    }

    /** @return array<string, mixed> */
    public static function denial(Feature $feature): array
    {
        return [
            'message' => "«{$feature->label()}» از امکاناتِ پلنِ {$feature->tier()->label()} است و پلنِ فعلیِ این مجتمع آن را ندارد.",
            'code' => 'plan.feature_required',
            'upgradeRequired' => true,
            'feature' => $feature->value,
            'requiredTier' => $feature->tier()->value,
            'requiredTierLabel' => $feature->tier()->label(),
        ];
    }

    private function decide(?Subscription $subscription, Feature $feature): bool
    {
        $tier = $this->tierOf($subscription);

        if ($tier !== null && $tier->rank() >= $feature->tier()->rank()) {
            return true;
        }

        return $subscription !== null && ($tier === null || $subscription->legacy_entitlements)
            && $this->legacyAllows($subscription, $tier, $feature);
    }

    private function tierOf(?Subscription $subscription): ?PlanTier
    {
        if ($subscription === null) {
            return PlanTier::Basic;
        }

        $tier = $subscription->planRef?->tier;

        return $tier instanceof PlanTier ? $tier : PlanTier::tryFrom((string) $tier);
    }

    private function legacyAllows(Subscription $subscription, ?PlanTier $tier, Feature $feature): bool
    {
        return match (true) {
            $feature->wasOpenToAll() => true,
            $feature === Feature::ExcelReports => $subscription->resolvedPlan()->allowsExcelExport(),
            // پیش از ۱۴/۱ هم فقط پلنِ بی سطح با ستونِ درگاه؛ پلنِ «پایه» هرگز
            $feature === Feature::OnlineBillPayment => $tier === null && $subscription->resolvedPlan()->allowsRealGateway(),
            default => false,
        };
    }
}
