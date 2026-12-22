<?php

namespace Tests\Concerns;

use App\Enums\PlanTier;
use App\Models\Complex;
use App\Models\Plan;
use App\Models\PlanPrice;
use App\Models\Subscription;

/**
 * پلنِ آزمون به شکلِ ساختارِ ۱۳/۶ (سطح + قیمتِ هر مدت) — همان چیزی که پنلِ سوپر ادمین می‌سازد.
 *
 * آزمون‌های پیش از ۱۳/۶ پلن را با یک `price` و یک `months` می‌ساختند. این‌جا همان دو، ردیفِ `plan_prices` ِ همان مدت
 * می‌شوند و سطحِ نیامده اولین سطحی است که هنوز پلنِ فعالی از همان نوع ندارد — تا چند پلنِ یک آزمون همه کارت شوند.
 */
final class TestPlans
{
    /** @param  array<string, mixed>  $attributes */
    public static function create(array $attributes): Plan
    {
        $attributes['tier'] ??= self::freeTier($attributes);
        // ۱۶/۲: قیمتِ هر واحد در ماه همان `price` ِ قدیمی — یک واحد × یک ماه همان مبلغِ پیشین است
        $attributes['unit_price'] ??= ((int) ($attributes['price'] ?? 0)) ?: null;
        $plan = Plan::create($attributes);

        PlanPrice::create([
            'plan_id' => $plan->id,
            'months' => (int) ($attributes['months'] ?? 1),
            'price' => (int) ($attributes['price'] ?? 0),
            'is_active' => true,
        ]);

        return $plan->load('prices');
    }

    /**
     * اشتراکِ فعالِ یک‌ساله با همین سطح برای مجتمع (۱۴/۱): آزمونی که قابلیتِ پلنِ حرفه‌ای یا پیشرفته را می‌سنجد
     * (تقویم، مدیرِ فرعی، درآمد، …) باید مجتمعش همان پلن را داشته باشد، همان‌طور که در محصول.
     */
    public static function subscribe(Complex $complex, PlanTier $tier = PlanTier::Professional): Subscription
    {
        $plan = self::plan($tier);

        return Subscription::withoutGlobalScopes()->create([
            'complex_id' => $complex->id, 'plan' => 'pro', 'plan_id' => $plan->id, 'status' => 'active', 'method' => 'manual',
            'amount' => 0, 'months' => 12, 'starts_at' => now()->subMonth(), 'ends_at' => now()->addYear(),
        ]);
    }

    /**
     * پلنِ آزمونِ همین سطح (یک بار ساخته می‌شود). از ۱۶/۱ اشتراکِ بی سطح (enum ِ قدیمیِ `SubscriptionPlan`) «پایه» است
     * (ت-۳)؛ آزمونی که اشتراکِ دستی می‌سازد و قابلیتِ بالاتر می‌خواهد `plan_id` ِ همین را می‌گذارد.
     */
    public static function plan(PlanTier $tier): Plan
    {
        return Plan::where('slug', 'test-'.$tier->value)->first()
            ?? self::create(['name' => $tier->label(), 'slug' => 'test-'.$tier->value, 'tier' => $tier->value, 'price' => 1000, 'months' => 12]);
    }

    /** @param  array<string, mixed>  $attributes */
    private static function freeTier(array $attributes): string
    {
        $type = $attributes['complex_type'] ?? null;
        $type = $type instanceof \BackedEnum ? $type->value : $type;

        $used = Plan::where('is_active', true)
            ->when($type === null, fn ($q) => $q->whereNull('complex_type'), fn ($q) => $q->where('complex_type', $type))
            ->pluck('tier')->map(fn ($tier) => $tier instanceof PlanTier ? $tier->value : $tier)->all();

        foreach (PlanTier::values() as $tier) {
            if (! in_array($tier, $used, true)) {
                return $tier;
            }
        }

        return PlanTier::Advanced->value;
    }
}
