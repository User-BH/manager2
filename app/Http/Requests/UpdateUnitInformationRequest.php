<?php

namespace App\Http\Requests;

use App\Http\Controllers\Api\UnitInformationController;
use App\Http\Requests\Concerns\ValidatesInformationForm;
use App\Models\Unit;
use App\Support\Information\InformationForms;

/**
 * «اطلاعاتِ ثبت‌شده» ِ واحد به‌دستِ مدیر (مرحلهٔ ۱۰ · فاز ۷؛ از ۱۶/۵ فرمِ کامل با مساحت و طبقه).
 *
 * ⚠️ آن‌چه این مسیر هرگز نمی‌نویسد: شماره و ساختمان، ضریب، مانده، وضعیت و مجتمع — فرمِ واحد یا محاسبه‌ی سامانه.
 */
class UpdateUnitInformationRequest extends BaseFormRequest
{
    use ValidatesInformationForm;

    /** ستون‌هایی که این مسیر هرگز نمی‌نویسد */
    public const BILLING_FIELDS = [
        'unit_number', 'building_id', 'coefficient', 'uses_elevator', 'occupancy_status', 'balance', 'is_active',
        'complex_id', 'notes', 'registered_at',
    ];

    /** @return list<array<string, mixed>> */
    protected function formFields(): array
    {
        return InformationForms::unit($this->complexType());
    }

    /**
     * مجوز **پیش از** اعتبارسنجی: ساکنِ واحدِ دیگر باید همان ۴۰۴ ِ «نیست» را بگیرد، نه ۴۲۲ ِ «فیلدها غلط‌اند»
     * (جاروی BOLA ِ ۱۰/۷ همین ترتیب را نشان داد).
     */
    public function authorize(): bool
    {
        $unit = $this->route('unit');

        return $unit instanceof Unit && UnitInformationController::mayAccess($this->user(), $unit);
    }

    protected function failedAuthorization(): never
    {
        abort(404);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [...$this->formRules(), ...array_fill_keys(self::BILLING_FIELDS, ['prohibited'])];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            ...InformationForms::messages($this->formFields()),
            ...array_fill_keys(
                array_map(fn (string $f) => $f.'.prohibited', self::BILLING_FIELDS),
                'این مشخصه از فرمِ واحد یا محاسبه‌ی سامانه می‌آید، نه از این فرم.',
            ),
        ];
    }
}
