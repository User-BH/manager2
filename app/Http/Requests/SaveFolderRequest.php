<?php

namespace App\Http\Requests;

/** پوشه‌ی قراردادها (۱۶/۱۱): نام، و هنگامِ ساختن پوشه‌ی بالایی. */
class SaveFolderRequest extends BaseFormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('name'))) {
            // نویسه‌های کنترلی و جهت‌دهنده نامِ پوشه را چیزِ دیگری نشان می‌دهند
            $this->merge(['name' => trim((string) preg_replace('/[\p{Cc}\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', '', strtr($this->input('name'), ['ي' => 'ی', 'ى' => 'ی', 'ك' => 'ک'])))]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['name' => ['required', 'string', 'max:100'], 'parent_id' => ['nullable', 'integer']];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['name' => 'نام پوشه', 'parent_id' => 'پوشه‌ی بالایی'];
    }
}
