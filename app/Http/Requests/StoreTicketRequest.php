<?php

namespace App\Http\Requests;

use App\Enums\TicketTopic;
use App\Http\Requests\Concerns\CleansTicketText;
use App\Http\Requests\Concerns\TicketFiles;
use App\Models\SupportTicket;
use Illuminate\Validation\Rule;

/**
 * ثبتِ تیکتِ پشتیبانی (۱۴/۴؛ سندِ اولیه ۱۱.۱ و ۱۱.۲): عنوان، موضوع، متن و تا پنج فایل («جزئیات ۳»،
 * بندِ ۵). هر فایل پیش از پذیرفته‌شدن از درون بازرسی می‌شود (`FileInspector`).
 */
class StoreTicketRequest extends BaseFormRequest
{
    use CleansTicketText, TicketFiles;

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'min:3', 'max:'.SupportTicket::TITLE_MAX],
            'topic' => ['required', Rule::enum(TicketTopic::class)],
            'body' => ['required', 'string', 'min:10', 'max:'.SupportTicket::BODY_MAX],
            ...$this->fileRules(),
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->cleanText(['title', 'body']);
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['title' => 'عنوان', 'topic' => 'موضوع', 'body' => 'متن درخواست', 'attachments' => 'فایل‌ها', 'attachments.*' => 'فایل', 'attachment' => 'فایل'];
    }
}
