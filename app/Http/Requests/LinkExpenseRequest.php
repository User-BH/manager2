<?php

namespace App\Http\Requests;

/** پیوند به هزینه‌ی ثبت‌شده (۱۴/۶؛ سندِ مدیر ۱۸.۵). */
class LinkExpenseRequest extends BaseFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'expense_id' => ['required', 'integer'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['expense_id' => 'هزینه'];
    }
}
