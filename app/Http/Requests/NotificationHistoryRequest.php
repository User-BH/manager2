<?php

namespace App\Http\Requests;

use App\Support\Jalali;
use Carbon\CarbonInterface;

/** جستجوی اعلان‌ها با روز، ماه و سالِ شمسی («جزئیات ۴»، بندِ ۱۴) */
class NotificationHistoryRequest extends BaseFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            // «۱۴۰۵»، «۱۴۰۵-۰۷» یا «۱۴۰۵-۰۷-۱۲»
            'date' => ['nullable', 'regex:/^1[34]\d{2}(-(0[1-9]|1[0-2])(-(0[1-9]|[12]\d|3[01]))?)?$/'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /** @return array{0: CarbonInterface, 1: CarbonInterface}|null */
    public function range(): ?array
    {
        $date = (string) $this->validated('date');
        if ($date === '') {
            return null;
        }
        if (strlen($date) === 4) {
            return [Jalali::periodRange($date.'-01')[0], Jalali::periodRange($date.'-12')[1]];
        }

        return Jalali::periodRange(substr($date, 0, 7), strlen($date) === 10 ? (int) substr($date, 8) : null);
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['q' => 'جستجو', 'date' => 'تاریخ'];
    }
}
