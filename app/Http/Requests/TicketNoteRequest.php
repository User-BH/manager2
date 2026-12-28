<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\CleansTicketText;
use App\Models\SupportTicket;

/** یادداشتِ داخلیِ تیمِ پشتیبانی روی تیکت (۱۴/۴؛ سندِ سوپر ادمین ۶۶) — فقط متن، بی پیوست. */
class TicketNoteRequest extends BaseFormRequest
{
    use CleansTicketText;

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['body' => ['required', 'string', 'min:2', 'max:'.SupportTicket::STAFF_BODY_MAX]];
    }

    protected function prepareForValidation(): void
    {
        $this->cleanText(['body']);
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['body' => 'متن یادداشت'];
    }
}
