<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

/**
 * تأییدِ درخواستِ پیوستن. از ۱۶/۶ نقش و واحد اختیاری‌اند: عضو خودش در «اطلاعات واحد» می‌نویسد و تا آن وقت داشبوردش قفل است.
 * واحدی که مدیر بدهد باید مالِ همین مجتمع و حذف‌نشده باشد.
 */
class ApproveJoinRequestRequest extends BaseFormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'role' => ['sometimes', 'in:owner,tenant'],
            'unit_id' => [
                'nullable',
                Rule::exists('units', 'id')
                    ->where('complex_id', $this->currentComplexId())
                    ->whereNull('deleted_at'),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['role' => 'نقش', 'unit_id' => 'واحد'];
    }
}
