<?php

namespace App\Http\Controllers\Api;

use App\Enums\BillStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\BillResource;
use App\Models\Bill;
use App\Models\BillFile;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\Refund;
use App\Services\Finance\ResidentDebt;
use App\Services\Payment\GatewayManager;
use App\Support\Jalali;
use App\Support\PrivateFiles;
use App\Support\Uploads;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * «صورت‌حساب‌های من» (۱۶/۸؛ سندِ «واحد»، مالی ۱): قبض‌های باز برای پرداختِ یکی، چند یا همه، و تاریخچه‌ی کاملِ قبض‌ها و
 * پرداخت‌های هر ماه با تاریخ و ساعت. فقط قبض‌هایی که پرداختشان با خودِ اوست (`Bill::billedTo`).
 */
class MyBillController extends Controller
{
    public function index(Request $request, ResidentDebt $debt, GatewayManager $gateways): JsonResponse
    {
        $user = Auth::user();
        $open = $request->query('state') === 'open';
        $period = $this->period($request);

        $bills = Bill::query()->billedTo($user)
            ->when($open, fn ($q) => $q->whereIn('bills.status', [BillStatus::Unpaid->value, BillStatus::Partial->value, BillStatus::Pending->value]))
            ->when($period, fn ($q) => $q->where('bills.period', $period))
            ->with(['unit', 'batch'])
            // باز: نزدیک‌ترین مهلت اول؛ تاریخچه: تازه‌ترین ماه اول
            ->when($open, fn ($q) => $q->orderBy('due_date')->orderBy('id'), fn ($q) => $q->orderByDesc('period')->orderByDesc('id'))
            ->paginate($open ? 50 : 15);

        /** @var list<Bill> $rows */
        $rows = $bills->items();
        $waiting = Payment::query()->whereIn('bill_id', array_map(fn (Bill $b) => $b->id, $rows))
            ->where('status', PaymentStatus::Pending->value)->whereNotNull('receipt_path')->pluck('bill_id')->flip();
        $complex = $user->complex;

        return response()->json([
            'data' => array_map(fn (Bill $b): array => $this->present($b) + ['receiptWaiting' => $waiting->has($b->id)], $rows),
            'meta' => [
                'currentPage' => $bills->currentPage(),
                'lastPage' => $bills->lastPage(),
                'total' => $bills->total(),
            ],
            'currency' => $complex?->currencyLabel() ?? 'تومان',
            // بدهیِ دوره‌های خودش، همان قبض‌های بالا — نه مانده‌ی کلِ واحد با ساکنِ قبلی (۱۰/۱۳)
            'totalDebt' => $debt->total($user),
            'onlineEnabled' => $complex !== null && $gateways->isOnlineEnabled($complex),
            /*
             * مبلغی که مجتمع باید به خودِ او برگرداند (۲۰۲۶-۱۰-۳۱، جایگزینِ کیف): مازادِ پرداخت یا کاهشِ قبضِ
             * پرداخت‌شده. فقط طلبِ خودش، در همین مجتمع.
             */
            'refundsOwed' => Refund::where('user_id', $user->id)->where('status', Refund::PENDING)->oldest()->get()
                ->map(fn (Refund $r) => [
                    'id' => $r->id,
                    'amount' => (float) $r->amount,
                    'reasonLabel' => $r->reasonLabel(),
                    'createdAt' => $r->created_at ? Jalali::date($r->created_at) : null,
                ])->values(),
        ]);
    }

