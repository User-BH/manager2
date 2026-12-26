<?php

namespace App\Http\Controllers\Api;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\VoidBillRequest;
use App\Models\Bill;
use App\Models\BillEvent;
use App\Models\Payment;
use App\Models\User;
use App\Services\Charge\BillIssuer;
use App\Support\Jalali;
use App\Support\Uploads;
use Illuminate\Http\JsonResponse;

/**
 * سهمِ یک واحد از یک قبض (۱۶/۸؛ سندِ «مدیر»، مالی ۲: «با کلیک روی هر فرد محتویاتِ پرداختیِ آن فرد می‌آید») — مبلغ، رسید،
 * پرداخت‌ها با تاریخ و ساعت و نوع، و تاریخچه‌ی تغییر. خودِ قبض و فهرست‌هایش در `BillBatchController`.
 */
class BillController extends Controller
{
    public function show(Bill $bill): JsonResponse
    {
        $bill->load(['unit', 'batch', 'events.user:id,name']);
        $people = User::withoutGlobalScopes()->whereIn('id', array_filter([$bill->owner_payer_id, $bill->tenant_payer_id, $bill->voided_by]))
            ->get(['id', 'name', 'phone'])->keyBy('id');
        $payer = $people[$bill->owner_payer_id ?? $bill->tenant_payer_id] ?? null;

        return response()->json([
            'currency' => $this->requireComplex()->currencyLabel(),
            'bill' => [
                'id' => $bill->id,
                'batchId' => $bill->batch_id,
                'name' => $bill->name(),
                'unitLabel' => 'واحد '.$bill->unit?->unit_number,
                'periodLabel' => Jalali::periodLabel($bill->period),
                'status' => $bill->status->value,
                'statusLabel' => $bill->status->label(),
                'basis' => $bill->breakdown[0]['label'] ?? null,
                'baseAmount' => (float) $bill->base_amount,
                'penaltyAmount' => (float) $bill->penalty_amount,
                'totalAmount' => (float) $bill->total_amount,
                'paidAmount' => (float) $bill->paid_amount,
                'remaining' => $bill->remaining(),
                'dueDate' => $bill->due_date ? Jalali::date($bill->due_date) : null,
                'payerName' => $payer?->name,
                'payerPhone' => $payer?->phone,
                'payerLabel' => $bill->responsibleLabel(),
                'void' => $bill->isVoid() ? [
                    'at' => $bill->voided_at ? Jalali::dateTime($bill->voided_at) : null,
                    'by' => ($people[$bill->voided_by] ?? null)?->name,
                    'reason' => $bill->void_reason,
                    'total' => (float) $bill->void_total,
                ] : null,
            ],
            'payments' => $this->payments($bill),
            'events' => $bill->events->map(fn (BillEvent $e) => [
                'label' => $e->label(),
                'oldTotal' => $e->old_total !== null ? (float) $e->old_total : null,
                'newTotal' => $e->new_total !== null ? (float) $e->new_total : null,
                'by' => $e->user?->name,
                'note' => $e->note,
                'at' => $e->created_at ? Jalali::dateTime($e->created_at) : null,
            ])->values(),
        ]);
    }

    /** حذفِ سهمِ یک واحد — دلیل لازم؛ پولِ دریافت‌شده بازپرداختِ معوق می‌شود، نه خودکار */
    public function void(VoidBillRequest $request, Bill $bill, BillIssuer $issuer): JsonResponse
    {
        $paid = (float) $bill->paid_amount;
        $row = $issuer->removeBill($bill, $request->user(), trim((string) $request->validated('reason')) ?: null);

        return response()->json([
            'message' => $paid > 0
                ? 'قبض این واحد حذف شد؛ مبلغ پرداخت‌شده در «بازپرداخت‌های معوق» آمد.'
                : 'قبض این واحد حذف شد.',
            'status' => $row->status->value,
        ]);
    }

    /**
     * پرداخت‌های همین قبض، تازه‌ترین اول. مبلغِ پرداختِ موفق سهمی است که روی **همین** قبض نشسته (یک پرداختِ اینترنتی
     * می‌تواند چند قبض را ببندد).
     *
     * @return list<array<string, mixed>>
     */
    private function payments(Bill $bill): array
    {
        $rows = Payment::query()->with(['user:id,name', 'reviewer:id,name', 'files', 'allocations' => fn ($q) => $q->where('bill_id', $bill->id)])
            ->where(fn ($q) => $q->where('bill_id', $bill->id)->orWhereHas('allocations', fn ($a) => $a->where('bill_id', $bill->id)))
            // پرداختِ اینترنتیِ رهاشده یا ناتمام «پرداخت» نیست
            ->where(fn ($q) => $q->where('method', '!=', PaymentMethod::Online->value)->orWhere('status', PaymentStatus::Success->value))
            ->orderByDesc('id')->limit(50)->get();

        return $rows->map(fn (Payment $p): array => [
            'id' => $p->id,
            'amount' => (float) ($p->allocations->first()->amount ?? $p->amount),
            'paymentTotal' => (float) $p->amount,
            'method' => $p->method?->value,
            'methodLabel' => $p->method?->label(),
            'status' => $p->status->value,
            'statusLabel' => $p->status->label(),
            'payerName' => $p->user?->name,
            'paidAt' => $p->paid_at ? Jalali::dateTime($p->paid_at) : null,
            'sentAt' => $p->created_at ? Jalali::dateTime($p->created_at) : null,
            'receiptPaidOn' => $p->receipt_paid_on ? Jalali::date($p->receipt_paid_on) : null,
            'trackingCode' => $p->tracking_code,
            'description' => $p->description,
            'reviewedBy' => $p->reviewer?->name,
            'reviewNote' => $p->review_note,
            'receiptUrl' => filled($p->receipt_path) ? route('api.payments.receipt', $p) : null,
            'receiptIsImage' => $p->receipt_path !== null && Uploads::isImage($p->receipt_path),
            'receiptFiles' => $p->receiptFiles(route('api.payments.receipt', $p)),
            'pdfUrl' => $p->status === PaymentStatus::Success ? route('payments.receipt', $p) : null,
            'canReview' => $p->status === PaymentStatus::Pending && $p->method === PaymentMethod::Receipt,
        ])->values()->all();
    }
}
