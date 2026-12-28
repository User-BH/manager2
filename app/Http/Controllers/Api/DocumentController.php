<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Http\Requests\BillReportRequest;
use App\Jobs\BuildBillsBundleJob;
use App\Models\BillBatch;
use App\Models\GeneratedDocument;
use App\Models\Unit;
use App\Services\Finance\BillReport;
use App\Support\Audit;
use App\Support\Jalali;
use App\Support\PrivateFiles;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;

/**
 * سندهای تولیدشده در صف (R28).
 *
 * فقط یک نوع دارد («همه‌ی قبض‌های دوره») و عمداً عمومی نوشته شده: انواعِ
 * بعدی فقط یک `type` تازه و یک Job می‌خواهند، نه جدول و مسیرِ تازه.
 */
class DocumentController extends Controller
{
    public function index(): JsonResponse
    {
        $this->requireComplex();
        $this->authorize('export', Unit::class);

        return response()->json([
            'documents' => GeneratedDocument::latest('id')
                ->limit(100)
                ->get()
                ->map(fn (GeneratedDocument $doc) => $this->present($doc))
                ->all(),
        ]);
    }

    /**
     * درخواستِ ساختِ فاکتورِ همه‌ی واحدها در یک فایل، برای همان بازه و فیلترِ صفحه‌ی گزارش.
     *
     * پاسخ بی‌درنگ برمی‌گردد و ردیف با وضعیتِ `pending` ساخته می‌شود؛ کاربر همان لحظه می‌بیند که کار شروع شده.
     */
    public function billsBundle(BillReportRequest $request, BillReport $reports): JsonResponse
    {
        $complex = $this->requireComplex();
        $this->authorize('export', Unit::class);

        $filters = $request->filters();
        $count = $reports->query($filters)->count();
        if ($count === 0 || $count > BuildBillsBundleJob::MAX_INVOICES) {
            throw DomainException::invalid($count === 0
                ? 'در این بازه فاکتوری صادر نشده است.'
                : 'این بازه '.Jalali::digits($count).' فاکتور دارد و در یک فایل جا نمی‌شود؛ بازه را کوتاه‌تر کنید.', 'documents.range');
        }

        $document = GeneratedDocument::create([
            'complex_id' => $complex->id,
            'user_id' => Auth::id(),
            'type' => 'bills_bundle',
            'title' => ($filters['kind'] === BillBatch::RENT ? 'فاکتورهای اجاره‌ی ' : 'فاکتورهای ').BillReport::rangeLabel($filters['from'], $filters['to']),
            'params' => [...$filters, 'count' => $count],
            'status' => GeneratedDocument::PENDING,
        ]);

        BuildBillsBundleJob::dispatch($document->id);

        return response()->json(['document' => $this->present($document)], 202);
    }

    /** «حذف» کنارِ دانلود («جزئیات ۴»، بندِ ۵): فایل و ردیف با هم می‌روند؛ خودِ فاکتورها دست نمی‌خورند و دوباره ساختنی است */
    public function destroy(GeneratedDocument $document): JsonResponse
    {
        $complex = $this->requireComplex();
        $this->authorize('export', Unit::class);
        abort_unless($document->complex_id === $complex->id, 404);

        $path = $document->path;
        $document->delete();
        if ($path !== null) {
            PrivateFiles::disk()->delete($path);
        }
        Audit::log('document.deleted', "فایل «{$document->title}» حذف شد.");

        return response()->json(['message' => 'فایل حذف شد.']);
    }

    /** @return array<string, mixed> */
    private function present(GeneratedDocument $doc): array
    {
        return [
            'id' => $doc->id,
            'title' => $doc->title,
            'status' => $doc->status,
            'isReady' => $doc->isReady(),
            'count' => $doc->params['count'] ?? null,
            'sizeKb' => $doc->size_bytes ? (int) round($doc->size_bytes / 1024) : null,
            'error' => $doc->error,
            'createdAt' => Jalali::dateTime($doc->created_at),
            // لینکِ دانلود فقط وقتی می‌آید که فایل واقعاً روی دیسک باشد
            'url' => $doc->isReady() ? route('reports.bills-bundle', $doc) : null,
        ];
    }
}
