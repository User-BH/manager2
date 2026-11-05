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
        if ($this->has('phone')) {
            $this->merge(['phone' => Phone::normalize((string) $this->input('phone'))]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'category' => ['required', Rule::enum(ContactCategory::class)],
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'phone' => ['required', 'regex:/^\d{3,15}$/'],
            'title' => ['nullable', 'string', 'max:120'],
            'hours' => ['nullable', 'string', 'max:60'],
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['category' => 'دسته', 'name' => 'نام', 'phone' => 'شماره', 'title' => 'سمت یا سرویس', 'hours' => 'زمانِ فعالیت', 'note' => 'توضیح'];
    }
}
