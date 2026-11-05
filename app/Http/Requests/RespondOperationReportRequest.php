<?php

namespace App\Http\Requests;

use App\Enums\ReportStatus;
use Illuminate\Validation\Rule;

/** رسیدگی به گزارش (۱۴/۶). */
class RespondOperationReportRequest extends BaseFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'status' => ['required', Rule::enum(ReportStatus::class)],
            'response' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['status' => 'وضعیت', 'response' => 'پاسخ'];
    }
}
