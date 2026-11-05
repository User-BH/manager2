<?php

namespace App\Http\Requests;

/** پیوستِ صورت‌جلسه یا قرارداد (۱۴/۷): تصویر یا PDF، نوع از محتوا. */
class DocumentAttachmentRequest extends BaseFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'attachment' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:4096'],
            'restricted' => ['nullable', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['attachment' => 'پیوست', 'restricted' => 'پیوستِ محدود'];
    }
}
