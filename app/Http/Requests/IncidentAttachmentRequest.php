<?php

namespace App\Http\Requests;

use App\Rules\DocumentFile;
use Illuminate\Http\UploadedFile;

/** پیوستِ حادثه (۱۴/۶): تصویر یا PDF، نوع از محتوا. */
class IncidentAttachmentRequest extends BaseFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'attachments' => ['required', 'array', 'min:1', 'max:'.DocumentFile::MAX_FILES],
            'attachments.*' => ['required', new DocumentFile],
        ];
    }

    /** @return list<UploadedFile> */
    public function uploads(): array
    {
        return array_values($this->file('attachments', []));
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['attachments' => 'پیوست', 'attachments.*' => 'پیوست'];
    }
}
