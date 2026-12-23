<?php

namespace App\Services\Charge;

use App\Enums\BillStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Bill;
use App\Models\BillBatch;
use App\Models\BillEvent;
use App\Models\Payment;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * جریمه‌ی دیرکردِ هر قبض (۱۶/۸؛ سندِ «مدیر»، مالی ۱) — همان که مدیر هنگامِ صدور نوشته، نه یک تنظیمِ سراسری.
 *
 *   • ثابت و درصدی **یک بار** پس از پایانِ مهلت؛ درصدِ روزانه برای هر روز، روی مانده‌ی اصلِ همان روز.
 *   • `penalty_applied_on` آخرین روزِ حساب‌شده است: اجرای دوباره در همان روز چیزی اضافه نمی‌کند و روزهای جاافتاده (سرورِ
 *     خاموش) جبران می‌شوند.
 *   • رسیدی که منتظرِ بررسیِ مدیر است جریمه نمی‌سازد: تأخیر از ساکن نیست. اگر رد شود، روزهای گذشته حساب می‌شوند.
 *   • جریمه روی همان قبض و همان پرداخت‌کننده می‌نشیند؛ جریمه از جریمه گرفته نمی‌شود.
 */
final class LatePenalty
{
    /** @return int تعدادِ قبض‌هایی که جریمه گرفتند */
    public function run(?CarbonImmutable $today = null): int
    {
        $today ??= CarbonImmutable::today();
        $count = 0;

        Bill::withoutGlobalScopes()->whereIn('status', [BillStatus::Unpaid->value, BillStatus::Partial->value])
            ->whereDate('due_date', '<', $today)
            ->whereIn('batch_id', BillBatch::withoutGlobalScopes()->whereNotNull('penalty_type')->select('id'))
            ->select('id')->chunkById(200, function ($bills) use ($today, &$count): void {
                foreach ($bills as $bill) {
                    $count += $this->apply((int) $bill->id, $today) ? 1 : 0;
                }
            });

        return $count;
    }

    public function apply(int $billId, ?CarbonImmutable $today = null): bool
    {
        $today ??= CarbonImmutable::today();

        return DB::transaction(function () use ($billId, $today): bool {
            $bill = Bill::withoutGlobalScopes()->lockForUpdate()->find($billId);
            $batch = $bill?->batch_id !== null ? BillBatch::withoutGlobalScopes()->find($bill->batch_id) : null;

            if ($bill === null || $batch?->penalty_type === null || $bill->due_date === null
                || ! in_array($bill->status, [BillStatus::Unpaid, BillStatus::Partial], true)) {
                return false;
            }

            $late = (int) CarbonImmutable::parse($bill->due_date)->startOfDay()->diffInDays($today->startOfDay());
            $counted = $bill->penalty_applied_on !== null
                ? (int) CarbonImmutable::parse($bill->due_date)->startOfDay()->diffInDays(CarbonImmutable::parse($bill->penalty_applied_on)->startOfDay())
                : 0;
            if ($late <= $counted || $late < 1 || $this->waitingForReview($bill)) {
                return false;
            }

            $principal = max(0.0, (float) $bill->total_amount - (float) $bill->penalty_amount - (float) $bill->paid_amount);
            $added = self::amount($batch->penalty_type, (float) $batch->penalty_value, $principal, $late - $counted, first: $counted === 0);
            $bill->penalty_applied_on = $today;

            if ($added <= 0) {
                $bill->save();

                return false;
            }

            $old = (float) $bill->total_amount;
            $bill->penalty_amount = (float) $bill->penalty_amount + $added;
            $bill->total_amount = $old + $added;
            $side = $bill->owner_payer_id !== null || $bill->payer === BillBatch::OWNER ? 'owner_amount' : 'tenant_amount';
            $bill->{$side} = (float) $bill->{$side} + $added;
            $bill->syncStatus();
            BillEvent::record($bill, BillEvent::PENALIZED, $old, (float) $bill->total_amount);

            return true;
        }, attempts: 3);
    }

    /** @param  bool  $first  جریمه‌ی ثابت و درصدی فقط همان بارِ اول */
    public static function amount(string $type, float $value, float $principal, int $days, bool $first): float
    {
        if ($principal <= 0 || $value <= 0 || $days < 1) {
            return 0.0;
        }

        return round(match ($type) {
            'fixed' => $first ? $value : 0.0,
            'percent' => $first ? $principal * $value / 100 : 0.0,
            'percent_per_day' => $principal * $value / 100 * $days,
            default => 0.0,
        });
    }

    private function waitingForReview(Bill $bill): bool
    {
        return Payment::withoutGlobalScopes()->where('bill_id', $bill->id)
            ->where('method', PaymentMethod::Receipt->value)->where('status', PaymentStatus::Pending->value)->exists();
    }
}
