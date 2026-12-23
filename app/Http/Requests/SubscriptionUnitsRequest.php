<?php

namespace App\Http\Requests;

use App\Services\Subscription\UnitPricing;

/** «ویرایشِ تعدادِ واحدها» (۱۶/۳؛ `SubscriptionController::unitsQuote` و `updateUnits`) — فقط عدد؛ مبلغ از سرور */
class SubscriptionUnitsRequest extends BaseFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'units' => ['required', 'integer', 'min:1', 'max:'.UnitPricing::MAX_UNITS],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['units' => 'تعدادِ واحد'];
    }

    public function units(): int
    {
        return (int) $this->input('units');
    }
}
