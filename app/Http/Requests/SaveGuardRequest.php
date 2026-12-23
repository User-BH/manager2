<?php

namespace App\Http\Requests;

use App\Support\Phone;

/** نگهبان (۱۴/۶؛ سندِ مدیر ۱۹.۱) — فقط اطلاعاتِ کاری. */
class SaveGuardRequest extends BaseFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'phone' => ['nullable', 'regex:/^\d{3,15}$/'],
            'show_phone' => ['sometimes', 'boolean'],
            'company' => ['nullable', 'string', 'max:120'],
            'title' => ['nullable', 'string', 'max:120'],
            'note' => ['nullable', 'string', 'max:255'],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['name' => 'نام', 'phone' => 'شماره‌ی کاری', 'show_phone' => 'نمایشِ شماره', 'company' => 'شرکت', 'title' => 'سمت', 'note' => 'توضیح', 'photo' => 'تصویر'];
    }

    protected function prepareForValidation(): void
    {
        if ($this->filled('phone')) {
            $this->merge(['phone' => Phone::normalize((string) $this->input('phone'))]);
        }
    }
}
