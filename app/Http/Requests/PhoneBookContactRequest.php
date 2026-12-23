<?php

namespace App\Http\Requests;

use App\Enums\ContactCategory;
use App\Support\Phone;
use Illuminate\Validation\Rule;

/**
 * مخاطبِ غیرِ عضوِ دفترچه‌ی تلفن (۱۴/۵). شماره موبایل، ثابت یا کوتاه (۱۲۵) است، پس فقط رقم و طول سنجیده می‌شود.
 */
class PhoneBookContactRequest extends BaseFormRequest
{
    protected function prepareForValidation(): void
    {
        // «ي» و «ك» ِ عربی همان «ی» و «ک»، وگرنه جست‌وجو پیدایش نمی‌کند
        foreach (['name', 'title'] as $field) {
            if (is_string($this->input($field))) {
                $this->merge([$field => strtr($this->input($field), ['ي' => 'ی', 'ى' => 'ی', 'ك' => 'ک'])]);
            }
        }
        if ($this->has('phone')) {
            $this->merge(['phone' => Phone::normalize((string) $this->input('phone'))]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'category' => ['sometimes', Rule::enum(ContactCategory::class)],
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'phone' => ['required', 'regex:/^\d{3,15}$/'],
            // «سمت» — ستونِ سومِ جدول و یکی از سه چیزی که سند می‌خواهد
            'title' => ['required', 'string', 'max:120'],
            'hours' => ['nullable', 'string', 'max:60'],
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['category' => 'دسته', 'name' => 'نام و نام خانوادگی', 'phone' => 'شماره', 'title' => 'سمت', 'hours' => 'زمانِ فعالیت', 'note' => 'توضیح'];
    }
}
