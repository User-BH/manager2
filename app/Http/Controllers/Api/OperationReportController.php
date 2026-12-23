<?php

namespace App\Http\Controllers\Api;

use App\Enums\ManagerPermission;
use App\Enums\ReportStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\RespondOperationReportRequest;
use App\Http\Requests\StoreOperationReportRequest;
use App\Models\ComplexGuard;
use App\Models\OperationReport;
use App\Models\PeriodicService;
use App\Notifications\OperationNotification;
use App\Services\Operations\OperationsDesk;
use App\Support\Jalali;
use App\Support\Uploads;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * گزارشِ مشکلِ ساکن درباره‌ی سرویس یا نگهبانی (۱۴/۶؛ سندِ واحد ۶۴ و ۷۰، سندِ مدیر ۱۸.۴ و ۱۹.۴). مدیرِ دارای «مدیریتِ عملیات» همه را
 * می‌بیند، ساکن فقط گزارشِ خودش را؛ گزارشِ دیگری ۴۰۴. ثبتِ گزارش هیچ حقی برای تغییرِ سرویس یا شیفت نمی‌دهد.
 */
class OperationReportController extends Controller
{
    public function __construct(private readonly OperationsDesk $desk) {}

    public function index(Request $request): JsonResponse
    {
        $complex = $this->requireComplex();
        $manage = $this->desk->canManage($complex, $request->user(), ManagerPermission::PeriodicServices, ManagerPermission::Guards);

        $page = OperationReport::query()->where('complex_id', $complex->id)
            ->when(! $manage, fn ($q) => $q->where('user_id', $request->user()->id))
            ->when($request->query('type'), fn ($q, $type) => $q->where('subject_type', $type))
            ->with(['reporter:id,name', 'unit:id,unit_number', 'service:id,title', 'guardMember:id,name'])
            ->latest('id')->paginate(20);

        return response()->json([
            'data' => collect($page->items())->map(fn (OperationReport $r) => [
                'id' => $r->id,
                'subjectLabel' => $r->subject_type === OperationReport::SERVICE ? 'سرویس: '.($r->service->title ?? '—') : 'نگهبانی'.($r->guardMember ? ': '.$r->guardMember->name : ''),
                'topic' => $r->topic,
                'body' => $r->body,
                'occurredOn' => Jalali::date($r->occurred_on->toDateString()),
                'status' => $r->status->value,
                'statusLabel' => $r->status->label(),
                'statusColor' => $r->status->color(),
                'response' => $r->response,
                'hasAttachment' => $r->attachment_path !== null,
                ...($manage ? ['reporter' => $r->reporter?->name, 'unit' => $r->unit ? 'واحد '.$r->unit->unit_number : null] : []),
            ])->values(),
            'meta' => ['currentPage' => $page->currentPage(), 'lastPage' => $page->lastPage(), 'total' => $page->total()],
            'can' => ['manage' => $manage],
            'statuses' => ReportStatus::options(),
        ]);
    }

    public function store(StoreOperationReportRequest $request): JsonResponse
    {
        $complex = $this->requireComplex();
        $data = $request->validated();
        $file = $request->file('attachment');
        $user = $request->user();

        // موضوع مالِ همین مجتمع؛ دامنه‌ی مدل، شناسه‌ی بیگانه را «نیست» می‌کند
        if ($data['subject_type'] === OperationReport::SERVICE) {
            PeriodicService::query()->findOrFail($data['subject_id'] ?? 0);
        } elseif (isset($data['subject_id'])) {
            ComplexGuard::query()->findOrFail($data['subject_id']);
        }

        $unitId = DB::table('unit_user')->where('user_id', $user->id)->where('complex_id', $complex->id)->where('is_current', true)->value('unit_id');
        $write = fn (?string $path) => tap(new OperationReport([
            'user_id' => $user->id, 'unit_id' => $unitId, 'subject_type' => $data['subject_type'],
            'periodic_service_id' => $data['subject_type'] === OperationReport::SERVICE ? $data['subject_id'] : null,
            'complex_guard_id' => $data['subject_type'] === OperationReport::GUARD ? ($data['subject_id'] ?? null) : null,
            'topic' => $data['topic'], 'body' => $data['body'], 'occurred_on' => $data['occurred_on'],
            'attachment_path' => $path, 'attachment_name' => $file ? Uploads::safeOriginalName($file) : null,
        ]), function (OperationReport $report) use ($complex): void {
            $report->forceFill(['complex_id' => $complex->id, 'status' => ReportStatus::New])->save();
        });
        $report = $file ? Uploads::keepIf($file, 'operations/'.$complex->id, $write) : $write(null);

        $this->desk->notify($this->desk->managers($complex, $report->subject_type === OperationReport::SERVICE ? ManagerPermission::PeriodicServices : ManagerPermission::Guards), new OperationNotification($complex->id, 'report', 'گزارشِ مشکلِ تازه: '.$report->topic, $report->subject_type === OperationReport::SERVICE ? '/services/list' : '/guards/list'));

        return response()->json(['message' => 'گزارش ثبت شد و برای مدیران رفت.', 'id' => $report->id], 201);
    }

    /** رسیدگی با مدیر؛ ساکن پاسخ را در فهرستِ خودش و اعلان می‌بیند */
    public function respond(RespondOperationReportRequest $request, OperationReport $report): JsonResponse
    {
        $complex = $this->requireComplex();
        $data = $request->validated();
        $report->forceFill(['status' => $data['status'], 'response' => $data['response'] ?? $report->response, 'handled_by' => $request->user()->id, 'handled_at' => now()])->save();
        $this->desk->log($complex, 'report', $report->id, $request->user(), 'وضعیت: '.$report->status->label(), $data['response'] ?? null, true);

        if ($report->reporter !== null) {
            $this->desk->notify([$report->reporter], new OperationNotification($complex->id, 'report_status', 'گزارشِ شما «'.$report->status->label().'» شد: '.$report->topic, $report->subject_type === OperationReport::SERVICE ? '/services/list' : '/guards/list'));
        }

        return response()->json(['message' => 'گزارش به‌روز شد.']);
    }

    public function attachment(Request $request, OperationReport $report): Response
    {
        $complex = $this->requireComplex();
        abort_unless($report->attachment_path !== null && ($report->user_id === $request->user()->id || $this->desk->canManage($complex, $request->user(), ManagerPermission::PeriodicServices, ManagerPermission::Guards)), 404);

        return Uploads::serveAttachment((string) $report->attachment_path, 'image', $report->attachment_name);
    }
}
