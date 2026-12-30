<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** حذفِ مجتمع به دستِ سوپر ادمین؛ دلیل در تاریخچه و کنارِ نامِ مجتمع می‌ماند */
class CloseComplexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isSuperAdmin() === true;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['reason' => ['nullable', 'string', 'max:255']];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['reason' => 'دلیل حذف'];
    }
}
