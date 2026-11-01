<?php

namespace App\Services\Payment;

use App\Exceptions\DomainException;
use App\Models\Bill;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\Unit;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;

/**
 * بازپرداخت‌های معوق — جایگزینِ کیف پول (تصمیمِ کارفرما ۲۰۲۶-۱۰-۳۱).
 *
 * پولِ قبض نزدِ مدیرِ مجتمع است؛ پس هر ریالی که بیش از بدهی گرفته شده «بدهیِ مجتمع به پرداخت‌کننده» است، نه موجودیِ
 * خرج‌کردنی. این‌جا ثبت می‌شود و مدیر پس از برگرداندن به کارتِ پرداخت‌کننده «بازپرداخت شد» را با مرجعش می‌زند.
 *
 * هیچ ریالی بی‌صاحب نمی‌ماند: سهمِ هر پرداخت‌کننده از قبض از دفترِ پرداخت‌ها (و برداشت‌های کیفِ قدیمی) خوانده
 * می‌شود؛ مانده‌ی بی‌صاحب گزارش می‌شود.
 */
class RefundLedger
{
    /** مازادِ پرداختی که روی هیچ قبضِ بازِ واحد ننشست */
    public function owePaymentSurplus(Payment $payment, Unit $unit, User $payer, float $amount): Refund
    {
        return $this->owe([
            'complex_id' => $unit->complex_id,
            'unit_id' => $unit->id,
            'user_id' => $payer->id,
            'payment_id' => $payment->id,
            'bill_id' => $payment->bill_id,
            'amount' => round($amount, 2),
            'reason' => Refund::REASON_SURPLUS,
            'note' => 'مازادِ پرداخت #'.$payment->id,
        ]);
    }

    /**
     * کاهشِ مبلغِ قبضی که پرداخت شده: مازاد به **کسانی که پرداختند** — نه به ساکنِ امروزِ واحد.
     *
     * سهمِ هر شخص = تخصیص‌های پرداخت‌هایش روی این قبض + برداشت‌های کیفِ قدیمی برای آن − بازگشت‌های قبلیِ همین قبض به
     * او. از تازه‌ترین پرداخت‌کننده شروع می‌شود و از سهمِ هیچ‌کس بیشتر نمی‌شود.
     *
     * @return float مبلغی که بی‌صاحب ماند (باید صفر باشد؛ اگر نه، گزارش می‌شود)
     */
    public function oweBillReduction(Bill $bill, float $amount, string $note): float
    {
        $shares = [];
        $latest = [];
        $add = function (?int $userId, float $value, ?string $at) use (&$shares, &$latest): void {
            if ($userId === null) {
                return;
            }
            $shares[$userId] = ($shares[$userId] ?? 0.0) + $value;
            if ($at !== null && ($latest[$userId] ?? '') < $at) {
                $latest[$userId] = $at;
            }
        };

        DB::table('payment_allocations')
            ->join('payments', 'payments.id', '=', 'payment_allocations.payment_id')
            ->where('payment_allocations.bill_id', $bill->id)
            ->get(['payments.user_id', 'payment_allocations.amount', 'payment_allocations.created_at'])
            ->each(fn ($row) => $add($row->user_id !== null ? (int) $row->user_id : null, (float) $row->amount, (string) $row->created_at));

        // پرداخت‌ها و بازگشت‌های کیفِ پیش از برداشتنش — تاریخچه
        WalletTransaction::withoutGlobalScopes()->where('bill_id', $bill->id)->get()
            ->each(function (WalletTransaction $row) use ($add): void {
                $sign = match (true) {
                    $row->direction === WalletTransaction::DEBIT && $row->source === WalletTransaction::SOURCE_BILL_PAYMENT => 1.0,
                    $row->direction === WalletTransaction::CREDIT && $row->source === WalletTransaction::SOURCE_BILL_REDUCTION => -1.0,
                    default => 0.0,
                };
                if ($sign !== 0.0) {
                    $add($row->user_id, $sign * (float) $row->amount, $sign > 0 ? (string) $row->created_at : null);
                }
            });

        Refund::withoutGlobalScopes()->where('bill_id', $bill->id)->where('reason', Refund::REASON_BILL_REDUCTION)->get()
            ->each(fn (Refund $row) => $add($row->user_id, -1 * (float) $row->amount, null));

        arsort($latest);
        $left = round($amount, 2);

        foreach (array_keys($latest) as $userId) {
            if ($left <= 0.009) {
                break;
            }

            $share = round(min($left, $shares[$userId] ?? 0.0), 2);
            if ($share <= 0 || User::withoutGlobalScopes()->find($userId) === null) {
                continue;
            }

            $this->owe([
                'complex_id' => $bill->complex_id,
                'unit_id' => $bill->unit_id,
                'user_id' => $userId,
                'bill_id' => $bill->id,
                'amount' => $share,
                'reason' => Refund::REASON_BILL_REDUCTION,
                'note' => $note,
            ]);
            $left = round($left - $share, 2);
        }

        if ($left > 0.009) {
            report(new \RuntimeException("بازگشتِ {$left} از قبضِ #{$bill->id} صاحبِ قطعی نداشت."));
        }

        return max(0.0, $left);
    }

    /** مدیر مبلغ را به کارتِ پرداخت‌کننده برگرداند — فقط یک بار، زیرِ قفل */
    public function markPaid(Refund $refund, User $manager, string $reference): Refund
    {
        return DB::transaction(function () use ($refund, $manager, $reference): Refund {
            $fresh = Refund::withoutGlobalScopes()->whereKey($refund->id)->lockForUpdate()->firstOrFail();

            if ($fresh->status !== Refund::PENDING) {
                throw DomainException::conflict('این بازپرداخت پیش‌تر ثبت شده است.', 'refund.already_paid');
            }

            $fresh->forceFill([
                'status' => Refund::PAID,
                'paid_at' => now(),
                'paid_by' => $manager->id,
                'paid_reference' => trim($reference),
            ])->save();

            Audit::log('refund.paid', 'ثبتِ بازپرداخت به پرداخت‌کننده', $fresh, [
                'amount' => (float) $fresh->amount,
                'reason' => $fresh->reason,
                'reference' => $fresh->paid_reference,
            ], $fresh->complex_id);

            return $fresh;
        }, attempts: 3);
    }

    /** @param  array<string, mixed>  $attributes */
    private function owe(array $attributes): Refund
    {
        if ((float) $attributes['amount'] <= 0) {
            throw DomainException::invalid('مبلغِ بازپرداخت باید بزرگ‌تر از صفر باشد.', 'refund.invalid_amount');
        }

        $refund = new Refund;
        $refund->forceFill($attributes + ['status' => Refund::PENDING])->save();

        return $refund;
    }
}
