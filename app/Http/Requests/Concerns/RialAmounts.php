<?php

namespace App\Http\Requests\Concerns;

use App\Models\Complex;

/** مبلغِ ریالیِ فرم‌های تجاری (۱۶/۹، ۱۶/۱۱) */
trait RialAmounts
{
    /** @return list<string> */
    protected function rial(int $min = 10000): array
    {
        $complex = $this->currentComplex();

        return ['nullable', 'integer', 'min:'.$min, 'max:1000000000000',
            // مجتمعِ تومانی قبضِ کسری ندارد
            ...($complex instanceof Complex && $complex->currency !== 'rial' ? ['multiple_of:10'] : [])];
    }
}
