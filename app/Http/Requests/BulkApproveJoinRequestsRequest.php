<?php

namespace App\Http\Requests;

/** تأییدِ گروهیِ درخواست‌های عضویت (۱۴/۵؛ سندِ مدیر ۸.۳) — هر مورد با نقش و واحدِ خودش؛ نتیجه‌ی هر مورد جدا. */
class BulkApproveJoinRequestsRequest extends BaseFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*.id' => ['required', 'integer', 'distinct'],
            'items.*.role' => ['required', 'in:owner,tenant'],
            'items.*.unit_id' => ['required', 'integer'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['items' => 'درخواست‌ها', 'items.*.id' => 'درخواست', 'items.*.role' => 'نقش', 'items.*.unit_id' => 'واحد'];
    }
}
