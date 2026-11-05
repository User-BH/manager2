<?php

namespace App\Http\Requests;

use App\Models\Contract;
use Illuminate\Validation\Rule;

/** پایان یا لغوِ قرارداد (۱۴/۷): سند حذف نمی‌شود. */
class SetContractStatusRequest extends BaseFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'status' => ['required', Rule::in([Contract::ACTIVE, Contract::ENDED, Contract::CANCELLED])],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['status' => 'وضعیت', 'note' => 'توضیح'];
    }
}
