<?php

namespace App\Http\Controllers\Api\System;

use App\Enums\SubscriptionPlan;
use App\Http\Controllers\Controller;
use App\Http\Requests\GrantPlanRequest;
use App\Http\Requests\RevokePlanRequest;
use App\Http\Resources\PlanResource;
use App\Models\Complex;
use App\Models\Plan;
use App\Models\Subscription;
use App\Services\Subscription\PlanGate;
use App\Support\Audit;
use App\Support\Jalali;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;

/**
 * پلن‌های اشتراک برای ادمینِ کل: دیدن، روشن و خاموش‌کردن، و فعال‌سازیِ دستیِ یک پلن برای یک مجتمع (بدونِ پرداخت).
 *
 * شش پلنِ سند (سه سطح × دو نوع) ثابت‌اند. ساخت، حذف، قیمتِ «هر مدت» و متنِ کارت (۱۳/۶ و ۱۴/۹) در ۱۶/۱۲ برداشته شد: از ۱۶/۲
 * خرید از قیمتِ هر واحد حساب می‌شود (`PricingController`) و متنِ کارت‌ها متنِ سند است؛ آن فرم‌ها چیزی را عوض نمی‌کردند.
 */
class PlanController extends Controller
{
    public function __construct(protected PlanGate $plans) {}

    public function index(): JsonResponse
    {
        $plans = Plan::query()->orderBy('sort_order')->orderBy('id')->get();

        $complexes = Complex::orderBy('name')->get()->map(function (Complex $c) {
            $active = $this->plans->activeSubscription($c);

            return [
                'id' => $c->id,
                'name' => $c->name,
                'activePlan' => $active ? $active->planLabel() : null,
                'activeUntil' => $active?->ends_at ? Jalali::date($active->ends_at) : null,
            ];
        });

        return response()->json([
            'plans' => $plans->map(fn (Plan $p) => $this->present($p))->values(),
            'complexes' => $complexes->values(),
        ]);
    }

    /** فعال/غیرفعال کردنِ خودِ پکیج (نه اشتراکِ مجتمع). */
    public function toggle(Plan $plan): JsonResponse
    {
        $plan->update(['is_active' => ! $plan->is_active]);

        Audit::log('plan.toggled', $plan->is_active ? 'فعال‌کردنِ پکیجِ اشتراک' : 'غیرفعال‌کردنِ پکیجِ اشتراک', $plan, [
            'is_active' => $plan->is_active,
        ]);

        return response()->json(['message' => 'وضعیت پکیج تغییر کرد.', 'plan' => $this->present($plan->fresh())]);
    }

    /** فعال‌سازیِ دستیِ یک پلن برای یک مجتمع (آفر/هدیه، بدونِ پرداخت). */
    public function grant(GrantPlanRequest $request): JsonResponse
    {
        $data = $request->validated();

        $complex = Complex::findOrFail($data['complex_id']);
        $plan = Plan::findOrFail($data['plan_id']);
        $months = $data['months'] ?? max(1, $plan->months);

        // اشتراکِ فعالِ قبلی لغو می‌شود تا هم‌پوشانی نداشته باشیم.
        Subscription::where('complex_id', $complex->id)
            ->where('status', 'active')
            ->update(['status' => 'canceled']);

        $subscription = Subscription::create([
            'complex_id' => $complex->id,
            'user_id' => Auth::id(),
            // ستونِ enum سایه می‌گیرد؛ منبعِ واقعی plan_id است.
            'plan' => SubscriptionPlan::Pro->value,
            'plan_id' => $plan->id,
            'status' => 'active',
            'method' => 'manual',
            'amount' => 0,
            'months' => $months,
            'starts_at' => now(),
            'ends_at' => now()->addMonths($months),
            'paid_at' => now(),
            'reviewed_by' => Auth::id(),
            'reviewed_at' => now(),
            'review_note' => 'فعال‌سازی دستی توسط ادمین کل',
        ]);

        /*
         * «اهدای پلن» ابزارِ جدای سکوست، نه خرید یا تمدید (۱۲/۲): مبلغِ صفر و روشِ `manual`، با نامِ ادمین در ممیزی.
         * هیچ اشتراکِ آنلاینِ `pending` را فعال نمی‌کند — نگهبانِ `Subscription` فقط ساختِ ردیفِ تازه‌ی `manual` را
         * بی پرداخت می‌پذیرد.
         */
        Audit::log('subscription.granted', 'اهدای پلن توسطِ ادمینِ کل', $subscription, [
            'plan_id' => $plan->id,
            'months' => $months,
        ], $complex->id);

        return response()->json([
            'message' => 'پلن «'.$plan->name.'» برای مجتمع «'.$complex->name.'» تا '
                .Jalali::date($subscription->ends_at).' فعال شد.',
        ], 201);
    }

    /** غیرفعال‌سازیِ دستیِ اشتراکِ فعالِ یک مجتمع. */
    public function revoke(RevokePlanRequest $request): JsonResponse
    {
        $data = $request->validated();

        $count = Subscription::where('complex_id', $data['complex_id'])
            ->where('status', 'active')
            ->update(['status' => 'canceled']);

        if ($count > 0) {
            Audit::log('subscription.revoked', 'غیرفعال‌سازیِ دستیِ اشتراک توسطِ ادمینِ کل', null, ['count' => $count], (int) $data['complex_id']);
        }

        return response()->json([
            'message' => $count > 0 ? 'اشتراکِ مجتمع غیرفعال شد.' : 'این مجتمع اشتراکِ فعالی نداشت.',
        ]);
    }

    /**
     * شکلِ خروجی حالا در `PlanResource` است.
     *
     * این متد یک پلِ کوتاه است تا فراخوانی‌های موجود دست‌نخورده بمانند؛
     * نقطه‌ی حقیقتِ ساختار یکی شد.
     */
    private function present(Plan $p): array
    {
        return (new PlanResource($p))->toArray(request());
    }
}
