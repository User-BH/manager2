<?php

namespace App\Http\Requests;

use App\Models\PeriodicService;
use Illuminate\Validation\Rule;

/** توقف، ادامه یا پایانِ سرویس (۱۴/۶). */
class SetServiceStatusRequest extends BaseFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['status' => ['required', Rule::in([PeriodicService::ACTIVE, PeriodicService::PAUSED, PeriodicService::ENDED])]];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['status' => 'وضعیت'];
    }
}
