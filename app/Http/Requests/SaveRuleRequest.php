<?php

namespace App\Http\Requests;

use App\Models\RuleEntry;
use Illuminate\Validation\Rule;

/** قانون یا پستِ آیین‌نامه (۱۶/۱۰). متنِ قانون الزامی است؛ پست می‌تواند فقط عنوان و فایل باشد. */
class SaveRuleRequest extends BaseFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'kind' => ['required', Rule::in([RuleEntry::RULE, RuleEntry::POST])],
            'title' => ['required', 'string', 'min:2', 'max:150'],
            'body' => ['nullable', 'string', 'max:10000', 'required_if:kind,'.RuleEntry::RULE],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['kind' => 'نوع', 'title' => 'عنوان', 'body' => 'متن'];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['body.required_if' => 'متنِ قانون را بنویسید.'];
    }
}
