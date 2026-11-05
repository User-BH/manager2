<?php

namespace App\Http\Requests;

/** پیوستِ حادثه (۱۴/۶): تصویر یا PDF، نوع از محتوا. */
class IncidentAttachmentRequest extends BaseFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'attachment' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:4096'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['attachment' => 'پیوست'];
    }
}
