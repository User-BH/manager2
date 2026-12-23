<?php

namespace App\Http\Controllers\Api;

use App\Enums\ManagerPermission;
use App\Http\Controllers\Controller;
use App\Http\Requests\PlanShiftsRequest;
use App\Http\Requests\RemoveReasonRequest;
use App\Http\Requests\SaveGuardRequest;
use App\Http\Requests\UpdateShiftRequest;
use App\Models\ComplexGuard;
use App\Models\GuardShift;
use App\Services\Operations\OperationsDesk;
use App\Services\Operations\ServiceSchedule;
use App\Support\Audit;
use App\Support\Jalali;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * نگهبانی و شیفت (۱۴/۶؛ سندِ مدیر ۱۹، سندِ واحد ۶۶–۷۰). دیدن برای هر عضو: نگهبانِ فعال و شیفت‌های برقرارِ امروز و آینده، و شماره
 * فقط اگر مدیر برای ساکنان باز گذاشته. نوشتن با «مدیریتِ عملیات». شیفتِ لغوشده برای ساکن نیست، برای مدیر با دلیلش هست.
 */
class GuardController extends Controller
{
    public function __construct(private readonly OperationsDesk $desk) {}

    public function index(Request $request): JsonResponse
    {
        $complex = $this->requireComplex();
        $manage = $this->desk->canManage($complex, $request->user(), ManagerPermission::Guards);
        $today = ServiceSchedule::today();

        $guards = ComplexGuard::query()->where('complex_id', $complex->id)
            ->when(! $manage, fn ($q) => $q->where('is_active', true))
            ->orderByDesc('is_active')->orderBy('name')->limit(200)->get();
        $shifts = GuardShift::query()->where('complex_id', $complex->id)
            ->when(! $manage, fn ($q) => $q->where('status', GuardShift::SCHEDULED))
            ->where('ends_at', '>=', ServiceSchedule::stored($today))
            ->where('starts_at', '<', ServiceSchedule::stored($today->addDays(31)))
            ->with('guardMember:id,name')->orderBy('starts_at')->limit(300)->get();

        return response()->json([
            'guards' => $guards->map(fn (ComplexGuard $g) => [
                'id' => $g->id,
                'name' => $g->name,
                'phone' => $manage || $g->show_phone ? $g->phone : null,
                'company' => $g->company,
                'title' => $g->title,
                'note' => $g->note,
                'isActive' => $g->is_active,
                ...($manage ? ['showPhone' => $g->show_phone] : []),
            ])->values(),
            'shifts' => $shifts->map(fn (GuardShift $s) => $this->presentShift($s))->values(),
            'can' => ['manage' => $manage, 'report' => in_array($request->user()->role->value, ['owner', 'tenant'], true)],
        ]);
    }

    public function store(SaveGuardRequest $request): JsonResponse
    {
        $complex = $this->requireComplex();
        $guard = new ComplexGuard([...$request->validated(), 'created_by' => $request->user()->id]);
        $guard->forceFill(['complex_id' => $complex->id])->save();
        $this->desk->log($complex, 'guard', $guard->id, $request->user(), 'ثبتِ نگهبان');
        Audit::log('guard.created', 'ثبتِ نگهبان', $guard);

        return response()->json(['message' => 'نگهبان ثبت شد.', 'id' => $guard->id], 201);
    }

    public function update(SaveGuardRequest $request, ComplexGuard $guard): JsonResponse
    {
        $guard->update($request->validated());
        $this->desk->log($this->requireComplex(), 'guard', $guard->id, $request->user(), 'ویرایشِ نگهبان');
        Audit::log('guard.updated', 'ویرایشِ نگهبان', $guard);

        return response()->json(['message' => 'نگهبان به‌روز شد.']);
    }

    /** غیرفعال‌سازی به‌جای حذف؛ شیفت‌های آینده‌اش خودکار لغو نمی‌شوند و مدیر می‌بیندشان */
    public function active(Request $request, ComplexGuard $guard): JsonResponse
    {
        $active = $request->boolean('active');
        $guard->forceFill(['is_active' => $active, 'deactivated_at' => $active ? null : now()])->save();
        $this->desk->log($this->requireComplex(), 'guard', $guard->id, $request->user(), $active ? 'فعال‌شدن' : 'غیرفعال‌شدن');

        return response()->json(['message' => $active ? 'نگهبان فعال شد.' : 'نگهبان غیرفعال شد و شیفت‌های آینده‌اش را بررسی کنید.']);
    }

    /** نتیجه‌ی هر روز جدا: تداخل یا تکرار فقط همان روز را رد می‌کند */
    public function plan(PlanShiftsRequest $request, ComplexGuard $guard): JsonResponse
    {
        abort_unless($guard->is_active, 422, 'این نگهبان غیرفعال است.');
        $results = $this->desk->planShifts($this->requireComplex(), $guard, $request->user(), $request->validated());
        $created = count(array_filter($results, fn (array $r) => $r['ok']));

        return response()->json([
            'message' => Jalali::digits((string) $created).' شیفت ثبت شد'.($created < count($results) ? ' و '.Jalali::digits((string) (count($results) - $created)).' روز انجام نشد.' : '.'),
            'results' => $results,
        ], $created > 0 ? 201 : 200);
    }

    public function updateShift(UpdateShiftRequest $request, GuardShift $shift): JsonResponse
    {
        $data = $request->validated();
        $this->desk->changeShift($this->requireComplex(), $shift, $request->user(), $data['date'], $data['start_time'], $data['end_time'], $data['post'] ?? null, $data['note'] ?? null);

        return response()->json(['message' => 'شیفت تغییر کرد.']);
    }

    public function cancelShift(RemoveReasonRequest $request, GuardShift $shift): JsonResponse
    {
        $this->desk->cancelShift($this->requireComplex(), $shift, $request->user(), (string) $request->validated('reason'));

        return response()->json(['message' => 'شیفت لغو شد و از تقویم بیرون رفت.']);
    }

    /** @return array<string, mixed> */
    private function presentShift(GuardShift $shift): array
    {
        $start = ServiceSchedule::local($shift->starts_at);
        $end = ServiceSchedule::local($shift->ends_at);

        return [
            'id' => $shift->id,
            'guardId' => $shift->complex_guard_id,
            'guardName' => $shift->guardMember->name ?? '—',
            'date' => $start->toDateString(),
            'dateLabel' => Jalali::date($start->toDateString()),
            'startTime' => $start->format('H:i'),
            'endTime' => $end->format('H:i'),
            'post' => $shift->post,
            'note' => $shift->note,
            'status' => $shift->status,
            'cancelReason' => $shift->cancel_reason,
        ];
    }
}
