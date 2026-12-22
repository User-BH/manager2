<?php

namespace Tests\Feature;

use App\Enums\ComplexType;
use App\Enums\UserRole;
use App\Exceptions\DomainException;
use App\Models\Plan;
use App\Models\User;
use App\Services\Subscription\UnitPricing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * تعرفه‌ی واحدمحور (مرحلهٔ ۱۶ · فاز ۲؛ سندِ «اولیه»). اعداد **عینِ سند** نوشته شده‌اند، نه از خودِ `UnitPricing`.
 */
class UnitPricingTest extends TestCase
{
    use RefreshDatabase;

    /** قیمتِ هر واحد در ماه (تومان) — سندِ «اولیه» */
    private const UNIT_PRICES = [
        'residential' => ['basic' => 50_000, 'professional' => 80_000, 'advanced' => 100_000],
        'commercial' => ['basic' => 100_000, 'professional' => 160_000, 'advanced' => 200_000],
    ];

    /** درصدِ تخفیفِ هر مدت — سندِ «اولیه» */
    private const DISCOUNTS = [1 => 0, 2 => 10, 3 => 20, 6 => 30, 9 => 40, 12 => 50];

    public function test_the_documents_own_examples_hold_exactly(): void
    {
        $plan = $this->plan(ComplexType::Residential, 'basic');
        $pricing = app(UnitPricing::class);

        $year = $pricing->quote($plan, 100, 12);
        $this->assertSame([60_000_000, 50, 30_000_000], [$year->listAmount, $year->discountPercent, $year->amount]);

        $nine = $pricing->quote($plan, 100, 9);
        $this->assertSame([45_000_000, 40, 27_000_000], [$nine->listAmount, $nine->discountPercent, $nine->amount]);
    }

    public function test_six_plans_and_six_durations_follow_the_document(): void
    {
        $pricing = app(UnitPricing::class);

        foreach (self::UNIT_PRICES as $type => $tiers) {
            $plans = $pricing->plans(ComplexType::from($type));
            $this->assertSame(array_keys($tiers), $plans->map(fn (Plan $p) => $p->tier->value)->all(), $type);

            foreach ($plans as $plan) {
                $price = $tiers[$plan->tier->value];
                $this->assertSame($price, $plan->unit_price);
                foreach (self::DISCOUNTS as $months => $percent) {
                    $quote = $pricing->quote($plan, 7, $months);
                    $this->assertSame($price * 7 * $months, $quote->listAmount);
                    $this->assertSame(intdiv($price * 7 * $months * (100 - $percent), 100), $quote->amount, "{$type} {$plan->tier->value} {$months}");
                }
            }
        }
        $this->assertSame(array_keys(self::DISCOUNTS), UnitPricing::durations());
    }

    public function test_an_unknown_duration_or_unit_count_is_refused(): void
    {
        $plan = $this->plan(ComplexType::Commercial, 'advanced');
        $pricing = app(UnitPricing::class);

        foreach ([[10, 4], [10, 18], [0, 12], [UnitPricing::MAX_UNITS + 1, 12], [-5, 1]] as [$units, $months]) {
            try {
                $pricing->quote($plan, $units, $months);
                $this->fail("{$units} واحد، {$months} ماه پذیرفته شد.");
            } catch (DomainException) {
                $this->addToAssertionCount(1);
            }
        }
        // بزرگ‌ترین خریدِ مجاز در عددِ صحیحِ ۶۴بیتی جا می‌شود و دقیق است
        $max = $pricing->quote($plan, UnitPricing::MAX_UNITS, 12);
        $this->assertSame(200_000 * UnitPricing::MAX_UNITS * 12 / 2, $max->amount);
    }

    public function test_a_residential_plan_cannot_be_bought_for_a_commercial_complex(): void
    {
        $this->expectException(DomainException::class);
        app(UnitPricing::class)->plan('basic', ComplexType::Commercial);
    }

    public function test_the_quotes_endpoint_gives_three_plans_with_six_prices_each(): void
    {
        $user = User::factory()->create(['complex_id' => null, 'role' => UserRole::Owner, 'is_active' => true]);

        $response = $this->actingAs($user)->getJson('/api/v1/subscription/quotes?complex_type=commercial&units=10')->assertOk();

        $this->assertSame(['basic', 'professional', 'advanced'], array_column($response->json('plans'), 'tier'));
        $professional = $response->json('plans.1');
        $this->assertSame(160_000, $professional['unitPrice']);
        $this->assertSame([1, 2, 3, 6, 9, 12], array_column($professional['quotes'], 'months'));
        $this->assertSame(['months' => 12, 'listAmount' => 19_200_000, 'discountPercent' => 50, 'amount' => 9_600_000], $professional['quotes'][5]);

        $this->actingAs($user)->getJson('/api/v1/subscription/quotes?complex_type=commercial&units=0')->assertStatus(422);
        $this->actingAs($user)->getJson('/api/v1/subscription/quotes?complex_type=villa&units=10')->assertStatus(422);
    }

    private function plan(ComplexType $type, string $tier): Plan
    {
        return app(UnitPricing::class)->plans($type)->first(fn (Plan $p) => $p->tier->value === $tier);
    }
}
