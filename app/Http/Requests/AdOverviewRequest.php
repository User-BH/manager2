<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

/** فیلترهای قراردادها، زمان‌بندیِ نمایش و گزارشِ فضاهای تبلیغاتی («جزئیات ۳»، بندِ ۱۹) */
class AdOverviewRequest extends BaseFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(['running', 'reserved', 'ended', 'cancelled', 'owed'])],
            'space' => ['nullable', 'integer', 'min:1'],
            'page' => ['nullable', 'integer', 'min:1'],
            'month' => ['nullable', 'regex:/^1[34]\d{2}-(0[1-9]|1[0-2])$/'],
            'year' => ['nullable', 'integer', 'between:1390,1450'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['q' => 'جستجو', 'status' => 'وضعیت', 'space' => 'فضا', 'month' => 'ماه', 'year' => 'سال'];
    }
}
