<?php

namespace App\Http\Requests;

/** تأییدِ درخواستِ رسیده به شماره‌ی خودِ مدیر («جزئیات ۱»، بندِ ۱۰)؛ اینکه مجتمع مالِ خودِ اوست در `JoinRequests` سنجیده می‌شود. */
class ApproveReceivedRequest extends BaseFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['complex_id' => ['nullable', 'integer']];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['complex_id' => 'مجتمع'];
    }
}
