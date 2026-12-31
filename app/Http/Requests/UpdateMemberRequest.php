<?php

namespace App\Http\Requests;

use App\Enums\UserRole;
use Illuminate\Validation\Rule;

/**
 * تغییرِ نقش یا وضعیتِ فعال‌بودنِ یک عضو.
 *
 * از `Api/System/MemberController.php::update()` بیرون کشیده شد (R9b). قواعد کلمه‌به‌کلمه همان‌اند؛ این
 * جابه‌جایی عمداً رفتار را عوض نمی‌کند.
 */
class UpdateMemberRequest extends BaseFormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // تعلیق و خروج از تعلیق فقط `is_active` را می‌فرستد («جزئیات ۷»، بندِ ۳)
            'role' => ['sometimes', 'required', Rule::in(array_keys(UserRole::options()))],
            'is_active' => ['required_without:role', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['role' => 'نقش'];
    }
}
