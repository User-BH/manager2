<?php

namespace App\Http\Requests;

use App\Enums\CaseKind;
use App\Enums\IncidentSeverity;
use Illuminate\Validation\Rule;

/** ثبتِ خسارت، حادثه یا شکایت (۱۴/۶، ۱۶/۱۰). دسته‌ها از نوعِ مسیر می‌آید. */
class StoreIncidentRequest extends BaseFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'min:3', 'max:150'],
            'category' => ['required', Rule::in(array_keys($this->kind()->categories()))],
            'description' => ['required', 'string', 'min:5', 'max:5000'],
            'occurred_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:tomorrow'],
            'location' => ['nullable', 'string', 'max:120'],
            'severity' => ['nullable', Rule::enum(IncidentSeverity::class)],
            // خالی یعنی «فضای مشترک»؛ شناسه‌ها را `Audience::units` می‌سنجد
            'related_unit_ids' => ['nullable', 'array', 'max:500'],
            'related_unit_ids.*' => ['integer'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['title' => 'عنوان', 'category' => 'دسته', 'description' => 'شرح', 'occurred_on' => 'تاریخ وقوع', 'location' => 'محل', 'severity' => 'شدت', 'related_unit_ids' => 'واحدهای مرتبط'];
    }

    protected function kind(): CaseKind
    {
        return $this->routeIs('*complaints.*') ? CaseKind::Complaint : CaseKind::Incident;
    }
}
