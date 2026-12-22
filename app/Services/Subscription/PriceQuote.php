<?php

namespace App\Services\Subscription;

use App\Enums\PlanTier;

/** یک مبلغِ حساب‌شده (`UnitPricing::quote`) — همان که روی قصدِ خرید و اشتراک ثبت می‌شود */
final readonly class PriceQuote
{
    public function __construct(
        public PlanTier $tier,
        public int $units,
        public int $months,
        public int $unitPrice,
        public int $listAmount,
        public int $discountPercent,
        public int $amount,
    ) {}

    /** @return array{months: int, listAmount: int, discountPercent: int, amount: int} */
    public function toArray(): array
    {
        return [
            'months' => $this->months,
            'listAmount' => $this->listAmount,
            'discountPercent' => $this->discountPercent,
            'amount' => $this->amount,
        ];
    }
}
