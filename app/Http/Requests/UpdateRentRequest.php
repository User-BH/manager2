<?php

namespace App\Http\Requests;

use App\Models\BillBatch;

/** اصلاحِ اجاره‌ی صادرشده (۱۶/۹)؛ واحدی که در `amounts` نیست از این اجاره حذف می‌شود. */
class UpdateRentRequest extends RentTermsRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $batch = $this->route('batch');
        $earliest = $batch instanceof BillBatch ? $batch->issued_at->toDateString() : today()->toDateString();

        return [
            ...$this->terms(),
            'amounts' => ['required', 'array', 'max:2000'],
            'amounts.*' => ['required', 'integer', 'min:1', 'max:100000000000'],
            'due_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$earliest, 'before:'.today()->addYears(2)->toDateString()],
            'acknowledge_payments' => ['nullable', 'boolean'],
        ];
    }
}
