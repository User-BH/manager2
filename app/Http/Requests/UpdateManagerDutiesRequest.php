<?php

namespace App\Http\Requests;

/** شرحِ وظایفی که مدیرِ اصلی برای یک مدیر می‌نویسد؛ خالی یعنی پاک شود (۱۶/۷) */
class UpdateManagerDutiesRequest extends BaseFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['duties' => ['present', 'nullable', 'string', 'max:1000']];
    }
}
