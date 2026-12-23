<?php

namespace App\Http\Requests;

use App\Enums\ResidentRelation;
use App\Http\Requests\Concerns\ValidatesInformationForm;
use App\Services\Units\UnitDeclarations;
use App\Support\Digits;
use App\Support\Information\InformationForms;
use App\Support\Information\UnitNumber;
use Illuminate\Validation\Rule;

/**
 * «اطلاعات واحد» ِ خودِ عضو (مرحلهٔ ۱۶ · فاز ۵): شماره (عدد + حرف)، نسبت و فیلدهای همان نوعِ مجتمع.
 *
 * واحد و حساب از درخواست خوانده نمی‌شوند: حساب خودِ واردشده است و واحد را سرور از شماره پیدا می‌کند.
 */
class UpdateMyUnitInformationRequest extends BaseFormRequest
{
    use ValidatesInformationForm {
        prepareForValidation as prepareFields;
        attributes as fieldAttributes;
        messages as fieldMessages;
    }

    /** @return list<array<string, mixed>> */
    protected function formFields(): array
    {
        return InformationForms::unit($this->complexType());
    }

    protected function prepareForValidation(): void
    {
        $this->prepareFields();
        $suffix = UnitNumber::suffix($this->input('unit_suffix'));
        $this->merge([
            'unit_digits' => is_scalar($this->input('unit_digits')) ? trim((string) Digits::toLatin((string) $this->input('unit_digits'))) : null,
            'unit_suffix' => $suffix === '' ? null : $suffix,
        ]);

        // واحدی که مدیر داده: شماره و نسبت از خودِ تخصیص، نه از درخواست («QR-1» هم در قالبِ عدد + حرف نمی‌گنجد)
        $declarations = app(UnitDeclarations::class);
        $complex = $this->activeComplex();
        $assigned = $declarations->assignedTenure($this->user(), $complex->id, $declarations->of($this->user(), $complex->id));
        if ($assigned !== null) {
            $this->merge(['unit_digits' => '1', 'unit_suffix' => null, 'relation' => $assigned->relation->value]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'unit_digits' => ['required', 'regex:/^[0-9]{1,'.UnitNumber::MAX_DIGITS.'}$/', 'not_regex:/^0+$/'],
            'unit_suffix' => ['nullable', 'string', 'regex:'.UnitNumber::SUFFIX],
            'relation' => ['required', Rule::enum(ResidentRelation::class)],
            ...$this->formRules(),
            'unit_id' => ['prohibited'],
            'user_id' => ['prohibited'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [...$this->fieldAttributes(), 'unit_digits' => 'شماره واحد', 'unit_suffix' => 'حرف واحد', 'relation' => 'مالک یا مستأجر'];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            ...$this->fieldMessages(),
            'unit_digits.regex' => 'شماره واحد فقط عدد است.',
            'unit_digits.not_regex' => 'شماره واحد نمی‌تواند صفر باشد.',
            'unit_suffix.regex' => 'حرف واحد حداکثر سه حرف است؛ عدد و نماد نمی‌پذیرد.',
        ];
    }
}
