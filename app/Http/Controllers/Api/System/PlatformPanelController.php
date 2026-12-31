<?php

namespace App\Http\Controllers\Api\System;

use App\Exports\ReportExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\PlatformRangeRequest;
use App\Models\PlatformEvent;
use App\Services\System\PlatformInbox;
use App\Services\System\PlatformOverview;
use App\Services\System\PlatformRange;
use App\Support\Audit;
use App\Support\Jalali;
use App\Support\Pdf;
use App\Support\SearchTerm;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\Response;

/**
 * نمای کلی، گزارش و مرکزِ رویدادهای سوپر ادمین (۱۴/۹؛ سند ۵–۷، ۳۱–۳۳، ۳۸–۴۲).
 */
class PlatformPanelController extends Controller
{
    public function __construct(private readonly PlatformOverview $overview) {}

    public function overviewCards(PlatformRangeRequest $request): JsonResponse
    {
        $range = $this->range($request);

        return response()->json(['rangeLabel' => $range->label, ...$this->overview->dashboard($range, $request->user())]);
    }

    public function report(PlatformRangeRequest $request): JsonResponse
    {
        return response()->json($this->overview->report($this->range($request), $request->user()));
    }

    /** خروجی فقط مجموع‌هاست و داده‌ی شخصی ندارد؛ پاسخِ مجوزدار و بی نشانیِ عمومی (سند ۴۲) */
    public function exportReport(PlatformRangeRequest $request): Response
    {
        $range = $this->range($request);
        $data = $this->overview->report($range, $request->user());
        $rows = $this->rows($data);
        $format = $request->validated('format') ?? 'xlsx';
        Audit::log('platform.report_exported', 'خروجی گزارش پلتفرم', null, ['range' => $range->key, 'format' => $format]);

        if ($format === 'pdf') {
            return response(Pdf::fromView('pdf.platform-report', ['data' => $data, 'rows' => $rows]), 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="sakena-report.pdf"',
                'Cache-Control' => 'private, no-store',
            ]);
        }

