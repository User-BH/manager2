<?php

namespace App\Services\Charge;

use App\Enums\BillStatus;
use App\Models\Bill;
use App\Models\BillEvent;
use App\Models\Complex;
use App\Models\Discount;
use App\Models\Unit;
use App\Services\Payment\RefundLedger;
use App\Support\Jalali;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Orchestrates a monthly charge run for one complex and period:
 *   standing charge rules + distributable expenses  ->  per-unit bills.
 * Idempotent per (unit, period): re-running updates existing unpaid bills.
 */
class BillGenerator
{
    public function __construct(
        protected ChargeCalculator $calculator,
        protected PenaltyCalculator $penalty,
    ) {}

    /**
     * مازادهایی که هنگامِ کاهشِ مبلغِ قبض پیدا می‌شوند.
     *
     * @var array<int, array{unit_id: int, bill_id: int, amount: float, period: string}>
     */
    private array $surpluses = [];

    /**
     * @param  array<int,float>  $discounts  map of unit_id => discount amount
     * @return array{bills:int,total:float}
     */
    public function generate(Complex $complex, string $period, array $discounts = []): array
    {
        $units = $complex->units()->where('is_active', true)->get();

        // Merge any per-unit discounts/exemptions defined for this period.
        if (empty($discounts)) {
            $discounts = Discount::withoutGlobalScopes()
                ->where('complex_id', $complex->id)
                ->where('period', $period)
                ->pluck('amount', 'unit_id')
                ->map(fn ($v) => (float) $v)
                ->all();
        }

        // Build the component list: standing rules first, then period expenses.
        $components = [];
        foreach ($complex->chargeRules()->where('is_active', true)->orderBy('sort_order')->get() as $rule) {
            $components[] = ChargeComponent::fromRule($rule);
        }
        foreach ($complex->expenses()->where('period', $period)->where('is_distributed', true)->whereNotNull('split_method')->get() as $expense) {
            $components[] = ChargeComponent::fromExpense($expense);
        }

        $breakdownByUnit = $this->calculator->calculate($units, $components);

        $dueDate = Jalali::dueDate($period, (int) $complex->charge_due_day);
        $count = 0;
        $grandTotal = 0.0;

        // مسئولِ پرداختِ هر واحد هنگامِ همین صدور (۱۴/۲؛ سندِ مدیر ۱۱.۸): مالکِ بیشترین سهم و مستأجرِ فعلی
        $payers = $this->payersOf($units->pluck('id')->all());

        DB::transaction(function () use ($units, $complex, $period, $breakdownByUnit, $discounts, $dueDate, $payers, &$count, &$grandTotal) {
            foreach ($units as $unit) {
                $calc = $breakdownByUnit[$unit->id] ?? ['owner' => 0, 'tenant' => 0, 'base' => 0, 'items' => []];
                [$ownerPayer, $tenantPayer] = $payers[$unit->id] ?? [null, null];

                $discount = (float) ($discounts[$unit->id] ?? 0);
                $penaltyItems = $this->penaltyItems($unit->id, $complex, $period, $dueDate, $ownerPayer, $tenantPayer);
                $penalty = round(array_sum(array_column($penaltyItems, 'amount')), 2);

                $base = (float) $calc['base'];
                $total = max(0, $base + $penalty - $discount);

                $items = [...$calc['items'], ...$penaltyItems];
                if ($discount > 0) {
                    $items[] = ['label' => 'تخفیف', 'category' => 'tenant', 'amount' => -$discount];
                }

                $bill = Bill::withoutGlobalScopes()->firstOrNew([
                    'unit_id' => $unit->id,
                    'period' => $period,
                ]);

                // Never overwrite a settled — or voided (۱۴/۲) — bill on re-run.
                if ($bill->exists && in_array($bill->status, [BillStatus::Paid, BillStatus::Void], true)) {
                    continue;
                }

                $previousTotal = $bill->exists ? (float) $bill->total_amount : null;
                // صدورِ دوباره‌ی قبضِ موجود مسئولِ تاریخی‌اش را نگه می‌دارد؛ فقط قبضِ تازه از سکونتِ امروز
                if (! $bill->exists) {
                    $bill->owner_payer_id = $ownerPayer;
                    $bill->tenant_payer_id = $tenantPayer;
                }

                $bill->complex_id = $complex->id;
                $bill->owner_amount = (float) $calc['owner'];
                $bill->tenant_amount = (float) $calc['tenant'];
                $bill->base_amount = $base;
                $bill->penalty_amount = $penalty;
                $bill->discount_amount = $discount;
                $bill->total_amount = $total;
                $bill->due_date = $dueDate;
                $bill->issued_at = now();
                $bill->breakdown = $items;
                /*
                 * ⚠️ قبض هرگز نباید به مبلغی کمتر از آنچه پرداخت شده برود.
                 *
                 * ─── نقصی که با تلاش برای افزودنِ قید پیدا شد (R52) ──────────
                 * می‌خواستیم قیدِ `paid_amount <= total_amount` را به دیتابیس
                 * اضافه کنیم. سنجش نشان داد همین جریان نقضش می‌کند: قبضِ
                 * ۱۵۰٬۰۰۰ که ۱۰۰٬۰۰۰ آن پرداخت شده بود، پس از تولیدِ دوباره
                 * `total = 0` گرفت در حالی که `paid = 100000` ماند.
                 *
                 * یعنی ساکن صد هزار تومان بیشتر از بدهی‌اش پرداخت کرده بود و
                 * سامانه نه آن را جایی ثبت می‌کرد نه به او برمی‌گرداند —
                 * **همان دسته‌ی گم‌شدنِ پول که در R51 رفع شد**، از راهی دیگر.
                 *
                 * حالا مابه‌التفاوت به کیفِ پول اعتبار داده می‌شود و
                 * `paid_amount` روی مبلغِ تازه می‌نشیند، پس قبض تسویه‌شده
                 * می‌ماند و هیچ ریالی گم نمی‌شود.
                 */
                $alreadyPaid = (float) $bill->paid_amount;

                if ($alreadyPaid > $total) {
                    $this->surpluses[] = [
                        'bill_id' => $bill->id,
                        'unit_id' => $unit->id,
                        'amount' => round($alreadyPaid - $total, 2),
                        'period' => $period,
                    ];

                    $bill->paid_amount = $total;
                }

                $bill->save();
                $bill->syncStatus();

                // تاریخچه‌ی تغییرات (۱۴/۲؛ سندِ مدیر ۱۱.۱۱): صدور، و هر تغییرِ مبلغ در صدورِ دوباره — نه بازنویسیِ بی‌ردپا
                if ($previousTotal === null || abs($previousTotal - $total) >= 0.01) {
                    BillEvent::record($bill, $previousTotal === null ? BillEvent::ISSUED : BillEvent::REISSUED, $previousTotal, $total);
                }

                $count++;
                $grandTotal += $total;
            }
        });

        $this->creditSurpluses();

        return ['bills' => $count, 'total' => $grandTotal];
    }

