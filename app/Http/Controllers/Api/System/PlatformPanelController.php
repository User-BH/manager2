<?php

namespace App\Http\Controllers\Api\System;

use App\Exports\ReportExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\PlatformRangeRequest;
use App\Models\PlatformEvent;
use App\Models\PlatformEventRead;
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
        return response()->json($this->overview->report($this->range($request)));
    }

    /** خروجی فقط مجموع‌هاست و داده‌ی شخصی ندارد؛ پاسخِ مجوزدار و بی نشانیِ عمومی (سند ۴۲) */
    public function exportReport(PlatformRangeRequest $request): Response
    {
        $range = $this->range($request);
        $data = $this->overview->report($range);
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
        $page = PlatformEvent::query()
            ->whereDoesntHave('reads', fn ($q) => $q->where('user_id', $user->id)->whereNotNull('hidden_at'))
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
            'types' => collect(PlatformEvent::TYPES)->map(fn (string $label, string $value) => ['value' => $value, 'label' => $label])->values(),
        ]);
    }

    public function readEvent(Request $request, PlatformEvent $event): JsonResponse
    {
        $this->mark($event->id, $request->user()->id, ['read_at' => now()]);

        return response()->json(['message' => 'خوانده شد.']);
    }

    /** فقط از فهرستِ همین مدیر؛ رویداد و audit می‌مانند (سند ۳۳) */
    public function hideEvent(Request $request, PlatformEvent $event): JsonResponse
    {
        $this->mark($event->id, $request->user()->id, ['read_at' => now(), 'hidden_at' => now()]);

        return response()->json(['message' => 'از فهرست شما برداشته شد.']);
    }

    public function readAllEvents(Request $request): JsonResponse
    {
        $user = $request->user();
        PlatformEvent::query()->whereDoesntHave('reads', fn ($q) => $q->where('user_id', $user->id)->whereNotNull('read_at'))
            ->select('id')->chunkById(500, function ($rows) use ($user): void {
                foreach ($rows as $row) {
                    $this->mark($row->id, $user->id, ['read_at' => now()]);
                }
            });

        return response()->json(['message' => 'همه خوانده شدند.']);
    }

    /** @param  array<string, mixed>  $values */
    private function mark(int $event, int $user, array $values): void
    {
        PlatformEventRead::query()->updateOrCreate(['platform_event_id' => $event, 'user_id' => $user], $values);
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
        $none = 'اندازه‌گیری نشده';
        $rows = [
            ['کل کاربران', $d['users']['total'], 'حساب‌های ثبت‌شده، بدون آزمایشی'],
            ['ثبت‌نام در بازه', $d['users']['registered'], 'حساب‌های ساخته‌شده در بازه'],
            ['کاربران فعال', $d['users']['active'], 'حساب باز با درخواست در ۳۰ روز اخیر'],
            ['حساب غیرفعال', $d['users']['inactive'], 'حساب مسدودشده'],
            ['کل مجتمع‌ها', $d['complexes']['total'], ''],
            ['مجتمع جدید در بازه', $d['complexes']['created'], ''],
            ['مسکونی', $d['complexes']['residential'], ''],
            ['تجاری', $d['complexes']['commercial'], ''],
            ['تعلیق‌شده', $d['complexes']['suspended'], ''],
            ['سفارش پلن', $d['sales']['orders'], 'سفارش‌های ساخته‌شده در بازه'],
            ['خرید موفق', $d['sales']['success'], 'پرداخت موفق در بازه'],
            ['پرداخت ناموفق', $d['sales']['failed'], ''],
            ['مبلغ خرید پلن', $d['sales']['revenue'], 'به ریال، بدون شارژ ساختمان و کیف پول'],
            ['متوسط مبلغ', $d['sales']['average'] ?? $none, 'به ریال، مبلغ تقسیم بر خرید موفق'],
        ];
        foreach ($d['sales']['byPlan'] as $row) {
            $rows[] = ['فروش '.$row['plan'], $row['purchases'], 'مبلغ: '.Jalali::money($row['revenue']).' ریال'];
        }

        return [
            ...$rows,
            ['بازدید مقاله', $d['views']['blogViews'], 'بدون ربات و بدون تکرار تا ۳۰ دقیقه'],
            ['بازدید صفحه', $none, 'ابزار معتبری در سامانه نیست'],
            ['نشست', $none, 'ابزار معتبری در سامانه نیست'],
            ['بازدیدکننده یکتا', $none, 'روش معتبری در سامانه نیست'],
            ['تیکت در بازه', $d['operations']['tickets'], ''],
            ['تیکت باز', $d['operations']['ticketsOpen'], ''],
            ['خطا در بازه', $d['operations']['errors'], ''],
            ['Job ناموفق', $d['operations']['failedJobs'], ''],
        ];
    }
}
