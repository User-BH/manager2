<?php

namespace App\Http\Requests;

/**
 * آغازِ واگذاریِ مدیریتِ اصلی (۱۴/۱، پ۵) — گیرنده یکی از اعضای فعالِ همین مجتمع؛ عضویت در `ManagerTransferService`.
 */
class StartManagerTransferRequest extends BaseFormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'user_id' => ['required', 'integer', 'min:1'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['user_id' => 'گیرنده'];
    }
}
