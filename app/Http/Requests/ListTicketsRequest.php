<?php

namespace App\Http\Requests;

use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Enums\TicketTopic;
use Illuminate\Validation\Rule;

/** فیلترهای صفِ تیکتِ سوپر ادمین (۱۴/۴؛ سندِ سوپر ادمین ۶۵) — «باز» یعنی هر چه بسته نیست. */
class ListTicketsRequest extends BaseFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'status' => ['nullable', Rule::in(['open', ...array_column(TicketStatus::cases(), 'value')])],
            'priority' => ['nullable', Rule::enum(TicketPriority::class)],
            'topic' => ['nullable', Rule::enum(TicketTopic::class)],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            // شماره‌ی تیکت (T-00042 یا 42) یا بخشی از عنوان
            'q' => ['nullable', 'string', 'max:60'],
            'user_id' => ['nullable', 'integer'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['status' => 'وضعیت', 'priority' => 'اولویت', 'topic' => 'موضوع', 'from' => 'از تاریخ', 'to' => 'تا تاریخ', 'q' => 'جست‌وجو', 'user_id' => 'کاربر'];
    }
}