        return Excel::download(new ReportExport('گزارش پلتفرم', ['شاخص', 'مقدار', 'تعریف'], [
            ['بازه', $data['rangeLabel'], ''],
            ['زمان تولید', $data['generatedAt'], ''],
            ...$rows,
        ]), 'sakena-report.xlsx');
    }

    public function events(Request $request): JsonResponse
    {
        $user = $request->user();
        $term = trim((string) $request->query('q', ''));
        $page = PlatformInbox::visible($user)
            ->when($request->query('severity'), fn ($q, $s) => $q->where('severity', $s))
            ->when($request->query('type'), fn ($q, $t) => $q->where('type', $t))
            ->when($request->boolean('unread'), fn ($q) => $q->whereDoesntHave('reads', fn ($r) => $r->where('user_id', $user->id)->whereNotNull('read_at')))
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where(fn ($t) => SearchTerm::loose($t, ['title'], $term))->orWhere('request_id', $term)))
            ->withExists(['reads as is_read' => fn ($q) => $q->where('user_id', $user->id)->whereNotNull('read_at')])
            ->latest('occurred_at')->latest('id')->paginate(25);

        return response()->json([
            'data' => collect($page->items())->map(fn (PlatformEvent $e) => [
                'id' => $e->id,
                'type' => $e->type,
                'typeLabel' => PlatformEvent::TYPES[$e->type] ?? $e->type,
                'severity' => $e->severity,
                'title' => $e->title,
                'summary' => $e->summary,
                'url' => $e->url,
                'requestId' => $e->request_id,
                'occurredAt' => Jalali::dateTime($e->occurred_at),
                'isRead' => (bool) $e->getAttribute('is_read'),
            ])->values(),
            'meta' => ['currentPage' => $page->currentPage(), 'lastPage' => $page->lastPage(), 'total' => $page->total()],
            'unreadCount' => PlatformInbox::unread($user)->count(),
            'types' => collect(PlatformEvent::TYPES)->map(fn (string $label, string $value) => ['value' => $value, 'label' => $label])->values(),
        ]);
    }

    public function readEvent(Request $request, PlatformEvent $event): JsonResponse
    {
        PlatformInbox::mark($request->user(), $event);

        return $this->inbox($request, 'خوانده شد.');
    }

    /** فقط از فهرستِ همین مدیر؛ رویداد و audit می‌مانند (سند ۳۳) */
    public function hideEvent(Request $request, PlatformEvent $event): JsonResponse
    {
        PlatformInbox::mark($request->user(), $event, hide: true);

        return $this->inbox($request, 'از فهرست شما برداشته شد.');
    }

    public function readAllEvents(Request $request): JsonResponse
    {
        PlatformInbox::markAll($request->user());

        return $this->inbox($request, 'همه خوانده شدند.');
    }

    /** «پاک کردن تاریخچه اعلان‌ها» («جزئیات ۷»، بندِ ۴): فقط فهرستِ همین مدیر */
    public function clearEvents(Request $request): JsonResponse
    {
        PlatformInbox::markAll($request->user(), hide: true);

        return $this->inbox($request, 'تاریخچه‌ی اعلان‌ها پاک شد.');
    }

    /** همراهِ عددِ زنگوله، تا نوارِ بالا همان لحظه با صفحه یکی شود */
    private function inbox(Request $request, string $message): JsonResponse
    {
        return response()->json(['message' => $message, ...PlatformInbox::counts($request->user())]);
    }

    private function range(PlatformRangeRequest $request): PlatformRange
    {
        $data = $request->validated();

        return PlatformRange::make($data['range'] ?? '30d', $data['from'] ?? null, $data['to'] ?? null);
    }

    /**
     * @param  array<string, mixed>  $d
     * @return list<list<string|float|int|null>>
     */
    private function rows(array $d): array
    {
        $sales = $d['sales'];
        $rows = [
            ['کل کاربران', $d['users']['total'], 'حساب‌های ثبت‌شده، بدون مدیران سامانه'],
            ['ثبت‌نام در بازه', $d['users']['registered'], 'حساب‌های ساخته‌شده در بازه'],
            ['کاربران فعال', $d['users']['active'], 'حساب باز با درخواست در ۳۰ روز اخیر'],
            ['حساب تعلیق‌شده', $d['users']['inactive'], 'حساب بسته‌شده به دست مدیر سامانه'],
            ['کل مجتمع‌ها', $d['complexes']['total'], 'بدون مجتمع‌های حذف‌شده'],
            ['مجتمع جدید در بازه', $d['complexes']['created'], ''],
            ['مسکونی', $d['complexes']['residential'], ''],
            ['تجاری', $d['complexes']['commercial'], ''],
            ['تعلیق‌شده', $d['complexes']['suspended'], ''],
            ['واحدها', $d['complexes']['units'], 'واحدهای ثبت‌شده در همه‌ی مجتمع‌ها'],
            ['سفارش پلن', $sales['orders'], 'سفارش‌های ساخته‌شده در بازه، بدون فعال‌سازی دستی'],
            ['خرید موفق', $sales['success'], 'پرداخت موفق در بازه'],
            ['پرداخت ناموفق', $sales['failed'], ''],
            ['مبلغ خرید پلن', $sales['revenue'], 'به ریال، بدون شارژ ساختمان‌ها'],
            ['متوسط مبلغ', $sales['average'], 'به ریال، مبلغ تقسیم بر خرید موفق'],
        ];
        foreach ($sales['byPlan'] as $row) {
            $rows[] = ['فروش '.$row['plan'], $row['purchases'], 'مبلغ: '.Jalali::money($row['revenue']).' ریال'];
        }

        return [
            ...$rows,
            ['بازدید صفحه', $d['views']['pageViews'], 'هر بار باز شدن یک صفحه‌ی سایت، بدون ربات'],
            ['بازدیدکننده یکتا', $d['views']['uniqueVisitors'], 'دستگاه‌های متفاوت در بازه'],
            ['بازدید مقاله', $d['views']['blogViews'], 'بدون ربات و بدون تکرار تا ۳۰ دقیقه'],
            ['تیکت در بازه', $d['operations']['tickets'], ''],
            ['تیکت باز', $d['operations']['ticketsOpen'], ''],
            ['میانگین اولین پاسخ به تیکت', $d['operations']['avgFirstResponseLabel'], 'تیکت‌های همین بازه که پاسخ گرفته‌اند'],
            ['خطا در بازه', $d['operations']['errors'], ''],
            ['کار ناموفق صف', $d['operations']['failedJobs'], ''],
        ];
    }
}
