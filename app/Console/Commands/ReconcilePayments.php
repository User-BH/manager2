<?php

namespace App\Console\Commands;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\AdOrder;
use App\Models\CheckoutIntent;
use App\Models\Payment;
use App\Models\Subscription;
use App\Services\Operations\AdReservations;
use App\Services\Payment\GatewayManager;
use App\Services\Payment\GatewayUnreachable;
use App\Services\Payment\PaymentService;
use App\Services\Payment\Reverifiable;
use App\Services\Payment\TrackingCodes;
use App\Services\Subscription\ComplexPurchase;
use App\Services\Subscription\SubscriptionGatewayManager;
use App\Services\Subscription\SubscriptionRenewal;
use Illuminate\Console\Command;

/**
 * بازبینیِ دوره‌ایِ خرید و تمدیدِ اشتراک (مرحلهٔ ۱۲ · فاز ۲؛ بندِ ۵ ِ تصمیمِ قطعیِ کارفرما).
 *
 * «پرداخت موفق بود ولی ثبت نشد» نباید کاربر را به پرداختِ دوباره بکشاند یا وضعیتِ مالی را نامعلوم بگذارد. این دستور:
 *
 * ۱. تمدید و قصدِ خریدی که مرجعِ درگاه گرفته ولی بیش از `--after` دقیقه `pending` مانده (بازگشتِ مرورگر نرسید یا
 *    درگاه آن لحظه پاسخ نداد) را از **خودِ درگاه** دوباره می‌پرسد (`Reverifiable`): پرداخت‌شده ← از همان مسیرِ
 *    قفل‌دارِ بازگشت کامل می‌شود؛ قطعاً پرداخت‌نشده ← ناموفق؛ هنوز نامعلوم ← دست نمی‌خورد.
 * ۲. قصدِ `paid` (پول گرفته شد، مجتمع نشد) را اگر حساب دوباره واجدِ شرایط است کامل می‌کند؛ وگرنه برای ثبتِ
 *    بازپرداخت در پنلِ ادمینِ کل می‌ماند.
 *
 * ۳. پرداختِ اینترنتیِ **قبض** با تسهیمِ سامان (۲۰۲۶-۱۰-۳۱) را هم همین‌طور: `RefNum` ِ نگه‌داشته‌ی بازگشت دوباره
 *    تأیید می‌شود؛ بی آن، پس از ۳۰ دقیقه قطعاً بی‌پول است (سامان تراکنشِ تأییدنشده را برمی‌گرداند). تسویه از همان
 *    `PaymentService::completeOnline` ِ بازگشتِ بانک.
 *
 * هر دو از همان `SubscriptionRenewal::complete` و `ComplexPurchase::complete` می‌گذرند که بازگشتِ بانک — زیرِ قفلِ
 * کدِ رهگیری و ردیف، فقط `pending` جلو می‌رود — پس همزمانیِ این دستور با بازگشتِ دیرِ کاربر هیچ چیزی را دو بار
 * نمی‌سازد. درگاهی که دوباره‌پرسیدن ندارد (ملت) فقط شمرده و در `payments:stale` گزارش می‌شود.
 */
class ReconcilePayments extends Command
{
    protected $signature = 'payments:reconcile
                            {--after=15 : فقط پرداخت‌هایی که از این تعداد دقیقه قدیمی‌ترند (فرصت بازگشت خود کاربر)}
                            {--days=7 : پنجره‌ی بازبینی؛ قدیمی‌ترها فقط در payments:stale}';

    protected $description = 'تعیین تکلیف خرید و تمدید اشتراک و پرداخت قبض نامعلوم با پرسیدن از خود درگاه';

