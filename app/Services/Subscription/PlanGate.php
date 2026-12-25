<?php

namespace App\Services\Subscription;

use App\Contracts\PlanCapabilities;
use App\Enums\Feature;
use App\Enums\SubscriptionPlan;
use App\Models\Complex;
use App\Models\Subscription;
use App\Models\Unit;
use App\Models\UnitTenure;
use App\Support\Jalali;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * تنها مرجعِ «این مجتمع روی کدام پلن است و چه اجازه‌ای دارد».
 *
 * پیش از این، پلن‌ها فقط روی صفحه‌ی قیمت‌ها نوشته می‌شدند و هیچ‌جای کد
 * خوانده نمی‌شدند؛ یعنی کاربر رایگان دقیقاً همان امکانات کاربر پرو را
 * داشت. حالا نقاط اعمال محدودیت همگی از همین‌جا می‌پرسند.
 *
 * اشتراک به «مجتمع» تعلق دارد نه به کاربر: اگر مدیر الف بخرد، مدیر ب هم
 * باید همان امکانات را ببیند، چون هر دو یک مجتمع را می‌گردانند.
 */
class PlanGate
{
    /** اشتراک فعالِ مجتمع (پرداخت‌شده و منقضی‌نشده)، یا null. */
    public function activeSubscription(?Complex $complex): ?Subscription
    {
        if (! $complex) {
            return null;
        }

        return Subscription::where('complex_id', $complex->id)
            ->where('status', 'active')
            // تمدیدِ پیش از پایانِ دوره از پایانِ دوره‌ی قبلی شروع می‌شود (۱۲/۲)؛ تا آن روز دوره‌ی جاری است که می‌شمارد
            ->where('starts_at', '<=', now())
            ->where('ends_at', '>', now())
            ->orderByDesc('ends_at')
            ->first();
    }

    /**
     * قابلیت‌های مؤثرِ مجتمع؛ پکیجِ دیتابیسی مقدم است، نبودِ اشتراکِ فعال یعنی
     * پلنِ پایه‌ی رایگان (fallback).
     */
    public function planFor(?Complex $complex): PlanCapabilities
    {
        return $this->activeSubscription($complex)?->resolvedPlan() ?? SubscriptionPlan::Free;
    }

    public function isPro(?Complex $complex): bool
    {
        // هر اشتراکِ فعالی (هر پکیجی) یعنی فراتر از پلنِ رایگان.
        return $this->activeSubscription($complex) !== null;
    }

    /**
     * ظرفیتِ مؤثرِ امروز (۱۶/۳؛ ت-۲): تعدادِ ویرایش‌شده‌ی مدیر (`units_purchased`) — ولی نه بیش از آنچه دوره‌ی جاری
     * واقعاً برایش پرداخت شده. کاهش فوراً اثر دارد؛ افزایش فقط پس از پرداختِ همان دوره. پس تمدیدی که پیش از افزایش با
     * تعدادِ کمتر خریده شده، وقتی نوبتش برسد ظرفیتِ بیشتری نمی‌دهد. `null` یعنی مجتمعِ پیش از ۱۶/۱ — سنجیده نمی‌شود.
     */
    public function purchasedUnits(Complex $complex): ?int
    {
        return self::effectiveUnits($complex->units_purchased, $this->activeSubscription($complex)?->units);
    }

    /** همان قاعده برای صدازننده‌ای که دوره را خودش خوانده (`DashboardLock`) */
    public static function effectiveUnits(?int $target, ?int $paid): ?int
    {
        if ($target === null || $paid === null) {
            return $target;
        }

        return min($target, $paid);
    }

    /** تعداد واحدهای فعلی مجتمع. */
    public function unitCount(Complex $complex): int
    {
        return Unit::withoutGlobalScopes()->where('complex_id', $complex->id)->count();
    }

    /**
     * واحدهایی که کسی در آن‌هاست. ظرفیتِ خریداری‌شده با همین سنجیده می‌شود، نه با هر ردیفِ واحد: ردیفِ واحدی که ساکنش رفته
     * برای سابقه می‌ماند و نباید جای کسی را بگیرد یا داشبوردِ مدیر را قفل نگه دارد («جزئیات ۱»، بندِ ۱۲).
     */
    public function occupiedUnits(Complex $complex): int
    {
        return Unit::withoutGlobalScopes()->where('complex_id', $complex->id)
            ->whereIn('id', UnitTenure::withoutGlobalScopes()->current()->where('complex_id', $complex->id)->select('unit_id'))->count();
    }

    /**
     * پیش از ساخت واحد تازه صدا زده می‌شود.
     *
     * کد وضعیت ۴۰۲ (Payment Required) عمداً انتخاب شده تا کلاینت بتواند این
     * حالت را از خطای اعتبارسنجی معمولی تشخیص بدهد و به‌جای پیام خطا،
     * پیشنهاد ارتقا نشان دهد.
     */
    public function assertCanAddUnit(Complex $complex): void
    {
        $limit = $this->planFor($complex)->unitLimit();
        if ($limit === null) {
            return;
        }

        if ($this->unitCount($complex) >= $limit) {
            $this->deny(
                'در پلن رایگان تا '.Jalali::digits($limit).' واحد می‌توانید ثبت کنید. '
                .'برای افزودن واحد بیشتر، اشتراک پرو را فعال کنید.'
            );
        }
    }

    /**
     * پرداختِ اینترنتیِ قبض (تسهیم) فقط با پلنِ **حرفه‌ای** یا **پیشرفته** (تصمیمِ ۲۰۲۶-۱۰-۳۱) — از کاتالوگِ قابلیت
     * (`Feature::OnlineBillPayment`، ۱۴/۱). اشتراکِ قدیمیِ بی سطح تا پایانِ دوره‌اش درگاهِ واقعیِ پلنش را دارد (د-۱).
     */
    public function allowsOnlineBills(Complex $complex): bool
    {
        // تنبل: Entitlements خودش به PlanGate تکیه دارد
        return app(Entitlements::class)->allows($complex, Feature::OnlineBillPayment);
    }

    public function assertCanUseRealGateway(Complex $complex): void
    {
        if (! $this->planFor($complex)->allowsRealGateway()) {
            $this->deny('اتصال درگاه بانکی نیازمند اشتراک پرو است.');
        }
    }

    /** خروجیِ فایلِ گزارش (Excel و PDF) بخشی از «گزارش‌گیریِ کاملِ مالی» ِ پلنِ حرفه‌ای است (ماتریسِ ۱۶)؛ فاکتور آزاد */
    public function assertCanExportExcel(Complex $complex): void
    {
        app(Entitlements::class)->assert($complex, Feature::Reports);
    }

    /** پاسخ یکدست برای همه‌ی محدودیت‌های پلن. */
    private function deny(string $message): never
    {
        throw new HttpResponseException(response()->json([
            'message' => $message,
            'upgradeRequired' => true,
        ], 402));
    }
}
