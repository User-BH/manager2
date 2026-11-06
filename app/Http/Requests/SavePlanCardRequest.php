<?php

namespace App\Http\Requests;

/** پیش‌نویسِ کارتِ پلن (۱۴/۹؛ سند ۸ و ۱۱). کلیدها را `PlanCatalog::cardOptions` در کنترلر می‌سنجد. */
class SavePlanCardRequest extends BaseFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'min:2', 'max:100'],
            'description' => ['nullable', 'string', 'max:500'],
            'badge' => ['nullable', 'string', 'max:40'],
            'items' => ['required', 'array', 'min:1', 'max:40'],
            'items.*' => ['required', 'string', 'distinct', 'max:40'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['title' => 'عنوان', 'description' => 'توضیح', 'badge' => 'نشان', 'items' => 'قابلیت‌ها', 'items.*' => 'قابلیت', 'sort_order' => 'ترتیب', 'note' => 'یادداشت'];
    }
}
