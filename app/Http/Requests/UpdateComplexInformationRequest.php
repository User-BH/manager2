<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidatesInformationForm;
use App\Support\Information\InformationForms;

/**
 * «اطلاعاتِ مجتمع» (مرحلهٔ ۱۰ · فاز ۷؛ از ۱۶/۵ فرمِ جدا برای مسکونی و تجاری).
 *
 * ⚠️ نوعِ مجتمع این‌جا نیست: به تعرفه گره خورده و فقط ادمینِ کل عوضش می‌کند (R67). تعدادِ واحد هم نیست — از خریدِ
 * اشتراک می‌آید و از «تنظیمات اشتراک» ویرایش می‌شود (ت-۲).
 */
class UpdateComplexInformationRequest extends BaseFormRequest
{
    use ValidatesInformationForm;

    /** @return list<array<string, mixed>> */
    protected function formFields(): array
    {
        return InformationForms::complex($this->complexType());
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $rules = $this->formRules();
        // مختصات جفت است
        $rules['latitude'][] = 'required_with:longitude';
        $rules['longitude'][] = 'required_with:latitude';

        return [...$rules, 'type' => ['prohibited'], 'units_purchased' => ['prohibited']];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            ...InformationForms::messages($this->formFields()),
            'type.prohibited' => 'نوعِ مجتمع به تعرفه بسته است و فقط ادمینِ کل آن را عوض می‌کند.',
            'units_purchased.prohibited' => 'تعدادِ واحد از «تنظیمات اشتراک» ویرایش می‌شود.',
        ];
    }
}
