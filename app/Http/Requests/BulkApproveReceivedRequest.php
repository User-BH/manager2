<?php

namespace App\Http\Requests;

/** تأییدِ چند درخواستِ رسیده به شماره‌ی مدیر، همه به یک مجتمع («جزئیات ۳»، بندِ ۳) */
class BulkApproveReceivedRequest extends BulkRejectJoinRequestsRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [...parent::rules(), 'complex_id' => ['nullable', 'integer']];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [...parent::attributes(), 'complex_id' => 'مجتمع'];
    }
}
