<?php

namespace App\Http\Controllers\Api;

use App\Enums\PaymentStatus;
use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Http\Requests\PaymentHistoryRequest;
use App\Http\Requests\RefundPaidRequest;
use App\Http\Requests\RejectPaymentRequest;
use App\Http\Resources\PaymentResource;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\Refund;
use App\Services\Payment\PaymentService;
use App\Services\Payment\RefundLedger;
use App\Support\Jalali;
use App\Support\PrivateFiles;
use App\Support\Uploads;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class PaymentReviewController extends Controller
{
    public function __construct(protected PaymentService $payments) {}

    public function index(): JsonResponse
    {
        $complex = $this->requireComplex();

        $pending = Payment::where('status', PaymentStatus::Pending)
            ->with(['unit', 'user'])
            ->latest()
            ->get();

        $recent = Payment::whereIn('status', [PaymentStatus::Success, PaymentStatus::Rejected])
            ->with(['unit', 'user'])
            ->latest()
            ->limit(20)
            ->get();
        // قبض و فایل‌ها یک بار برای هر دو فهرست
        $pending->concat($recent)->loadMissing(['bill.batch', 'files']);

        return response()->json([
            'currency' => $complex->currencyLabel(),
            'pending' => $pending->map(fn (Payment $p) => $this->present($p))->values(),
            'recent' => $recent->map(fn (Payment $p) => $this->present($p))->values(),
            'pendingTotal' => (float) $pending->sum('amount'),
        ]);
    }

    /**
     * «تاریخچه» (۱۶/۸؛ سندِ «مدیر»، مالی ۲): همه‌ی پرداخت‌های یک ماه یا یک روزِ آن، با تاریخ و ساعت. ماه بر اساسِ زمانِ خودِ
     * پرداخت است، نه ماهِ قبض. هیچ مسیری برای پاک‌کردنشان نیست (`Payment` ِ `NeverDeleted`).
     */
    public function history(PaymentHistoryRequest $request): JsonResponse
    {
        $complex = $this->requireComplex();
        $period = $request->validated('period') ?? Jalali::currentPeriod();
        $day = $request->validated('day') !== null ? (int) $request->validated('day') : null;

        $query = Payment::query()->where('status', PaymentStatus::Success->value)->whereBetween('paid_at', Jalali::periodRange($period, $day));
        $total = (float) (clone $query)->sum('amount');
        $page = $query->with(['unit', 'user:id,name', 'allocations.bill.batch', 'bill.batch', 'files'])->orderByDesc('paid_at')->orderByDesc('id')->paginate(30);

        return response()->json([
            'periodLabel' => ($day !== null ? Jalali::digits($day).' ' : '').Jalali::periodLabel($period),
            'currency' => $complex->currencyLabel(),
            'totalAmount' => $total,
            'items' => array_map(fn (Payment $p): array => $this->present($p) + [
                'billNames' => $p->allocations->toBase()->map(fn (PaymentAllocation $a) => $a->bill?->name())->push($p->bill?->name())->filter()->unique()->values(),
                'trackingCode' => $p->tracking_code,
                'pdfUrl' => route('payments.receipt', $p),
            ], $page->items()),
            'meta' => ['currentPage' => $page->currentPage(), 'lastPage' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    /**
     * بازپرداخت‌های معوق (۲۰۲۶-۱۰-۳۱، جایگزینِ کیف): در انتظار، و چند موردِ اخیرِ انجام‌شده. مسیرِ جدا تا فهرستِ
     * پرداخت‌ها در بودجه‌ی کوئری‌اش بماند (`QueryProfileTest`).
     */
    public function refunds(): JsonResponse
    {
        $complex = $this->requireComplex();
        $rows = Refund::with(['user:id,name,phone', 'unit', 'payer:id,name'])
            ->where(fn ($q) => $q->where('status', Refund::PENDING)
                ->orWhere(fn ($paid) => $paid->where('status', Refund::PAID)->where('paid_at', '>=', now()->subDays(90))))
            ->orderBy('id')
            ->limit(300)
            ->get();
        $pending = $rows->where('status', Refund::PENDING)->values();

        return response()->json([
            'currency' => $complex->currencyLabel(),
            'refunds' => $pending->map(fn (Refund $r) => $this->presentRefund($r))->values(),
            'refundsTotal' => (float) $pending->sum('amount'),
            'refunded' => $rows->where('status', Refund::PAID)->sortByDesc('paid_at')->take(10)
                ->map(fn (Refund $r) => $this->presentRefund($r))->values(),
        ]);
    }

    /**
     * مدیر مبلغ را به کارتِ پرداخت‌کننده برگرداند (۲۰۲۶-۱۰-۳۱). سامانه پول جابه‌جا نمی‌کند؛ فقط ثبت می‌کند که
     * بدهیِ مجتمع ادا شد، با مرجعی که پرداخت‌کننده بتواند پیگیری کند. بازپرداختِ مجتمعِ دیگر اصلاً پیدا نمی‌شود
     * (`BelongsToComplex`).
     */
    public function refundPaid(RefundPaidRequest $request, Refund $refund, RefundLedger $refunds): JsonResponse
    {
        $refund = $refunds->markPaid($refund, Auth::user(), (string) $request->validated('reference'));

        return response()->json([
            'message' => 'بازپرداخت ثبت شد.',
            'refund' => $this->presentRefund($refund->load(['user:id,name,phone', 'unit', 'payer:id,name'])),
        ]);
    }

    /** @return array<string, mixed> */
    private function presentRefund(Refund $refund): array
    {
        return [
            'id' => $refund->id,
            'amount' => (float) $refund->amount,
            'reason' => $refund->reason,
            'reasonLabel' => $refund->reasonLabel(),
            'status' => $refund->status,
            'note' => $refund->note,
            'unitLabel' => $refund->unit?->label(),
            'payerName' => $refund->user !== null ? $refund->user->name : 'کاربر حذف‌شده',
            'payerPhone' => $refund->user?->phone,
            'createdAt' => $refund->created_at ? Jalali::dateTime($refund->created_at) : null,
            'paidAt' => $refund->paid_at ? Jalali::dateTime($refund->paid_at) : null,
            'paidBy' => $refund->payer?->name,
            'paidReference' => $refund->paid_reference,
        ];
    }

    /** فایل رسید روی دیسک خصوصی است و فقط از این مسیر سرو می‌شود. */
    public function receipt(Payment $payment): Response
    {
        $this->authorize('viewReceipt', $payment);

        abort_if(
            ! $payment->receipt_path || ! PrivateFiles::disk()->exists($payment->receipt_path),
            404,
        );

        // نوعِ محتوا صریح فرستاده می‌شود، نه حدسِ لحظه‌ی سرو (R19)
        return Uploads::serveDocument($payment->receipt_path, $payment->receipt_original_name);
    }

    public function approve(Payment $payment): JsonResponse
    {
        $this->authorize('review', $payment);
        $this->requirePending($payment);

        $this->payments->settle($payment, Auth::user(), 'تایید رسید توسط مدیر');

        return response()->json(['message' => 'پرداخت تایید و بدهی واحد تسویه شد.']);
    }

    public function reject(RejectPaymentRequest $request, Payment $payment): JsonResponse
    {
        $this->authorize('review', $payment);
        $this->requirePending($payment);

        $data = $request->validated();

        $this->payments->reject($payment, Auth::user(), $data['note'] ?? 'رسید نامعتبر');

        return response()->json(['message' => 'رسید پرداخت رد شد.']);
    }

    /**
     * شکلِ خروجی حالا در `PaymentResource` است.
     *
     * این متد یک پلِ کوتاه است تا فراخوانی‌های موجود دست‌نخورده بمانند؛
     * نقطه‌ی حقیقتِ ساختار یکی شد.
     */
    private function present(Payment $payment): array
    {
        return (new PaymentResource($payment))->toArray(request());
    }

    /**
     * تنها قاعده‌ی وضعیتی که چند اکشن مشترکاً دارند.
     *
     * مجوزدهی دیگر اینجا نیست (رفت به `PaymentPolicy`)؛ این فقط قاعده‌ی
     * کسب‌وکار است: رسیدی که یک بار تعیین‌تکلیف شده دوباره بررسی نمی‌شود.
     */
    private function requirePending(Payment $payment): void
    {
        if ($payment->status !== PaymentStatus::Pending) {
            // ۴۲۲ مثل قبل از بازآرایی
            throw DomainException::invalid(
                'این رسید قبلاً بررسی شده است.',
                'payment.already_reviewed',
            );
        }
    }
}
