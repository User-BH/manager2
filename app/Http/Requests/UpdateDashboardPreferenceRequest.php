<?php

namespace App\Http\Requests;

use App\Support\Dashboard\DashboardThemes;
use Illuminate\Validation\Rule;

/** «تنظیمات داشبورد» (مرحلهٔ ۱۶ · فاز ۵). کلیدِ نمای ناشناخته ۴۲۲ نیست: سرور دورش می‌ریزد (`DashboardWidgets::resolve`). */
class UpdateDashboardPreferenceRequest extends BaseFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $surfaces = array_keys(DashboardThemes::SURFACES);

        return [
            'widgets' => ['sometimes', 'array', 'max:60'],
            'widgets.*' => ['array:key,visible'],
            'widgets.*.key' => ['required', 'string', 'max:40', 'distinct'],
            'widgets.*.visible' => ['required', 'boolean'],
            'themes' => ['sometimes', 'array:'.implode(',', $surfaces), 'required_array_keys:'.implode(',', $surfaces)],
            'themes.*.accent' => ['required', Rule::in(array_keys(DashboardThemes::ACCENTS))],
            'themes.*.background' => ['required', Rule::in(array_keys(DashboardThemes::BACKGROUNDS))],
            'user_id' => ['prohibited'],
        ];
    }
}
