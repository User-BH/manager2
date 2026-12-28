<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\CleansTicketText;
use App\Http\Requests\Concerns\TicketFiles;
use App\Models\SupportTicket;

/**
 * پاسخ در گفت‌وگوی تیکت (۱۴/۴) — مالک یا تیمِ پشتیبانی. `await_user` فقط برای تیم معنا دارد: «پاسخ دادم و منتظرِ کاربرم».
 */
class TicketReplyRequest extends BaseFormRequest
{
    use CleansTicketText, TicketFiles;

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'body' => ['nullable', 'required_without_all:attachments,attachment', 'string', 'max:'.($this->is('api/*/system/*') ? SupportTicket::STAFF_BODY_MAX : SupportTicket::BODY_MAX)],
            ...$this->fileRules(),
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
        return ['body' => 'متن پیام', 'attachments' => 'فایل‌ها', 'attachments.*' => 'فایل', 'attachment' => 'فایل', 'await_user' => 'منتظر کاربر'];
    }
}
