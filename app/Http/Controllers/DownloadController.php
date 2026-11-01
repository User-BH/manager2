<?php

namespace App\Http\Controllers;

use App\Enums\Feature;
use App\Enums\PaymentStatus;
use App\Exports\BillsExport;
use App\Exports\ReportExport;
use App\Http\Requests\ReportRequest;
use App\Models\Bill;
use App\Models\Expense;
use App\Models\GeneratedDocument;
use App\Models\Payment;
use App\Models\Unit;
use App\Services\Finance\ReportCenter;
use App\Services\ReportService;
use App\Services\Subscription\Entitlements;
use App\Services\Subscription\PlanGate;
use App\Services\Units\TenureService;
use App\Support\Audit;
use App\Support\Jalali;
use App\Support\Pdf;
use App\Support\PrivateFiles;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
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
        $bill->load('unit', 'complex');

        return $this->pdf(
            Pdf::fromView('pdf.invoice', ['bill' => $bill]),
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

    /** گزارشِ مالیِ یک دوره (R28). */
    public function financialReport(Request $request)
    {
        $complex = $this->requireComplex();
        $this->authorize('export', Unit::class);

        // ۱۴/۳: گزارش‌گیریِ PDF قابلیتِ پلنِ حرفه‌ای است (فاکتور و تسویه‌حساب برای همه می‌مانند)
        app(Entitlements::class)->assert($complex, Feature::PdfReports);

        $period = $request->query('period', Jalali::currentPeriod());

        // `ReportService` مجتمع را در سازنده می‌گیرد، پس تزریقِ خودکار ندارد
        $reports = new ReportService($complex);

        return $this->pdf(
            Pdf::fromView('pdf.financial-report', [
                'complex' => $complex,
                'period' => $period,
                /*
                 * اعداد از همان سرویسی می‌آیند که داشبورد می‌خواند. اگر
                 * گزارشِ چاپی محاسبه‌ی دوم داشت، دو عددِ متفاوت روی یک
                 * دوره پیدا می‌شد و هیچ‌کدام قابلِ استناد نبود.
                 */
                'income' => $reports->monthlyIncome($period),
                'expense' => $reports->monthlyExpense($period),
                'fund' => $reports->fundBalance(),
                'totalDebt' => $reports->totalDebt(),
                'debtors' => $reports->debtors(100),
                'expenses' => Expense::where('period', $period)->orderBy('spend_date')->get(),
            ]),
            'financial-report-'.$period.'.pdf',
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

    /** خروجی Excel قبوض یک دوره — از امکانات پلن پرو. */
    public function billsExport(Request $request, PlanGate $plans)
    {
        $this->authorize('export', Unit::class);
        $complex = $this->requireComplex();

        // خروجی PDF در پلن رایگان آزاد است؛ فقط Excel محدود شده.
        $plans->assertCanExportExcel($complex);

        /*
         * 🔴 دوره از کاربر می‌آید و مستقیم در **نامِ فایلِ خروجی** می‌نشیند.
         *
         * ─── چرا این اعتبارسنجی اضافه شد (فاز ۹) ───────────────────────────
         * ⚠️ مشاورهٔ CVE-2026-84374 روی `maatwebsite/excel` می‌گوید نسخه‌های
         * پیش از ۳٫۱٫۷۰ با **مسیرِ کنترل‌شده از سمتِ فراخوان** می‌توانند
         * بیرونِ دیسکِ پیکربندی‌شده بنویسند. اینجا دقیقاً همان شکل بود:
         * `'bills-'.$period.'.xlsx'` بدونِ هیچ سنجشی.
         *
         * 🔴 کتابخانه به‌روز شد، ولی تکیه بر وصلهٔ کتابخانه به‌تنهایی کافی
         * نیست: ورودی‌ای که به نامِ فایل می‌رسد باید **خودش** محدود باشد،
         * وگرنه آسیب‌پذیریِ بعدیِ همان کتابخانه دوباره همین‌جا می‌نشیند.
         *
         * الگو همان چیزی است که `StoreDiscountRequest` هم می‌سنجد.
         */
        $period = (string) $request->query('period', Jalali::currentPeriod());

        if (preg_match('/^\d{4}-\d{2}$/', $period) !== 1) {
            abort(422, 'دوره باید به شکل ۱۴۰۴-۰۳ باشد.');
        }

        $bills = Bill::where('period', $period)
            ->with('unit')
            ->join('units', 'bills.unit_id', '=', 'units.id')
            ->orderBy('units.unit_number')
            ->select('bills.*')
            ->get();

        return Excel::download(new BillsExport($bills, $period), 'bills-'.$period.'.xlsx');
    }

    /** دانلودِ سندِ ساخته‌شده در صف (R28). */
    public function billsBundle(GeneratedDocument $document)
    {
        $this->authorize('export', Unit::class);

        // ۴۰۴ و نه ۴۰۳: سندِ ناتمام هنوز فایلی ندارد که سرو شود
        abort_unless($document->isReady(), 404);

        return $this->pdf(
            PrivateFiles::disk()->get($document->path),
            'bills-'.($document->params['period'] ?? 'bundle').'.pdf',
        );
    }

    /**
     * خروجیِ مرکزِ گزارش (۱۴/۳؛ سندِ مدیر ۱۷.۴): PDF با پلنِ حرفه‌ای (`pdf_reports`)، Excel با پیشرفته (`excel_reports`) —
     * سمتِ سرور و پس از مجوزِ «گزارش» ِ مدیرِ فرعی؛ همان فیلترها و ردیف‌های صفحه؛ نامِ فایل فقط از نوعِ معتبر و تاریخ.
     * هر دانلود در حسابرسی ثبت می‌شود (۱۷.۴: «ثبتِ رخدادِ دانلودِ حساس»).
     */
    public function report(ReportRequest $request, ReportCenter $reports, Entitlements $entitlements, string $format)
    {
        $complex = $this->requireComplex();
        $this->authorize('export', Unit::class);
        $entitlements->assert($complex, $format === 'xlsx' ? Feature::ExcelReports : Feature::PdfReports);

        $data = $request->validated();
        $from = CarbonImmutable::parse($data['from']);
        $to = CarbonImmutable::parse($data['to']);
        $report = $reports->build($complex, ['type' => $data['type'], 'from' => $from, 'to' => $to, 'kind' => $data['kind'] ?? null]);
        $name = 'report-'.$data['type'].'-'.$from->format('Ymd').'-'.$to->format('Ymd');

        Audit::log('report.exported', 'دانلودِ گزارش', null, ['type' => $data['type'], 'format' => $format, 'rows' => count($report['rows'])]);

        if ($format === 'xlsx') {
            return Excel::download(new ReportExport($report['title'], $report['columns'], $report['rows']), $name.'.xlsx');
        }

        return $this->pdf(Pdf::fromView('pdf.report', ['complex' => $complex, 'report' => $report, 'from' => $from, 'to' => $to]), $name.'.pdf');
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
