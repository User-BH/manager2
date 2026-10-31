<?php

namespace App\Http\Requests;

/**
 * تصمیمِ سوپر ادمین روی حسابِ تسویه: تأیید یادداشتِ اختیاری دارد، رد و تعلیق دلیلِ اجباری (کنترلر می‌خواهد).
 */
class ReviewSettlementAccountRequest extends BaseFormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'note' => [$this->routeIs('*settlement-accounts.approve') ? 'nullable' : 'required', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['note' => 'دلیل'];
    }
}
