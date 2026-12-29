<?php

namespace App\Http\Requests;

use App\Models\Incident;
use Illuminate\Validation\Rule;

/** خسارت یا شکایتی که مدیر می‌فرستد (۱۶/۱۰): «به تمامی واحدها یا یک یا چند واحد و شخصِ خاص». */
class SendCaseRequest extends StoreIncidentRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'visibility' => ['required', Rule::in([Incident::ALL, Incident::UNITS, Incident::PEOPLE])],
            'unit_ids' => ['nullable', 'array', 'max:500'],
            'unit_ids.*' => ['integer'],
            'user_ids' => ['nullable', 'array', 'max:500'],
            'user_ids.*' => ['integer'],
            'assignee_ids' => ['nullable', 'array', 'max:100'],
            'assignee_ids.*' => ['integer'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [...parent::attributes(), 'visibility' => 'گیرنده', 'unit_ids' => 'واحدها', 'user_ids' => 'افراد', 'assignee_ids' => 'مسئول پیگیری'];
    }
}
