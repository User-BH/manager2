<?php

namespace App\Http\Requests;

use App\Services\Account\BulkInvitations;

/**
 * دعوت به چند شماره (۱۴/۵؛ سندِ مدیر ۸.۴). این‌جا فقط شکل و سقفِ تعداد؛ اعتبارِ هر شماره و واحد جدا در `BulkInvitations` تا
 * یک شماره‌ی بد بقیه را برنگرداند و نتیجه‌اش ردیفِ خودش را داشته باشد.
 */
class BulkInviteRequest extends BaseFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'rows' => ['required', 'array', 'min:1', 'max:'.BulkInvitations::MAX_IMPORT],
            'rows.*.phone' => ['required', 'string', 'max:30'],
            'rows.*.role' => ['sometimes', 'in:owner,tenant'],
            'rows.*.unit_id' => ['nullable', 'integer'],
            'send_sms' => ['sometimes', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['rows' => 'فهرستِ شماره‌ها', 'rows.*.phone' => 'شماره', 'rows.*.role' => 'نقش', 'rows.*.unit_id' => 'واحد', 'send_sms' => 'ارسالِ پیامک'];
    }
}