    /** تاریخچه‌ی پرداخت‌های خودش — هر وضعیت، با تاریخ و ساعت؛ هیچ مسیری برای پاک‌کردنش نیست */
    public function payments(Request $request): JsonResponse
    {
        $user = Auth::user();
        $period = $this->period($request);
        $page = Payment::query()->where('user_id', $user->id)
            // پرداختِ اینترنتیِ رهاشده پرداخت نیست؛ ناموفق می‌ماند تا کاربر بداند چه شد
            ->whereNot(fn ($q) => $q->where('method', PaymentMethod::Online->value)->where('status', PaymentStatus::Pending->value))
            ->when($period, fn ($q) => $q->whereBetween('created_at', Jalali::periodRange($period)))
            ->with(['allocations.bill.batch', 'bill.batch', 'unit', 'files'])
            ->orderByDesc('id')->paginate(20);

        return response()->json([
            'items' => array_map(function (Payment $p): array {
                $names = $p->allocations->toBase()->map(fn (PaymentAllocation $a) => $a->bill?->name())->filter()->unique();

                return [
                    'id' => $p->id,
                    'amount' => (float) $p->amount,
                    'billNames' => ($names->isNotEmpty() ? $names : collect([$p->bill?->name()])->filter())->values(),
                    'unitLabel' => $p->unit ? 'واحد '.$p->unit->unit_number : null,
                    'methodLabel' => $p->method?->label(),
                    'status' => $p->status->value,
                    'statusLabel' => $p->status->label(),
                    'at' => Jalali::dateTime($p->paid_at ?? $p->created_at),
                    'trackingCode' => $p->tracking_code,
                    'reviewNote' => $p->status === PaymentStatus::Rejected ? $p->review_note : null,
                    'receiptUrl' => filled($p->receipt_path) ? '/api/v1/my-payments/'.$p->id.'/receipt' : null,
                    'receiptFiles' => $p->receiptFiles('/api/v1/my-payments/'.$p->id.'/receipt'),
                    'pdfUrl' => $p->status === PaymentStatus::Success ? route('payments.receipt', $p) : null,
                ];
            }, $page->items()),
            'meta' => ['currentPage' => $page->currentPage(), 'lastPage' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    /** رسیدی که خودش فرستاده */
    public function receipt(Payment $payment): Response
    {
        $this->authorize('viewReceipt', $payment);
        abort_if(! $payment->receipt_path || ! PrivateFiles::disk()->exists($payment->receipt_path), 404);

        return Uploads::serveDocument($payment->receipt_path, $payment->receipt_original_name);
    }

    public function show(Bill $bill): JsonResponse
    {
        $this->authorize('view', $bill);
        $bill->load('unit', 'payments', 'batch.files');

        return response()->json([
            'bill' => $this->present($bill) + [
                'yourDue' => $bill->dueFor(Auth::user()),
                'responsibleLabel' => $bill->responsibleLabel(),
                'penaltyLabel' => $bill->batch?->penaltyLabel($bill->complex?->currencyLabel() ?? 'تومان'),
                'splitLabel' => $bill->batch?->split_method->label(),
                'files' => $bill->batch !== null
                    ? $bill->batch->files->map(fn (BillFile $f) => ['id' => $f->id, 'name' => $f->name, 'url' => '/api/v1/bill-files/'.$f->id])->values()
                    : [],
                // مبنای محاسبه‌ی سهم (`BillIssuer`): برچسب، دسته و مبلغ
                'breakdown' => collect($bill->breakdown ?? [])->map(fn ($row) => [
                    'label' => $row['label'] ?? '—',
                    'amount' => (float) ($row['amount'] ?? 0),
                    'categoryLabel' => match ($row['category'] ?? null) {
                        'owner' => 'مالکانه',
                        'tenant' => 'مستاجرانه',
                        default => null,
                    },
                ])->values(),
                // پرداختِ مالک یا مستأجرِ دیگرِ همین واحد به این شخص مربوط نیست
                'payments' => $bill->payments->where('user_id', Auth::id())->map(fn ($p) => [
                    'id' => $p->id,
                    'amount' => (float) $p->amount,
                    'method' => $p->method?->label(),
                    'status' => $p->status->value,
                    'statusLabel' => $p->status->label(),
                    'paidAt' => $p->paid_at ? Jalali::dateTime($p->paid_at) : null,
                ])->values(),
            ],
        ]);
    }

    /** نقطه‌ی حقیقتِ ساختار `BillResource` است */
    private function present(Bill $bill): array
    {
        return (new BillResource($bill))->toArray(request());
    }

    private function period(Request $request): ?string
    {
        $period = (string) $request->query('period', '');

        return preg_match('/^1[34]\d{2}-(0[1-9]|1[0-2])$/', $period) === 1 ? $period : null;
    }
}
