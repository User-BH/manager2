<?php

namespace App\Http\Requests;

use App\Enums\ComplexType;
use App\Enums\PlanTier;
use App\Services\Subscription\PriceBook;
use App\Services\Subscription\UnitPricing;

/** قیمتِ هر واحد و تخفیفِ هر مدت (۱۶/۱۲) — هر دوازده عدد با هم؛ فرمِ ناقص چیزی را ذخیره نمی‌کند. */
class SavePricingRequest extends BaseFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $rules = [
            'version' => ['required', 'string', 'max:64'],
            'prices' => ['required', 'array:'.implode(',', ComplexType::values())],
            'discounts' => ['required', 'array:'.implode(',', UnitPricing::durations())],
        ];
        foreach (ComplexType::values() as $type) {
            $rules["prices.{$type}"] = ['required', 'array:'.implode(',', PlanTier::values())];
            foreach (PlanTier::values() as $tier) {
                $rules["prices.{$type}.{$tier}"] = ['required', 'integer', 'min:'.PriceBook::MIN_PRICE, 'max:'.PriceBook::MAX_PRICE];
            }
        }
        foreach (UnitPricing::durations() as $months) {
            $rules["discounts.{$months}"] = ['required', 'integer', 'min:0', 'max:'.PriceBook::MAX_PERCENT];
        }

        return $rules;
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        $names = ['version' => 'نسخه', 'prices' => 'قیمت‌ها', 'discounts' => 'تخفیف‌ها'];
        foreach (ComplexType::cases() as $type) {
            $names["prices.{$type->value}"] = 'قیمت‌های '.$type->label();
            foreach (PlanTier::cases() as $tier) {
                $names["prices.{$type->value}.{$tier->value}"] = "قیمتِ {$tier->label()} ِ {$type->label()}";
            }
        }
        foreach (UnitPricing::durations() as $months) {
            $names["discounts.{$months}"] = "تخفیفِ {$months} ماهه";
        }

        return $names;
    }
}
