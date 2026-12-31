<?php

namespace App\Http\Controllers\Api\System;

use App\Http\Controllers\Controller;
use App\Http\Requests\PurchaseReportRequest;
use App\Http\Requests\RefundCheckoutRequest;
use App\Models\CheckoutIntent;
use App\Models\Subscription;
use App\Services\Subscription\ComplexPurchase;
use App\Services\System\PurchaseLedger;
use App\Support\Jalali;
use App\Support\PlatformMoney;
use App\Support\PrivateFiles;
use App\Support\Uploads;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * «خریدها» از دیدِ ادمینِ کل (۱۶/۱۲) — **فقط دیدن** (مرحلهٔ ۱۲ · فاز ۲؛ تصمیمِ قطعیِ کارفرما).
 *
 * خرید و تمدید فقط آنلاین‌اند و فقط تأییدِ مستقلِ درگاه در سرور فعالشان می‌کند (`SubscriptionRenewal`، `ComplexPurchase`).
 * ردیفِ در انتظار را `payments:reconcile` با پرسیدن از خودِ درگاه روشن می‌کند، نه ادمین. تنها نوشتنِ این‌جا ثبتِ بازپرداختِ
 * خریدی است که پولش گرفته شد و مجتمعش ساخته نشد. مسیرهای قدیمیِ تأیید و رد ۴۱۰ می‌دهند (`RetiredEndpointController`).
 */
class PurchaseController extends Controller
{
    public function __construct(private readonly PurchaseLedger $ledger) {}

    /** ردیف‌ها و جمعِ یک ماه یا یک سال */
    public function index(PurchaseReportRequest $request): JsonResponse
    {
        $period = $request->period();
        $report = $this->ledger->for($request->user())->report($period, $request->filters());

        return response()->json([
            'period' => $period,
            'periodLabel' => strlen($period) === 4 ? 'سال '.Jalali::digits($period) : Jalali::periodLabel($period),
            'summary' => $report['summary'],
            'data' => $report['rows'],
            'meta' => $report['meta'],
        ]);
    }

    /** جمعِ دوازده ماهِ یک سال، سال‌های موجود، و خریدهایی که به آدم نیاز دارند */
    public function overview(PurchaseReportRequest $request): JsonResponse
    {
        $year = (int) substr($request->period(), 0, 4);
        $ledger = $this->ledger->for($request->user());
        $months = $ledger->months($year);

        return response()->json([
            'year' => $year,
            'years' => $ledger->years(),
            'currentPeriod' => Jalali::currentPeriod(),
            'months' => $months,
            'count' => array_sum(array_column($months, 'count')),
            'totalLabel' => PlatformMoney::label(array_sum(array_column($months, 'total'))),
            'kinds' => self::options(PurchaseLedger::KINDS),
            'states' => self::options(PurchaseLedger::STATES),
            'attention' => $ledger->attention(),
        ]);
    }

    /**
     * ثبتِ بازپرداختِ «پرداخت شد ولی مجتمع ساخته نشد» — پس از برگرداندنِ پول در بانک (۱۲/۲). فقط ثبت است: هیچ چیزی
     * فعال یا ساخته نمی‌شود و پس از آن همان پرداخت هرگز مجتمع نمی‌شود. با تأییدِ تازه‌ی رمز.
     */
    public function refund(RefundCheckoutRequest $request, CheckoutIntent $intent, ComplexPurchase $purchase): JsonResponse
    {
        $done = $purchase->refund($intent, $request->user(), $request->validated('reference'));

        return response()->json(['message' => 'بازپرداخت ثبت شد.', 'status' => $done->status]);
    }

    /** رسیدِ اشتراک‌های پیش از ۱۲/۲ (سابقه) روی دیسکِ خصوصی است و فقط از این مسیر سرو می‌شود. */
    public function receipt(Subscription $subscription): StreamedResponse
    {
        abort_if(! $subscription->receipt_path || ! PrivateFiles::disk()->exists($subscription->receipt_path), 404);

        // نوعِ محتوا صریح فرستاده می‌شود، نه حدسِ لحظه‌ی سرو (R19)
        return Uploads::serve($subscription->receipt_path);
    }

    /**
     * @param  array<string, string>  $labels
     * @return list<array{value: string, label: string}>
     */
    private static function options(array $labels): array
    {
        return array_map(fn (string $value, string $label) => ['value' => $value, 'label' => $label], array_keys($labels), $labels);
    }
}
