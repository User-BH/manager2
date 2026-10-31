<?php

namespace App\Http\Requests;

use App\Support\Iban;
use Closure;

/**
 * شبا و نامِ صاحبِ حسابِ تسویه‌ی تسهیم (۲۰۲۶-۱۰-۳۱).
 *
 * رقمِ کنترلِ شبا سمتِ سرور سنجیده می‌شود (`Iban`)؛ یک رقمِ جابه‌جا یعنی پولِ ساکنان به حسابِ دیگری.
 */
class UpdateSettlementAccountRequest extends BaseFormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'iban' => ['required', 'string', 'max:40', function (string $attribute, mixed $value, Closure $fail): void {
                if (! Iban::valid(is_string($value) ? $value : null)) {
                    $fail('شماره‌ی شبا معتبر نیست؛ «IR» و ۲۴ رقم را دقیق وارد کنید.');
                }
            }],
            'holder_name' => ['required', 'string', 'min:3', 'max:150'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['iban' => 'شماره‌ی شبا', 'holder_name' => 'نامِ صاحبِ حساب'];
    }
}
