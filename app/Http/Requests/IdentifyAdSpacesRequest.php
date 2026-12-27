<?php

namespace App\Http\Requests;

use App\Models\AdSpace;
use Illuminate\Validation\Rule;

/** «شناسایی فضاها»: از هر نوع چند تا («جزئیات ۳»، بندِ ۱۹) */
class IdentifyAdSpacesRequest extends BaseFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'items' => ['required', 'array', 'min:1', 'max:'.count(AdSpace::KINDS)],
            'items.*.kind' => ['required', 'string', 'distinct', Rule::in(array_keys(AdSpace::KINDS))],
            'items.*.count' => ['required', 'integer', 'min:1', 'max:30'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['items' => 'فضاها', 'items.*.kind' => 'نوع فضا', 'items.*.count' => 'تعداد'];
    }
}
