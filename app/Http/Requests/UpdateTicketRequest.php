<?php

namespace App\Http\Requests;

use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use Illuminate\Validation\Rule;

/**
 * وضعیت، اولویت یا مسئولِ تیکت (۱۴/۴؛ سندِ سوپر ادمین ۶۷). جابه‌جاییِ مجازِ وضعیت و این‌که مسئول سوپر ادمینِ فعال باشد را
 * `TicketDesk` می‌سنجد؛ این‌جا فقط شکلِ ورودی.
 */
class UpdateTicketRequest extends BaseFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'status' => ['sometimes', 'nullable', Rule::enum(TicketStatus::class)],
            'priority' => ['sometimes', 'nullable', Rule::enum(TicketPriority::class)],
            'assignee_id' => ['sometimes', 'nullable', 'integer'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['status' => 'وضعیت', 'priority' => 'اولویت', 'assignee_id' => 'مسئولِ رسیدگی'];
    }
}