    /**
     * مازادِ ناشی از کاهشِ مبلغِ قبضِ پرداخت‌شده را بازپرداختِ معوقِ پرداخت‌کنندگان ثبت می‌کند (۲۰۲۶-۱۰-۳۱،
     * جایگزینِ کیف پول): مدیر به کارتِ آن‌ها برمی‌گرداند.
     *
     * ⚠️ عمداً **پس از** تراکنشِ تولید، تا این تراکنشِ سنگین (ده‌ها ردیفِ قبض) کوتاه بماند — همان الگوی
     * `PaymentService`.
     */
    private function creditSurpluses(): void
    {
        $surpluses = $this->surpluses;
        $this->surpluses = [];

        foreach ($surpluses as $surplus) {
            $bill = Bill::withoutGlobalScopes()->find($surplus['bill_id']);

            if (! $bill) {
                continue;
            }

            // به کسانی که این قبض را پرداختند، نه ساکنِ امروزِ واحد — شاید همان کس نباشد
            app(RefundLedger::class)->oweBillReduction(
                $bill,
                $surplus['amount'],
                'مازادِ کاهشِ قبضِ دوره‌ی '.$surplus['period'],
            );
        }
    }

    /**
     * مسئولانِ پرداختِ هر واحد در لحظه‌ی صدور: مالکِ فعلیِ بیشترین سهم و مستأجرِ فعلی.
     *
     * @param  list<int>  $unitIds
     * @return array<int, array{0: int|null, 1: int|null}>
     */
    private function payersOf(array $unitIds): array
    {
        $rows = DB::table('unit_user')->whereIn('unit_id', $unitIds)->where('is_current', true)
            ->orderByDesc('share_percent')->orderBy('id')->get(['unit_id', 'user_id', 'relation'])->groupBy('unit_id');

        $payers = [];
        foreach ($unitIds as $id) {
            $current = $rows[$id] ?? collect();
            $payers[$id] = [$current->firstWhere('relation', 'owner')?->user_id, $current->firstWhere('relation', 'tenant')?->user_id];
        }

        return $payers;
    }

