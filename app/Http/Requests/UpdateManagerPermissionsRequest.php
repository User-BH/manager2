<?php

namespace App\Http\Requests;

use App\Enums\ManagerPermission;
use Illuminate\Validation\Rule;

/**
 * مجوزهای مدیرِ فرعی (۱۴/۱؛ سندِ مدیر ۱۰.۱): فقط کلیدهای `ManagerPermission`؛ فهرستِ خالی یعنی «هیچ مجوزی».
 */
class UpdateManagerPermissionsRequest extends BaseFormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'permissions' => ['present', 'array'],
            'permissions.*' => ['string', 'distinct', Rule::in(ManagerPermission::values())],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['permissions' => 'مجوزها'];
    }
}
