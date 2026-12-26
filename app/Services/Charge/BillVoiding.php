<?php

namespace App\Services\Charge;

use App\Enums\BillStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Exceptions\DomainException;
use App\Models\Bill;
use App\Models\BillEvent;
use App\Models\Payment;
use App\Models\User;
use App\Services\Payment\RefundLedger;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;

/**
 * ابطالِ قبض (مرحلهٔ ۱۴/۲؛ سندِ مدیر ۱۱.۱۱) — با دلیل، ابطال‌کننده، زمان و اثرِ مالیِ روشن.
 *
 * - مبلغِ پیش از ابطال روی `void_total` می‌ماند و `total_amount` صفر می‌شود، تا هیچ جمعِ بدهی‌ای قبض را نشمارد.
 * - پولِ دریافت‌شده **بازپرداختِ خودکار نیست**: «بازپرداختِ معوقِ» پرداخت‌کنندگانِ همان قبض ثبت می‌شود (`RefundLedger`)
 *   و مدیر جدا برمی‌گرداند و ثبت می‌کند — عملیاتِ مستقلِ خودش. تراکنش‌ها پاک نمی‌شوند.
 * - رسیدِ در انتظارِ همان قبض با دلیلِ «قبض ابطال شد» رد می‌شود تا تأییدِ بعدی پولی به قبضِ باطل نبندد؛ پرداختِ اینترنتیِ
 *   دیررسیده همان مسیرِ مازاد را می‌رود (`PaymentService`).
 * - یک بار: زیرِ قفلِ ردیف، ابطالِ دوم ۴۰۹. پیوست و تاریخچه می‌مانند؛ صدورِ دوباره‌ی دوره قبضِ باطل را بازنمی‌سازد.
 */
final class BillVoiding
{
    public function __construct(private readonly RefundLedger $refunds) {}

    public function void(Bill $bill, User $by, ?string $reason): Bill
    {
        return DB::transaction(function () use ($bill, $by, $reason): Bill {
            $row = Bill::withoutGlobalScopes()->lockForUpdate()->findOrFail($bill->id);

            if ($row->status === BillStatus::Void) {
                throw DomainException::conflict('این قبض پیش‌تر حذف شده است.', 'bill.already_void');
            }

            $total = (float) $row->total_amount;
            $paid = (float) $row->paid_amount;

            if ($paid > 0) {
                $this->refunds->oweBillReduction($row, $paid, 'حذف قبض «'.$row->name().'»'.($reason !== null ? ': '.$reason : ''));
            }

            Payment::withoutGlobalScopes()->where('bill_id', $row->id)
                ->where('method', PaymentMethod::Receipt)->where('status', PaymentStatus::Pending)
                ->update(['status' => PaymentStatus::Rejected->value, 'review_note' => 'قبض حذف شد', 'reviewed_by' => $by->id, 'reviewed_at' => now()]);

            $row->forceFill([
                'void_total' => $total,
                'total_amount' => 0,
                'paid_amount' => 0,
                'status' => BillStatus::Void,
                'voided_at' => now(),
                'voided_by' => $by->id,
                'void_reason' => $reason,
            ])->save();

            BillEvent::record($row, BillEvent::VOIDED, $total, 0, $reason);
            Audit::log('bill.voided', 'حذف قبض', $row, [
                'period' => $row->period, 'unit_id' => $row->unit_id, 'total' => $total, 'paid_owed_back' => $paid, 'reason' => $reason,
            ]);

            return $row;
        }, attempts: 3);
    }
}
