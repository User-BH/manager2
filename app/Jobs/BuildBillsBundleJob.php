<?php

namespace App\Jobs;

use App\Models\GeneratedDocument;
use App\Services\Finance\BillReport;
use App\Support\Pdf;
use App\Support\PrivateFiles;
use Mpdf\Output\Destination;
use RuntimeException;
use Throwable;

/**
 * ساختِ «فاکتورِ همه‌ی واحدها در یک PDF»، بیرون از چرخه‌ی درخواست (R28).
 *
 * ─── چرا این یکی واقعاً باید در صف باشد ────────────────────────────────────
 * PDFِ تکیِ یک قبض میلی‌ثانیه‌ای ساخته می‌شود. ولی مجتمعِ ۲۰۰ واحدی یعنی
 * ۲۰۰ رندرِ Blade و یک سندِ ۲۰۰ صفحه‌ای؛ روی داده‌ی واقعی این ده‌ها ثانیه
 * است و در چرخه‌ی درخواست یا `max_execution_time` می‌خورد یا سقفِ حافظه.
 *
 * ─── چرا تک‌تک `WriteHTML` و نه یک رشته‌ی بزرگ ──────────────────────────────
 * چسباندنِ ۲۰۰ سندِ HTML به هم و یک‌بار دادن به mPDF، همه‌ی آن رشته را
 * هم‌زمان در حافظه نگه می‌دارد. با نوشتنِ صفحه‌به‌صفحه، حافظه به اندازه‌ی
 * یک قبض می‌ماند و نه کلِ دوره.
 */
class BuildBillsBundleJob extends BaseJob
{
    /** سندِ چندصد صفحه‌ای وقت می‌خواهد؛ سقفِ پیش‌فرضِ ۳۰۰ ثانیه کم است. */
    public int $timeout = 900;

    /** بیشتر از این در یک فایل هم سنگین است و هم به کارِ چاپ نمی‌آید */
    public const MAX_INVOICES = 1500;

    public function __construct(public readonly int $documentId) {}

    public function handle(BillReport $reports): void
    {
        $document = GeneratedDocument::withoutGlobalScopes()->find($this->documentId);

        // رکورد بین صف‌شدن و اجرا حذف شده — کارِ بی‌صاحب انجام نمی‌دهیم
        if (! $document || $document->status === GeneratedDocument::READY) {
            return;
        }

        $params = $document->params ?? [];
        $to = (string) ($params['to'] ?? $params['period'] ?? '');
        $filters = ['from' => (string) ($params['from'] ?? $to), 'to' => $to, 'state' => $params['state'] ?? null, 'kind' => $params['kind'] ?? null];

        $bills = $reports->query($filters)
            // در صف کاربری نیست که مجتمع را تعیین کند
            ->withoutGlobalScopes()
            ->where('bills.complex_id', $document->complex_id)
            ->with(['unit', 'complex', 'batch', 'settledPayments'])
            // ستون‌ها پس از join باید نام‌دار باشند، وگرنه «ambiguous column»
            ->join('units', 'bills.unit_id', '=', 'units.id')
            // همه‌ی فاکتورهای هر واحد پشتِ هم، و واحدِ «۲» پیش از «۱۰»
            ->orderByRaw('units.unit_number + 0, length(units.unit_number), units.unit_number')->orderBy('bills.period')->orderBy('bills.id')
            ->select('bills.*')
            ->get();

        if ($bills->isEmpty()) {
            throw new RuntimeException('در این بازه فاکتوری صادر نشده است.');
        }

        $payers = BillReport::payers($bills->toBase());
        $pdf = Pdf::make();

        foreach ($bills as $index => $bill) {
            // صفحه‌ی تازه برای هر قبض، جز اولی
            if ($index > 0) {
                $pdf->AddPage();
            }

            $pdf->WriteHTML(Pdf::html('pdf.invoice', ['bill' => $bill, 'payer' => $payers[$bill->owner_payer_id ?? $bill->tenant_payer_id] ?? null]));
        }

        $path = 'documents/'.$document->complex_id.'/bills-'.$document->id.'.pdf';

        PrivateFiles::disk()->put($path, $pdf->Output('', Destination::STRING_RETURN));

        $document->update([
            'status' => GeneratedDocument::READY,
            'path' => $path,
            'size_bytes' => PrivateFiles::disk()->size($path),
        ]);
    }

    public function failed(?Throwable $exception): void
    {
        parent::failed($exception);

        /*
         * وضعیت باید `failed` شود، وگرنه ردیف تا ابد `pending` می‌ماند و
         * کاربر منتظرِ سندی می‌نشیند که هرگز نمی‌آید.
         */
        GeneratedDocument::withoutGlobalScopes()
            ->where('id', $this->documentId)
            ->update([
                'status' => GeneratedDocument::FAILED,
                'error' => $exception?->getMessage(),
            ]);
    }
}
