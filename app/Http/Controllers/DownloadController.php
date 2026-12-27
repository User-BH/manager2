<?php

namespace App\Http\Controllers;

use App\Enums\PaymentStatus;
use App\Models\Bill;
use App\Models\GeneratedDocument;
use App\Models\Payment;
use App\Models\Unit;
use App\Services\Finance\BillReport;
use App\Services\Units\TenureService;
use App\Support\Pdf;
use App\Support\PrivateFiles;
use Illuminate\Support\Facades\Auth;
use Maatwebsite\Excel\Facades\Excel;

/**
 * فایل‌های خروجی: PDF و Excel.
 *
 * این‌ها بخشی از API جی‌سون نیستند چون مرورگر باید مستقیم بازشان کند؛ لینک
 * ساده در SPA به همین مسیرها اشاره می‌کند و نشست وب احراز هویت را انجام
 * می‌دهد.
 */
class DownloadController extends Controller
{
    /** فاکتور شارژ یک قبض. */
    public function billInvoice(Bill $bill)
    {
        $this->authorizeBill($bill);
        $bill->load('unit', 'complex', 'batch', 'settledPayments');

        return $this->pdf(
            Pdf::fromView('pdf.invoice', ['bill' => $bill, 'payer' => BillReport::payers(collect([$bill]))->first()]),
            'invoice-'.$bill->unit->unit_number.'-'.$bill->period.'.pdf',
        );
    }

    /** تسویه‌حساب یک واحد، برای زمان تخلیه یا فروش. */
    public function unitStatement(Unit $unit)
    {
        $this->authorize('viewStatement', $unit);

        $unit->load(['bills' => fn ($q) => $q->orderBy('period'), 'owners', 'tenants']);

        $data = [
            'unit' => $unit,
            'complex' => $unit->complex,
            'bills' => $unit->bills,
            'payments' => $unit->payments()->where('status', PaymentStatus::Success)->latest()->get(),
            'totalDebt' => (float) $unit->bills->sum(fn (Bill $b) => $b->remaining()),
        ];

        return $this->pdf(
            Pdf::fromView('pdf.statement', $data),
            'statement-'.$unit->unit_number.'.pdf',
        );
    }

    /**
     * رسیدِ پرداخت (R28).
     *
     * ─── چرا جدا از فاکتور ─────────────────────────────────────────────────
     * فاکتور می‌گوید «چقدر باید بدهی» و رسید می‌گوید «چقدر دادی و کِی».
     * ساکنی که واحد را تخلیه می‌کند به دومی نیاز دارد، و تا امروز هیچ سندی
     * برایش وجود نداشت.
     */
    public function paymentReceipt(Payment $payment)
    {
        $this->authorize('view', $payment);

        $payment->load(['unit', 'complex', 'user', 'bill']);

        return $this->pdf(
            Pdf::fromView('pdf.receipt', [
                'payment' => $payment,
                'bill' => $payment->bill,
                'currency' => $payment->complex->currencyLabel(),
            ]),
            'receipt-'.$payment->id.'.pdf',
        );
    }

    /** پرونده‌ی واحد با تاریخچه‌ی مالکیت و سکونت (R28 روی R26). */
    public function unitDossier(Unit $unit, TenureService $tenures)
    {
        $this->authorize('view', $unit);

        return $this->pdf(
            Pdf::fromView('pdf.unit-dossier', [
                'unit' => $unit,
                'complex' => $unit->complex,
                'currency' => $unit->complex->currencyLabel(),
                'tenures' => $tenures->history($unit),
                'bills' => $unit->bills()->orderBy('period')->get(),
            ]),
            'unit-'.$unit->unit_number.'-dossier.pdf',
        );
    }

    /** دانلودِ سندِ ساخته‌شده در صف (R28). */
    public function billsBundle(GeneratedDocument $document)
    {
        $this->authorize('export', Unit::class);

        // ۴۰۴ و نه ۴۰۳: سندِ ناتمام هنوز فایلی ندارد که سرو شود
        abort_unless($document->isReady(), 404);

        return $this->pdf(
            PrivateFiles::disk()->get($document->path),
            'invoices-'.implode('-to-', array_unique(array_filter([$document->params['from'] ?? null, $document->params['to'] ?? $document->params['period'] ?? 'bundle']))).'.pdf',
        );
    }

    private function pdf(string $content, string $filename)
    {
        return response($content, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }

    /** قبض باید متعلق به کاربر باشد، مگر اینکه مدیر باشد. */
    private function authorizeBill(Bill $bill): void
    {
        $user = Auth::user();

        // «مدیر یا صاحبِ واحد» — دقیقاً همان قاعده‌ی `BillPolicy::view`
        $this->authorize('view', $bill);
    }
}
