<?php

namespace App\Http\Requests;

/** توضیحِ یک فایل، پس از بارگذاری هم عوض‌شدنی (۱۶/۱۱). */
class DescribeFileRequest extends BaseFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['description' => ['nullable', 'string', 'max:255']];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['description' => 'توضیح'];
    }
}
