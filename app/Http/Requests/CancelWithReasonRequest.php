<?php

namespace App\Http\Requests;

/** لغو با دلیل (۱۴/۸؛ سندِ سوپر ادمین ۳۰): اطلاعیه یا کمپینِ پلتفرم. */
class CancelWithReasonRequest extends BaseFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'min:3', 'max:255']];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['reason' => 'دلیل'];
    }
}
