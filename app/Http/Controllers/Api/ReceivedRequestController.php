<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ApproveReceivedRequest;
use App\Http\Requests\BulkApproveReceivedRequest;
use App\Http\Requests\BulkRejectJoinRequestsRequest;
use App\Models\ComplexInvitation;
use App\Services\Account\JoinRequests;
use App\Support\Audit;
use App\Support\Jalali;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;

/**
 * درخواست‌های عضویتی که با شماره‌ی خودِ این مدیر فرستاده شده‌اند — در داشبوردِ اولیه‌ی او («جزئیات ۱»، بندِ ۱۰).
 *
 * صاحبِ درخواست **حساب** است، نه مجتمع: مدیر در هر داشبوردی که باشد همان فهرست را دارد و هنگامِ تأیید می‌گوید متقاضی به
 * کدام مجتمعش برود. مجتمع از عضویتِ فعالِ خودِ او در لحظه‌ی تأیید سنجیده می‌شود، نه از ورودی.
 */
class ReceivedRequestController extends Controller
{
    public function __construct(private readonly JoinRequests $requests) {}

    public function index(): JsonResponse
    {
        $manager = Auth::user();

        return response()->json([
            'data' => ComplexInvitation::query()->withoutGlobalScopes()->receivedBy($manager)
                ->with(['user' => fn ($q) => $q->withoutGlobalScopes()->select('id', 'name', 'phone')])
                ->latest('id')->limit(100)->get()
                ->map(fn (ComplexInvitation $r) => [
                    'id' => $r->id,
                    'name' => $r->user?->name,
                    'phone' => $r->user?->phone,
                    'createdAt' => $r->created_at?->toIso8601String(),
                ])->values(),
            'complexes' => $this->requests->destinations($manager),
        ]);
    }

    public function approve(ApproveReceivedRequest $request, int $invitation): JsonResponse
    {
        $data = $request->validated();
        $row = $this->mine($invitation);
        $complex = $this->requests->approveAsRecipient(Auth::user(), $row, isset($data['complex_id']) ? (int) $data['complex_id'] : null);

        Audit::log('join_request.approved', 'تایید درخواست پیوستن', $row, ['complex_id' => $complex->id, 'channel' => 'manager_phone']);

        return response()->json(['message' => 'به «'.$complex->name.'» اضافه شد.']);
    }

    public function reject(int $invitation): JsonResponse
    {
        $row = $this->mine($invitation);
        $this->requests->rejectAsRecipient($row);

        Audit::log('join_request.rejected', 'رد درخواست پیوستن', $row, ['channel' => 'manager_phone']);

        return response()->json(['message' => 'درخواست رد شد.']);
    }

    /** تأییدِ چند درخواست به یک مجتمع؛ نتیجه‌ی هر کدام جدا («جزئیات ۳»، بندِ ۳) */
    public function bulkApprove(BulkApproveReceivedRequest $request): JsonResponse
    {
        $manager = Auth::user();
        $complexId = $request->validated('complex_id');
        $outcome = $this->requests->answerMany($manager, $this->ids($request), function (ComplexInvitation $row) use ($manager, $complexId): void {
            $complex = $this->requests->approveAsRecipient($manager, $row, $complexId === null ? null : (int) $complexId);
            Audit::log('join_request.approved', 'تایید درخواست پیوستن', $row, ['complex_id' => $complex->id, 'channel' => 'manager_phone', 'bulk' => true]);
        });

        return $this->bulkResponse($outcome, 'تأیید');
    }

    public function bulkReject(BulkRejectJoinRequestsRequest $request): JsonResponse
    {
        $outcome = $this->requests->answerMany(Auth::user(), $this->ids($request), function (ComplexInvitation $row): void {
            $this->requests->rejectAsRecipient($row);
            Audit::log('join_request.rejected', 'رد درخواست پیوستن', $row, ['channel' => 'manager_phone', 'bulk' => true]);
        });

        return $this->bulkResponse($outcome, 'رد');
    }

    /** @return list<int> */
    private function ids(BulkRejectJoinRequestsRequest $request): array
    {
        return array_map('intval', array_values($request->validated('ids')));
    }

    /** @param  array{results: list<array<string, mixed>>, succeeded: int, failed: int}  $outcome */
    private function bulkResponse(array $outcome, string $verb): JsonResponse
    {
        return response()->json([
            ...$outcome,
            'message' => Jalali::digits((string) $outcome['succeeded']).' درخواست '.$verb.' شد'
                .($outcome['failed'] > 0 ? ' و '.Jalali::digits((string) $outcome['failed']).' مورد انجام نشد.' : '.'),
        ]);
    }

    /** درخواستِ دیگری همان پاسخِ «نیست» را دارد */
    private function mine(int $id): ComplexInvitation
    {
        return ComplexInvitation::query()->withoutGlobalScopes()
            ->requests()->where('recipient_id', Auth::id())->findOrFail($id);
    }
}
