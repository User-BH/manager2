<?php

namespace App\Http\Requests;

use App\Enums\SmsTemplate;
use Illuminate\Validation\Rule;

/**
 * پیامکِ مدیر (۱۴/۸؛ سندِ مدیر ۲۶، د-۸): فقط الگوی ثابت، به همه، مالکان، مستأجران، واحدهای مشخص یا افرادِ مشخص. بدنه‌ی خالی همان یادآوریِ
 * شارژ به همه است. مقدارِ متغیرها کوتاه می‌ماند و متنِ آزاد نیست.
 */
class SendSmsCampaignRequest extends BaseFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $managerTemplates = array_map(fn (SmsTemplate $t) => $t->value, array_values(array_filter(SmsTemplate::cases(), fn (SmsTemplate $t) => $t->kind() === 'manager')));

        return [
            'template' => ['nullable', Rule::in($managerTemplates)],
            'audience' => ['nullable', 'in:all,owners,tenants,units,users'],
            'unit_ids' => ['nullable', 'array', 'max:500'],
            'unit_ids.*' => ['integer'],
            'user_ids' => ['nullable', 'array', 'max:500'],
            'user_ids.*' => ['integer'],
            'values' => ['nullable', 'array'],
            'values.*' => ['nullable', 'string', 'max:30'],
            'client_key' => ['nullable', 'string', 'max:64'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['template' => 'الگو', 'audience' => 'مخاطب', 'unit_ids' => 'واحدها', 'user_ids' => 'افراد', 'values' => 'مقادیر', 'values.*' => 'مقدار', 'client_key' => 'کلیدِ درخواست'];
    }
}
