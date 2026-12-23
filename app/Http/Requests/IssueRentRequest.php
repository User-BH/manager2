<?php

namespace App\Http\Requests;

use App\Support\Jalali;
use Closure;

/** صدورِ اجاره‌بهای یک ماه (۱۶/۹)؛ مبلغ از جدولِ «تعیین اجاره‌بها» می‌آید، نه از این درخواست. */
class IssueRentRequest extends RentTermsRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            ...$this->terms(), ...$this->targets(),
            'period' => ['required', 'string', 'regex:/^1[34]\d{2}-(0[1-9]|1[0-2])$/', self::window()],
            'due_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.today()->toDateString(), 'before:'.today()->addYear()->toDateString()],
        ];
    }

    /** از یک سال پیش (اجاره‌ی عقب‌افتاده) تا ماهِ بعد */
    public static function window(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $now = Jalali::currentPeriod();
            if ($value < Jalali::shiftPeriod($now, -12) || $value > Jalali::shiftPeriod($now, 1)) {
                $fail('ماهِ اجاره باید از یک سالِ گذشته تا ماهِ بعد باشد.');
            }
        };
    }
}
