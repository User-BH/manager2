<?php

namespace Tests\Concerns;

use App\Models\Complex;
use App\Models\SettlementAccount;

/**
 * پرداختِ اینترنتیِ قبض با تسهیمِ سامان (۲۰۲۶-۱۰-۳۱): ترمینالِ سکو در محیط و حسابِ تسویه‌ی **تأییدشده** برای مجتمع.
 *
 * پلنِ مجاز (حرفه‌ای/پیشرفته، یا اشتراکِ قدیمیِ دارای درگاهِ واقعی) را خودِ آزمون می‌سازد.
 */
trait UsesSplitGateway
{
    /** شبای معتبر (رقمِ کنترلِ درست) */
    protected const SPLIT_IBAN = 'IR820540102680020817909002';

    protected const SPLIT_TERMINAL = '222';

    protected function enableSplit(Complex $complex, string $status = SettlementAccount::ACTIVE): SettlementAccount
    {
        config(['payment.split.terminal_id' => self::SPLIT_TERMINAL]);
        $complex->forceFill(['payment_gateway' => 'none'])->save();

        $account = new SettlementAccount;
        $account->forceFill([
            'complex_id' => $complex->id,
            'iban' => self::SPLIT_IBAN,
            'holder_name' => 'مدیر مجتمع',
            'status' => $status,
            'submitted_at' => now(),
            'reviewed_at' => $status === SettlementAccount::ACTIVE ? now() : null,
        ])->save();

        return $account;
    }
}
