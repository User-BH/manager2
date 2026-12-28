<?php

namespace App\Http\Requests;

use App\Models\AdOrder;
use Illuminate\Validation\Rule;

/** فیلترهای «تاریخچه» ِ رزروِ جای تبلیغ */
class AdHistoryRequest extends BaseFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            'space' => ['nullable', 'integer', 'min:1'],
            'status' => ['nullable', Rule::in(['active', 'ended', 'waiting', 'closed', 'released', 'refund'])],
            'method' => ['nullable', Rule::in([AdOrder::ONLINE, AdOrder::RECEIPT])],
            // سالِ تنها یعنی همه‌ی ماه‌های همان سال
            'period' => ['nullable', 'regex:/^1[34]\d{2}(-(0[1-9]|1[0-2]))?$/'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /** @return array{q: string|null, space: int|null, status: string|null, method: string|null, period: string|null} */
    public function filters(): array
    {
        return [
            'q' => $this->validated('q'), 'space' => $this->filled('space') ? (int) $this->validated('space') : null,
            'status' => $this->validated('status'), 'method' => $this->validated('method'), 'period' => $this->validated('period'),
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['q' => 'جستجو', 'space' => 'فضا', 'status' => 'وضعیت', 'method' => 'روش پرداخت', 'period' => 'ماه'];
    }
}
