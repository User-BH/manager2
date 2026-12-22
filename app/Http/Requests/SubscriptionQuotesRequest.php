<?php

namespace App\Http\Requests;

use App\Enums\ComplexType;
use App\Services\Subscription\UnitPricing;
use Illuminate\Validation\Rule;

/** کارت‌های پلن و مدتِ جادوی خریدِ مجتمعِ تازه (۱۶/۲؛ `SubscriptionController::quotes`) */
class SubscriptionQuotesRequest extends BaseFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'complex_type' => ['required', Rule::in(ComplexType::values())],
            'units' => ['required', 'integer', 'min:1', 'max:'.UnitPricing::MAX_UNITS],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['complex_type' => 'نوع مجتمع', 'units' => 'تعدادِ واحد'];
    }

    public function complexType(): ComplexType
    {
        return ComplexType::from((string) $this->input('complex_type'));
    }

    public function units(): int
    {
        return (int) $this->input('units');
    }
}