    /**
     * جریمه‌ی دیرکرد (۱۴/۲؛ سندِ مدیر ۱۶ — بازسنجی):
     *
     *   ① **انتسابِ تاریخی:** فقط قبض‌های عقب‌افتاده‌ای که همین مسئولانِ پرداخت را دارند. بدهیِ ساکنِ قبلی (یا مالکِ
     *      قبلی) هرگز جریمه‌ای روی قبضِ ساکنِ تازه نمی‌سازد؛ همان‌جا بدهیِ خودش می‌ماند.
     *   ② **یک بار:** هر قلمِ جریمه قبضِ مبدأش را دارد (`source_bill_id`) و هر صدور فقط **افزایشِ** جریمه‌ی تجمعیِ آن
     *      قبض را نسبت به آنچه در قبض‌های دیگرِ همین واحد گرفته شده می‌گیرد. پیش از این همان قبضِ عقب‌افتاده هر ماه از نو
     *      کامل جریمه می‌شد. صدورِ دوباره‌ی همین دوره همان عدد را می‌دهد (قلم‌های خودش شمرده نمی‌شوند).
     *
     * @return list<array{label: string, category: string, amount: float, source_bill_id: int}>
     */
    protected function penaltyItems(int $unitId, Complex $complex, string $period, Carbon $asOf, ?int $ownerPayer, ?int $tenantPayer): array
    {
        if (! $complex->penalty_enabled) {
            return [];
        }

        $others = Bill::withoutGlobalScopes()->where('unit_id', $unitId)->where('period', '!=', $period)->get();

        /** @var array<int, float> $charged قبضِ مبدأ ← جریمه‌ای که پیش‌تر برایش گرفته شده */
        $charged = [];
        foreach ($others as $bill) {
            foreach ($bill->breakdown ?? [] as $item) {
                if (isset($item['source_bill_id'])) {
                    $source = (int) $item['source_bill_id'];
                    $charged[$source] = ($charged[$source] ?? 0.0) + (float) ($item['amount'] ?? 0);
                }
            }
        }

        $items = [];
        $overdue = $others->filter(fn (Bill $bill) => in_array($bill->status, [BillStatus::Unpaid, BillStatus::Partial], true)
            && $bill->due_date !== null && $bill->due_date->lt($asOf)
            && $bill->owner_payer_id === $ownerPayer && $bill->tenant_payer_id === $tenantPayer);

        foreach ($overdue as $bill) {
            $cumulative = $this->penalty->compute($bill->remaining(), (int) $bill->due_date->diffInDays($asOf), $complex);
            $delta = round($cumulative - ($charged[$bill->id] ?? 0), 2);

            if ($delta > 0) {
                $items[] = [
                    'label' => 'جریمه دیرکرد قبض '.Jalali::periodLabel($bill->period),
                    'category' => 'tenant',
                    'amount' => $delta,
                    'source_bill_id' => $bill->id,
                ];
            }
        }

        return $items;
    }
}
