<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\CleansTicketText;
use App\Models\SupportTicket;

/**
 * پاسخ در گفت‌وگوی تیکت (۱۴/۴) — مالک یا تیمِ پشتیبانی. `await_user` فقط برای تیم معنا دارد: «پاسخ دادم و منتظرِ کاربرم».
 */
class TicketReplyRequest extends BaseFormRequest
{
    use CleansTicketText;

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'body' => ['required', 'string', 'min:2', 'max:'.SupportTicket::BODY_MAX],
            'attachment' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:'.SupportTicket::ATTACHMENT_KB],
            'await_user' => ['sometimes', 'boolean'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->cleanText(['body']);
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['body' => 'متنِ پیام', 'attachment' => 'تصویرِ پیوست', 'await_user' => 'منتظرِ کاربر'];
    }
}
