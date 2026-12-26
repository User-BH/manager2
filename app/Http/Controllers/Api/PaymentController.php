<?php

namespace App\Http\Controllers\Api;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Http\Controllers\GatewayController;
use App\Http\Requests\UploadPaymentReceiptRequest;
use App\Models\Bill;
use App\Models\Payment;
use App\Models\PaymentFile;
use App\Services\Payment\GatewayManager;
use App\Services\Payment\PaymentNotices;
use App\Support\Jalali;
use App\Support\PrivateFiles;
use App\Support\Uploads;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * صفحه‌ی پرداخت یک قبض.
 *
 * شروع پرداخت آنلاین اینجا نیست: آن باید مرورگر را به سایت بانک ببرد، پس
 * یک فرم معمولی به روت وب می‌فرستد (routes/web.php). اینجا فقط اطلاعات
 * صفحه و آپلود رسید است.
 */
class PaymentController extends Controller
{
    public function __construct(protected GatewayManager $gateways) {}

    public function show(Bill $bill): JsonResponse
    {
        $this->authorizeBill($bill);
        $bill->load('unit');

        return response()->json([
            'bill' => [
                'id' => $bill->id,
                'name' => $bill->name(),
                'unitLabel' => $bill->unit?->label() ?? '—',
                'periodLabel' => Jalali::periodLabel($bill->period),
                'totalAmount' => (float) $bill->total_amount,
                'paidAmount' => (float) $bill->paid_amount,
                'remaining' => (float) $bill->remaining(),
                // سهمِ همین شخص و مانده‌اش (۱۴/۲؛ سندِ مدیر ۱۱.۸) — مبلغِ پرداخت و سقفِ رسید از این
                'yourShare' => $bill->shareOf(Auth::user()),
                'yourDue' => $bill->dueFor(Auth::user()),
                'responsibleLabel' => $bill->responsibleLabel(),
                'statusLabel' => $bill->status->label(),
                'dueDate' => $bill->due_date ? Jalali::date($bill->due_date) : null,
            ],
            'currency' => $bill->complex?->currencyLabel() ?? 'تومان',
            'onlineEnabled' => $this->gateways->isOnlineEnabled($bill->complex),

            /*
             * کارتِ مقصدِ کارت‌به‌کارت (R22). تا پیش از این، ساکنِ مجتمعی که
             * درگاه نداشت دکمه‌ی «آپلود رسید» را می‌دید ولی هیچ‌جا نمی‌گفت
             * پول را کجا بفرستد.
             */
            'card' => array_filter([
                'number' => $bill->complex?->settings['card_number'] ?? null,
                'holder' => $bill->complex?->settings['card_holder'] ?? null,
                'bank' => $bill->complex?->settings['card_bank'] ?? null,
            ]) ?: null,

            // ⚠️ منسوخ (۲۰۲۶-۱۰-۳۱): کیف پول برداشته شد. برای کلاینتِ کش‌شده می‌ماند (`ResponseShapeTest`)، همیشه صفر
            'walletBalance' => 0.0,
            // فرم پرداخت آنلاین باید به این مسیر POST شود تا مرورگر به درگاه برود
            'onlineAction' => route('payments.online', $bill),
        ]);
    }