    public function handle(
        SubscriptionGatewayManager $gateways,
        SubscriptionRenewal $renewal,
        ComplexPurchase $purchase,
        GatewayManager $billGateways,
        PaymentService $payments,
        AdReservations $ads,
    ): int {
        $before = now()->subMinutes(max(1, (int) $this->option('after')));
        $since = now()->subDays(max(1, (int) $this->option('days')));
        $tally = ['completed' => 0, 'failed' => 0, 'undecided' => 0, 'unsupported' => 0, 'fulfilled' => 0];

        $driver = $gateways->isEnabled() ? $gateways->driver() : null;

        $renewals = Subscription::where('method', 'online')->where('status', 'pending')
            ->whereNotNull('ref_id')->whereBetween('created_at', [$since, $before])->orderBy('id')->get();
        foreach ($renewals as $subscription) {
            $tally[$this->settle($driver, $subscription,
                // افزایشِ واحد (۱۶/۳) پس از پرداخت `applied` است، نه `active`؛ `paid` = پول گرفته شد، بررسی با آدم (`payments:stale`)
                fn (string $tracking) => in_array($renewal->complete($subscription, $tracking)->status, ['active', 'applied', 'paid'], true),
                fn () => $renewal->fail($subscription, 'بازبینی: درگاه پرداختی ثبت نکرده است'))]++;
        }

        $intents = CheckoutIntent::where('status', CheckoutIntent::PENDING)
            ->whereNotNull('authority')->whereBetween('created_at', [$since, $before])->orderBy('id')->get();
        foreach ($intents as $intent) {
            $tally[$this->settle($driver, $intent,
                fn (string $tracking) => TrackingCodes::exclusively($tracking, fn () => $purchase->complete($intent, $tracking))->status !== CheckoutIntent::FAILED,
                fn () => $purchase->fail($intent, 'بازبینی: درگاه پرداختی ثبت نکرده است'))]++;
        }

        $bills = Payment::withoutGlobalScopes()->with('complex')->where('method', PaymentMethod::Online)
            ->where('status', PaymentStatus::Pending)->where('gateway', 'saman')->whereNotNull('ref_id')
            ->whereBetween('created_at', [$since, $before])->orderBy('id')->get();
        foreach ($bills as $payment) {
            try {
                $driver = $billGateways->forPayment($payment);
            } catch (\RuntimeException) {
                // ترمینالِ تسهیم از محیط برداشته شده: نمی‌شود پرسید؛ `payments:stale` نشانش می‌دهد
                $tally['unsupported']++;

                continue;
            }

            $tally[$this->settle($driver, $payment,
                fn (string $tracking) => $payments->completeOnline($payment, $tracking) !== 'replayed',
                fn () => $payments->failOnline($payment))]++;
        }

        // خریدِ جای تبلیغ («جزئیات ۴»، بندِ ۱۰): همان ترمینالِ تسهیمِ قبض و همان قاعده
        $adOrders = AdOrder::withoutGlobalScopes()->with('complex')->where('method', AdOrder::ONLINE)->where('status', AdOrder::PENDING)
            ->where('gateway', 'saman')->whereNotNull('ref_id')->whereBetween('created_at', [$since, $before])->orderBy('id')->get();
        foreach ($adOrders as $order) {
            try {
                $driver = $billGateways->forPayment($order);
            } catch (\RuntimeException) {
                $tally['unsupported']++;

                continue;
            }

            $tally[$this->settle($driver, $order,
                fn (string $tracking) => $ads->completeOnline($order, $tracking) !== 'replayed',
                fn () => $ads->failOnline($order))]++;
        }

        foreach (CheckoutIntent::where('status', CheckoutIntent::PAID)->orderBy('id')->get() as $paid) {
            if ($purchase->retryPaid($paid)->status === CheckoutIntent::COMPLETED) {
                $tally['fulfilled']++;
            }
        }

        $this->line(sprintf(
            'کامل: %d · ناموفق: %d · هنوز نامعلوم: %d · بدون امکان بازپرسی: %d · پرداخت‌شده‌ی تکمیل‌شده: %d',
            $tally['completed'], $tally['failed'], $tally['undecided'], $tally['unsupported'], $tally['fulfilled'],
        ));

        return self::SUCCESS;
    }

    /**
     * @param  callable(string): bool  $complete
     * @param  callable(): mixed  $fail
     */
    private function settle(?object $driver, Subscription|CheckoutIntent|Payment|AdOrder $order, callable $complete, callable $fail): string
    {
        if (! $driver instanceof Reverifiable) {
            return 'unsupported';
        }

        try {
            $tracking = $driver->reverify($order);
        } catch (GatewayUnreachable) {
            return 'undecided';
        }

        if ($tracking === null) {
            $fail();

            return 'failed';
        }

        return $complete($tracking) ? 'completed' : 'failed';
    }
}
