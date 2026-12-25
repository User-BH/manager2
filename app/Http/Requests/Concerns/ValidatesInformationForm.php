<?php

namespace App\Http\Requests\Concerns;

use App\Enums\ComplexType;
use App\Exceptions\DomainException;
use App\Models\Complex;
use App\Support\ComplexResolver;
use App\Support\Digits;
use App\Support\Information\InformationForms;

/**
 * سنجشِ فرم‌هایی که تعریفشان در `InformationForms` است (مرحلهٔ ۱۶ · فاز ۵): قواعد، نام‌ها و پیام‌ها از همان فهرست.
 *
 * @phpstan-import-type Field from InformationForms
 */
trait ValidatesInformationForm
{
    private ?Complex $activeComplex = null;

    /** مجتمعِ فعالِ همین درخواست — نوعش فرم را تعیین می‌کند، نه چیزی که کلاینت بفرستد */
    protected function activeComplex(): Complex
    {
        return $this->activeComplex ??= Complex::query()->find(ComplexResolver::activeId())
            ?? throw DomainException::precondition('ابتدا یک مجتمع را انتخاب کنید.', 'complex.not_selected');
    }

    /**
     * نوعی که فرم از آن ساخته می‌شود. بی کاربرِ واردشده فقط سازنده‌ی OpenAPI است (مسیرها پشتِ `auth` ‌اند) و فرمِ مسکونی
     * نمونه‌ی سند می‌شود.
     */
    protected function complexType(): ComplexType
    {
        return $this->user() === null ? ComplexType::Residential : $this->activeComplex()->type;
    }

    /** @return list<Field> */
    abstract protected function formFields(): array;

    protected function prepareForValidation(): void
    {
        $clean = [];
        foreach ($this->formFields() as $field) {
            $value = $this->input($field['name']);
            if (is_string($value)) {
                $value = in_array($field['kind'], ['integer', 'decimal'], true) || isset($field['pattern'])
                    ? trim((string) Digits::toLatin($value))
                    : trim($value);
                // رشته‌ی خالی «پر نشده» است، وگرنه فیلدِ اختیاریِ خالی خطای «عدد نیست» می‌گرفت
                $clean[$field['name']] = $value === '' ? null : $value;
            }
        }
        $this->merge($clean);
    }

    /** @return array<string, mixed> */
    protected function formRules(): array
    {
        return InformationForms::rules($this->formFields());
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return InformationForms::labels($this->formFields());
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return InformationForms::messages($this->formFields());
    }

    /**
     * مقدارهای سنجیده‌شده‌ی خودِ فیلدها؛ عدد، عدد است نه رشته.
     *
     * @return array<string, mixed>
     */
    public function fields(): array
    {
        $values = [];
        foreach ($this->formFields() as $field) {
            $value = $this->validated($field['name']);
            $values[$field['name']] = match (true) {
                $value === null => null,
                $field['kind'] === 'integer' => (int) $value,
                $field['kind'] === 'decimal' => (float) $value,
                in_array($field['kind'], ['multi', 'pick'], true) => array_values((array) $value),
                default => $value,
            };
        }
        // فیلدِ وابسته بی انتخابِ خودش معنا ندارد: «تعداد خودرو» وقتی خودرو ندارد
        foreach ($this->formFields() as $field) {
            $when = $field['showWhen'] ?? null;
            if ($when !== null && ! in_array($when['value'], (array) ($values[$when['field']] ?? []), true)) {
                $values[$field['name']] = null;
            }
        }

        return $values;
    }
}
