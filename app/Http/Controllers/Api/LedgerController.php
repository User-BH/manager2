<?php

namespace App\Http\Controllers\Api;

use App\Enums\Feature;
use App\Exports\LedgerReportExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\LedgerRequest;
use App\Http\Requests\RemoveReasonRequest;
use App\Http\Requests\SaveLedgerEntryRequest;
use App\Services\Finance\Ledger;
use App\Services\Finance\LedgerBook;
use App\Services\Subscription\Entitlements;
use App\Support\Audit;
use App\Support\Jalali;
use App\Support\Pdf;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * هزینه‌ها و درآمدها (۱۶/۹) — دفترِ مجتمع برای مدیر (`ledger.*`) و دفترِ خودِ واحد (`my-ledger.*`).
 *
 * کدام دفتر، از **نامِ مسیر** است که میان‌افزارِ نقش دارد، نه از بدنه‌ی درخواست؛ دفترِ واحد همیشه مالِ خودِ حساب است و هیچ
 * شناسه‌ای برای «مالِ چه کسی» نمی‌گیرد. قابلیت فقط در تجاری و از پلنِ حرفه‌ای است (`Feature::Expenses/Incomes`).
 */
class LedgerController extends Controller
{
    public function __construct(private readonly Ledger $ledger, private readonly Entitlements $entitlements) {}

    public function index(LedgerRequest $request, string $kind): JsonResponse
    {
        $book = $this->book($request, $kind);
        $filters = $request->filters();
        $page = $this->ledger->page($book, $filters);

        return response()->json([
            'currency' => $book->complex->currencyLabel(),
            'types' => $this->types($book),
            // جمع‌ها فقط با صفحه‌ی اول؛ صفحه‌های بعدیِ همان فیلتر همان عدد را دارند
            'summary' => $page->currentPage() === 1 && ! $filters['removed'] ? $this->ledger->summary($book, $filters) : null,
            'items' => array_map($book->present(...), $page->items()),
            'meta' => ['currentPage' => $page->currentPage(), 'lastPage' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    /** آنچه صفحه‌ی ثبت لازم دارد */
    public function form(Request $request, string $kind): JsonResponse
    {
        $book = $this->book($request, $kind);

        return response()->json(['currency' => $book->complex->currencyLabel(), 'types' => $this->types($book)]);
    }

    /** همان، با ردیفی که ویرایش می‌شود و همه‌ی روزهای هم‌ثبتش */
    public function show(Request $request, string $kind, int $entry): JsonResponse
    {
        $book = $this->book($request, $kind);
        $rows = $this->ledger->siblings($book, $entry);

        return response()->json([
            'currency' => $book->complex->currencyLabel(), 'types' => $this->types($book),
            'item' => $book->present($rows->firstOrFail(fn (Model $row): bool => $row->getKey() === $entry)),
            'days' => $rows->map($book->present(...))->map(fn (array $row): array => ['date' => $row['dateIso'], 'amount' => $row['amount']])->values(),
        ]);
    }

    public function store(SaveLedgerEntryRequest $request, string $kind): JsonResponse
    {
        $book = $this->book($request, $kind);
        $rows = $this->ledger->add($book, $request->entry(), $request->user());
        $noun = $book->isExpenses() ? 'هزینه' : 'درآمد';

        return response()->json([
            'message' => $rows->count() > 1 ? $noun.' برای '.Jalali::digits($rows->count()).' روز ثبت شد.' : $noun.' ثبت شد.',
            'item' => $book->present($rows->firstOrFail()),
        ], 201);
    }

    public function update(SaveLedgerEntryRequest $request, string $kind, int $entry): JsonResponse
    {
        $book = $this->book($request, $kind);

        return response()->json(['message' => 'تغییرات ذخیره شد.', 'item' => $book->present($this->ledger->edit($book, $entry, $request->entry(), $request->user()))]);
    }

    public function destroy(RemoveReasonRequest $request, string $kind, int $entry): JsonResponse
    {
        $this->ledger->remove($this->book($request, $kind), $entry, $request->validated('reason'), $request->user());

        return response()->json(['message' => 'حذف شد و در «حذف‌شده‌ها» ماند.']);
    }

    public function report(LedgerRequest $request, string $kind): JsonResponse
    {
        return response()->json($this->ledger->report($this->book($request, $kind), ...$request->range()));
    }

    public function file(LedgerRequest $request, string $kind, string $format): Response|BinaryFileResponse
    {
        $book = $this->book($request, $kind);
        $this->entitlements->assert($book->complex, Feature::Reports);
        [$from, $to] = $request->range();
        $report = $this->ledger->report($book, $from, $to);
        $name = "{$kind}-{$from}-{$to}.{$format}";

        // دفترِ واحد به لاگِ مجتمع نمی‌رود
        if ($book->member === null) {
            Audit::log('report.exported', 'دانلود گزارش '.$report['title'], null, ['format' => $format, 'rows' => count($report['rows'])]);
        }

        if ($format === 'xlsx') {
            return Excel::download(new LedgerReportExport($report), $name);
        }

        return response(Pdf::fromView('pdf.ledger-report', ['complex' => $book->complex, 'report' => $report, 'owner' => $book->member?->name]), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$name.'"',
        ]);
    }

    /** @return list<array{value: string, label: string}> */
    private function types(LedgerBook $book): array
    {
        return array_map(fn (string $value, string $label): array => compact('value', 'label'), array_keys($book->types()), $book->types());
    }

    private function book(Request $request, string $kind): LedgerBook
    {
        $complex = $this->requireComplex();
        $book = $request->routeIs('*my-ledger.*')
            ? LedgerBook::ofMember($complex, $kind, $request->user())
            : LedgerBook::ofComplex($complex, $kind);
        $this->entitlements->assert($complex, $book->feature());

        return $book;
    }
}
