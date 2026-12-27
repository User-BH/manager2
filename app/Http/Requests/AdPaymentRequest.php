<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\RialAmounts;
use App\Services\Operations\ServiceSchedule;

/** دریافتیِ یک قراردادِ تبلیغ («جزئیات ۳»، بندِ ۱۹)؛ سقفش را `AdSpaceDesk::receive` زیرِ قفل می‌سنجد. */
class AdPaymentRequest extends BaseFormRequest
{
    use RialAmounts;

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'amount_rial' => ['required', ...$this->rial()],
            'paid_on' => ['required', 'date_format:Y-m-d', 'after:2000-01-01', 'before_or_equal:'.ServiceSchedule::today()->toDateString()],
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['amount_rial' => 'مبلغ', 'paid_on' => 'تاریخ دریافت', 'note' => 'توضیح'];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['*.multiple_of' => 'مبلغ به ریال باید مضرب ۱۰ باشد.', 'paid_on.before_or_equal' => 'تاریخ دریافت نباید بعد از امروز باشد.'];
    }
}
