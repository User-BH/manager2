<?php

namespace App\Services\Subscription;

use App\Contracts\PlanCapabilities;
use App\Enums\PlanTier;
use App\Enums\SubscriptionPlan;
use App\Models\Complex;
use App\Models\Subscription;
use App\Models\Unit;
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

    /** تعداد واحدهای فعلی مجتمع. */
    public function unitCount(Complex $complex): int
    {
        return Unit::withoutGlobalScopes()->where('complex_id', $complex->id)->count();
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
     * پرداختِ اینترنتیِ قبض (تسهیم) فقط با پلنِ **حرفه‌ای** یا **پیشرفته** (تصمیمِ ۲۰۲۶-۱۰-۳۱).
     *
     * اشتراکِ قدیمیِ بی سطح (enum یا پکیجِ بی `tier`) تا پایانِ دوره‌اش همان دسترسیِ امروز را دارد (د-۱): درگاهِ واقعیِ
     * پلنش. پلنِ «پایه» هرگز.
     */
    public function allowsOnlineBills(Complex $complex): bool
    {
        $subscription = $this->activeSubscription($complex);

        if ($subscription === null) {
            return false;
        }

        $tier = $subscription->planRef?->tier;
        $tier = $tier instanceof PlanTier ? $tier : PlanTier::tryFrom((string) $tier);

        return $tier === null
            ? $this->planFor($complex)->allowsRealGateway()
            : in_array($tier, [PlanTier::Professional, PlanTier::Advanced], true);
    }

    public function assertCanUseRealGateway(Complex $complex): void
    {
        if (! $this->planFor($complex)->allowsRealGateway()) {
            $this->deny('اتصال درگاه بانکی نیازمند اشتراک پرو است.');
        }
    }

    public function assertCanExportExcel(Complex $complex): void
    {
        if (! $this->planFor($complex)->allowsExcelExport()) {
            $this->deny('خروجی Excel نیازمند اشتراک پرو است. خروجی PDF در پلن رایگان در دسترس است.');
        }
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
