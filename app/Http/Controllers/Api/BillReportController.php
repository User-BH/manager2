<?php

namespace App\Http\Controllers\Api;

use App\Enums\Feature;
use App\Exports\BillReportExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\BillReportRequest;
use App\Services\Finance\BillReport;
use App\Services\Subscription\Entitlements;
use App\Support\Audit;
use App\Support\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * «گزارشات» ِ مدیر و واحد (۱۶/۸): صفحه، PDF و Excel از یک `BillReport`. گزارشِ مدیر پشتِ `manager:primary` است؛ گزارشِ
 * واحد فقط صورت‌حساب‌های خودِ حساب را می‌خواند و هیچ شناسه‌ای از کلاینت نمی‌گیرد.
 */
class BillReportController extends Controller
{
    public function __construct(private readonly BillReport $reports, private readonly Entitlements $entitlements) {}

    public function manager(BillReportRequest $request): JsonResponse
    {
        return response()->json($this->reports->build($this->requireComplex(), $request->filters()));
    }

    public function mine(BillReportRequest $request): JsonResponse
    {
        return response()->json($this->reports->build($this->requireComplex(), $request->filters(), $request->user()));
    }

    public function managerFile(BillReportRequest $request, string $format): Response|BinaryFileResponse
    {
        return $this->file($request, $format, own: false);
    }

    public function myFile(BillReportRequest $request, string $format): Response|BinaryFileResponse
    {
        return $this->file($request, $format, own: true);
    }

    private function file(BillReportRequest $request, string $format, bool $own): Response|BinaryFileResponse
    {
        $complex = $this->requireComplex();
        $this->entitlements->assert($complex, Feature::Reports);
        $filters = $request->filters();
        $report = $this->reports->build($complex, $filters, $own ? $request->user() : null);
        // نامِ فایل فقط از ماه‌های سنجیده‌شده؛ هیچ متنِ کاربر به آن نمی‌رسد
        $name = 'bills-'.$filters['from'].'-'.$filters['to'].'.'.$format;

        Audit::log('report.exported', 'دانلودِ گزارشِ '.$report['title'], null, ['format' => $format, 'rows' => count($report['rows'])]);

        if ($format === 'xlsx') {
            return Excel::download(new BillReportExport($report), $name);
        }

        return response(Pdf::fromView('pdf.bill-report', ['complex' => $complex, 'report' => $report]), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$name.'"',
        ]);
    }
}
