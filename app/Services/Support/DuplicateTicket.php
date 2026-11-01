<?php

namespace App\Services\Support;

use App\Models\SupportTicket;
use App\Models\SupportTicketMessage;
use RuntimeException;

/**
 * «همین را همین الان فرستادی» — درونِ `TicketDesk`: تراکنش را برمی‌گرداند (و `Uploads::keepIf` فایلِ تکراری را پاک
 * می‌کند)، و بیرون از آن همان تیکت یا پیامِ قبلی پاسخ داده می‌شود. هرگز به کاربر نمی‌رسد.
 */
final class DuplicateTicket extends RuntimeException
{
    public function __construct(public readonly SupportTicket $ticket, public readonly ?SupportTicketMessage $reply = null)
    {
        parent::__construct('duplicate ticket submission');
    }
}
