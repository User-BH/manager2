<?php

namespace Tests\Concerns;

use App\Models\Bill;
use App\Models\Unit;
use App\Models\User;
use App\Models\WalletTransaction;

/**
 * دفترِ کیفِ پولِ پیش از برداشتنش (۲۰۲۶-۱۰-۳۱) — تاریخچه‌ی مالی که دست نمی‌خورد.
 *
 * کیف دیگر رفتاری ندارد (نه پرداخت، نه برداشت)؛ ولی ردیف‌هایش در پایگاه‌داده‌ی واقعی مانده‌اند. آزمون‌هایی که
 * می‌سنجند تاریخچه با تغییرِ شماره، بازیابیِ حساب، بکاپ یا حذفِ والد گم نمی‌شود، همان ردیف را مستقیم می‌سازند.
 */
trait LegacyWallet
{
    protected function legacyWalletCredit(User $owner, Unit $unit, float $amount, ?Bill $bill = null, string $source = WalletTransaction::SOURCE_ADJUSTMENT): WalletTransaction
    {
        return WalletTransaction::create([
            'complex_id' => $unit->complex_id,
            'unit_id' => $unit->id,
            'user_id' => $owner->id,
            'direction' => WalletTransaction::CREDIT,
            'amount' => $amount,
            'balance_after' => $this->legacyWalletBalance($owner) + $amount,
            'source' => $source,
            'bill_id' => $bill?->id,
            'note' => 'ردیفِ کیفِ پیش از ۲۰۲۶-۱۰-۳۱',
        ]);
    }

    protected function legacyWalletBalance(User $owner): float
    {
        $rows = WalletTransaction::withoutGlobalScopes()->where('user_id', $owner->id)->get(['direction', 'amount']);

        return (float) $rows->sum(fn (WalletTransaction $row) => $row->direction === WalletTransaction::CREDIT
            ? (float) $row->amount
            : -(float) $row->amount);
    }
}
