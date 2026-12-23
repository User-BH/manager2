<?php

namespace App\Http\Requests;

use App\Enums\IncidentStatus;
use App\Models\Incident;
use Illuminate\Validation\Rule;

/** رسیدگیِ مدیر به حادثه (۱۴/۶؛ سندِ مدیر ۲۰.۲–۲۰.۴، سندِ واحد ۷۴ و ۷۶). */
class UpdateIncidentRequest extends BaseFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'status' => ['sometimes', Rule::enum(IncidentStatus::class)],
            'public_note' => ['nullable', 'string', 'max:1000'],
            'visibility' => ['sometimes', Rule::in(Incident::VISIBILITIES)],
            'unit_ids' => ['nullable', 'array', 'max:200'],
            'unit_ids.*' => ['integer'],
            'user_ids' => ['nullable', 'array', 'max:200'],
            'user_ids.*' => ['integer'],
            'assignee_id' => ['sometimes', 'nullable', 'integer'],
            'admin_note' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'expense_id' => ['sometimes', 'nullable', 'integer'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['status' => 'وضعیت', 'public_note' => 'توضیح', 'visibility' => 'نمایش', 'unit_ids' => 'واحدها', 'user_ids' => 'افراد', 'assignee_id' => 'مسئولِ پیگیری', 'admin_note' => 'یادداشتِ مدیر', 'expense_id' => 'هزینه'];
    }
}