    public function uploadReceipt(UploadPaymentReceiptRequest $request, Bill $bill, PaymentNotices $notices): JsonResponse
    {
        $this->authorizeBill($bill);

        /*
         * سقف مبلغ: کمی بیشتر از مانده‌ی قبض اجازه داده می‌شود (برای سرراست
         * کردن مبلغ یا کارمزد)، ولی نه هر عددی. پیش از این هیچ سقفی نبود و
         * ساکن می‌توانست رسیدی با مبلغ نجومی ثبت کند که تاییدِ سهویِ آن،
         * مانده‌ی واحد را منفی و اعتبار ساختگی ایجاد می‌کرد.
         */
        if ($bill->dueFor($request->user()) <= 0) {
            throw DomainException::invalid(GatewayController::noShareMessage($bill), 'payment.no_share');
        }

        $data = $request->validated();

        /*
         * دیسک local خصوصی است؛ فایل فقط از مسیر کنترل‌شده‌ی بررسی پرداخت‌ها
         * سرو می‌شود، نه مستقیم از public.
         *
         * `keepIf` فایل را فقط وقتی نگه می‌دارد که تراکنش موفق شود (R19).
         * پیش از این، ارسالِ دوباره برای یک قبض ۴۲۲ می‌گرفت ولی فایلِ ۴
         * مگابایتی‌اش برای همیشه روی دیسک می‌ماند بی‌آنکه هیچ ردیفی به آن
         * اشاره کند — و با سقفِ ۲۰ آپلود در ساعت، ساعتی ۸۰ مگابایت زباله.
         */
        $payment = Uploads::keepAll(
            $request->receipts(),
            'receipts/'.$bill->complex_id,
            function (array $files) use ($bill, $data): Payment {
                /*
                 * بررسیِ «رسیدِ در انتظار» و ساختِ رسید باید **اتمیک** باشند.
                 *
                 * پیش از این، `exists()` بیرونِ تراکنش صدا زده می‌شد: دو ارسالِ
                 * هم‌زمان (دوبار زدنِ دکمه، یا یک درخواستِ تکرارشده) هر دو
                 * «رسیدی در انتظار نیست» می‌دیدند و هر دو رسید می‌ساختند —
                 * الگوی کلاسیکِ «بررسی کن، بعد عمل کن».
                 *
                 * با قفلِ ردیفِ قبض، دو درخواست پشتِ سرِ هم می‌شوند و دومی
                 * رسیدِ اولی را می‌بیند. قفل روی خودِ قبض است و نه پرداخت‌ها،
                 * چون قبض ردیفی است که قطعاً وجود دارد؛ روی چیزی که هنوز ساخته
                 * نشده نمی‌شود قفل گرفت.
                 */
                return DB::transaction(function () use ($bill, $data, $files): Payment {
                    Bill::withoutGlobalScopes()->lockForUpdate()->find($bill->id);

                    $alreadyPending = Payment::where('bill_id', $bill->id)
                        ->where('status', PaymentStatus::Pending)
                        ->where('method', PaymentMethod::Receipt)
                        ->exists();

                    if ($alreadyPending) {
                        throw DomainException::invalid(
                            'برای این قبض یک رسید در انتظار بررسی دارید.',
                            'payment.pending_exists',
                        );
                    }

                    $payment = Payment::create([
                        'complex_id' => $bill->complex_id,
                        'unit_id' => $bill->unit_id,
                        'bill_id' => $bill->id,
                        'user_id' => Auth::id(),
                        'amount' => $data['amount'],
                        'method' => PaymentMethod::Receipt,
                        'status' => PaymentStatus::Pending,
                        'period' => $bill->period,
                        'receipt_path' => $files[0]['path'],
                        'receipt_original_name' => $files[0]['name'],
                        'receipt_paid_on' => $data['paid_on'] ?? now(),
                        'description' => $data['description'] ?? null,
                    ]);
                    foreach (array_slice($files, 1) as $file) {
                        (new PaymentFile)->forceFill(['complex_id' => $bill->complex_id, 'payment_id' => $payment->id, ...$file])->save();
                    }

                    return $payment;
                }, attempts: 3);
            },
        );
        // قبض باز می‌ماند تا مدیر تأیید کند؛ خبرش همین حالا به او می‌رسد («جزئیات ۲»، بندهای ۱۵ و ۱۶)
        $notices->arrived($payment);

        return response()->json([
            'message' => 'رسید پرداخت ثبت شد و در انتظار تایید مدیر است.',
        ], 201);
    }

    /** فایلِ دوم تا پنجمِ رسید، برای فرستنده و مدیرِ همان مجتمع */
    public function file(PaymentFile $paymentFile): Response
    {
        $this->authorize('viewReceipt', Payment::query()->findOrFail($paymentFile->payment_id));
        abort_unless(PrivateFiles::disk()->exists($paymentFile->path), 404);

        return Uploads::serveDocument($paymentFile->path, $paymentFile->name);
    }

    private function authorizeBill(Bill $bill): void
    {
        $this->authorize('pay', $bill);
    }
}
