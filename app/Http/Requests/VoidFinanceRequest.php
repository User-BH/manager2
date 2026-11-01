<?php

namespace App\Http\Requests;

/**
 * ابطالِ هزینه، درآمد یا ردیفِ صندوق با دلیل (۱۴/۳؛ سندِ مدیر ۱۳.۵ و ۱۵.۲).
 */
class VoidFinanceRequest extends BaseFormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'min:3', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['reason' => 'دلیل'];
    }
}
