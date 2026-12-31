<?php

namespace App\Http\Requests;

use App\Services\Platform\PlatformAudience;
use Illuminate\Validation\Rule;

/** پیش‌نمایشِ تعدادِ مخاطبان (۱۴/۸). */
class PlatformAudienceRequest extends BaseFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'audience' => ['required', Rule::in(PlatformAudience::VALUES)],
            'complex_id' => ['nullable', 'required_if:audience,complex,manager', 'integer', 'exists:complexes,id'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['audience' => 'مخاطب', 'complex_id' => 'مجتمع'];
    }
}
