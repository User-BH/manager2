<?php

namespace App\Http\Requests;

use App\Enums\TicketTopic;
use App\Http\Requests\Concerns\CleansTicketText;
use App\Models\SupportTicket;
use Illuminate\Validation\Rule;

/**
 * ثبتِ تیکتِ پشتیبانی (۱۴/۴؛ سندِ اولیه ۱۱.۱ و ۱۱.۲): عنوان، موضوع، متن و حداکثر یک تصویر. `mimes` نوع را از **محتوای**
 * فایل می‌خواند، نه از پسوند (`UploadSecurityTest`)؛ SVG و PDF عمداً نیستند — فقط تصویر.
 */
class StoreTicketRequest extends BaseFormRequest
{
    use CleansTicketText;

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'min:3', 'max:150'],
            'topic' => ['required', Rule::enum(TicketTopic::class)],
            'body' => ['required', 'string', 'min:10', 'max:'.SupportTicket::BODY_MAX],
            'attachment' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:'.SupportTicket::ATTACHMENT_KB],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->cleanText(['title', 'body']);
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['title' => 'عنوان', 'topic' => 'موضوع', 'body' => 'متنِ درخواست', 'attachment' => 'تصویرِ پیوست'];
    }
}
