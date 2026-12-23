<?php

namespace App\Http\Controllers\Api\System;

use App\Enums\ComplexType;
use App\Enums\PlanTier;
use App\Http\Controllers\Controller;
use App\Http\Requests\SavePricingRequest;
use App\Services\Subscription\PriceBook;
use Illuminate\Http\JsonResponse;

/** قیمتِ هر واحد و تخفیفِ مدت‌ها در «تنظیمات حساب» (۱۶/۱۲) — فقط سوپر ادمین؛ ذخیره با تأییدِ دوباره‌ی هویت. */
class PricingController extends Controller
{
    public function __construct(private readonly PriceBook $book) {}

    public function show(): JsonResponse
    {
        return response()->json($this->state());
    }

    public function update(SavePricingRequest $request): JsonResponse
    {
        $data = $request->validated();
        $changed = $this->book->update($data['prices'], $data['discounts'], $data['version']);

        return response()->json([
            'message' => $changed ? 'قیمت‌ها ذخیره شد و از همین حالا برای خریدهای تازه است.' : 'چیزی عوض نشده بود.',
            ...$this->state(),
        ]);
    }

    /** @return array<string, mixed> */
    private function state(): array
    {
        $state = $this->book->current();

        return [
            'version' => PriceBook::version($state),
            'types' => array_map(fn (ComplexType $type) => [
                'type' => $type->value,
                'label' => $type->label(),
                'plans' => array_map(fn (PlanTier $tier) => [
                    'tier' => $tier->value,
                    'label' => $tier->label(),
                    'unitPrice' => $state['prices'][$type->value][$tier->value],
                ], PlanTier::cases()),
            ], ComplexType::cases()),
            'discounts' => array_map(
                fn (int $months, int $percent) => ['months' => $months, 'percent' => $percent],
                array_keys($state['discounts']), $state['discounts'],
            ),
            'limits' => ['minPrice' => PriceBook::MIN_PRICE, 'maxPrice' => PriceBook::MAX_PRICE, 'maxPercent' => PriceBook::MAX_PERCENT],
        ];
    }
}
