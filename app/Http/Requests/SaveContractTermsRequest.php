<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\RialAmounts;

/** مبالغِ قراردادِ یک نفر برای یک واحد (۱۶/۱۱) — همه به ریال. */
class SaveContractTermsRequest extends BaseFormRequest
{
    use RialAmounts;

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            // تعلقِ واحد به همان نفر در کنترلر سنجیده می‌شود
            'unit_id' => ['nullable', 'integer'],
            'rent_rial' => $this->rial(),
            'increase_rial' => $this->rial(),
            'extras' => ['nullable', 'array', 'max:15'],
            'extras.*.label' => ['required', 'string', 'max:60'],
            'extras.*.amount' => ['required', 'integer', 'min:1', 'max:1000000000000'],
            'starts_on' => ['nullable', 'date_format:Y-m-d'],
            'ends_on' => ['nullable', 'date_format:Y-m-d', ...($this->filled('starts_on') ? ['after:starts_on'] : [])],
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['unit_id' => 'واحد', 'rent_rial' => 'مبلغ اجاره‌بها', 'increase_rial' => 'مبلغ افزایش سالانه', 'extras' => 'مبالغ دیگر', 'extras.*.label' => 'عنوانِ مبلغ', 'extras.*.amount' => 'مبلغ', 'starts_on' => 'شروع قرارداد', 'ends_on' => 'پایان قرارداد', 'note' => 'توضیحات'];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['*.multiple_of' => 'مبلغ به ریال باید مضربِ ۱۰ باشد.', 'ends_on.after' => 'پایان قرارداد باید پس از شروع آن باشد.'];
    }

    /** @return array{rent_rial: int|null, increase_rial: int|null, extras: list<array{label: string, amount: int}>, starts_on: string|null, ends_on: string|null, note: string|null} */
    public function terms(): array
    {
        $data = $this->validated();

        return [
            'rent_rial' => isset($data['rent_rial']) ? (int) $data['rent_rial'] : null,
            'increase_rial' => isset($data['increase_rial']) ? (int) $data['increase_rial'] : null,
            'extras' => array_values(array_map(fn (array $e) => ['label' => trim((string) $e['label']), 'amount' => (int) $e['amount']], $data['extras'] ?? [])),
            'starts_on' => $data['starts_on'] ?? null,
            'ends_on' => $data['ends_on'] ?? null,
            'note' => $data['note'] ?? null,
        ];
    }
}
