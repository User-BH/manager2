<?php

namespace App\Http\Requests;

/** ردِ گروهیِ درخواست‌های عضویت (۱۴/۵؛ سندِ مدیر ۸.۳). */
class BulkRejectJoinRequestsRequest extends BaseFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'ids' => ['required', 'array', 'min:1', 'max:50'],
            'ids.*' => ['required', 'integer', 'distinct'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['ids' => 'درخواست‌ها', 'ids.*' => 'درخواست'];
    }
}
