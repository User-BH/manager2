<?php

namespace App\Http\Controllers\Api\System;

use App\Http\Controllers\Controller;
use App\Http\Requests\ReviewSettlementAccountRequest;
use App\Models\SettlementAccount;
use App\Services\Payment\SettlementAccounts;
use App\Support\Jalali;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * بررسیِ حساب‌های تسویه‌ی تسهیم در پنلِ سوپر ادمین (۲۰۲۶-۱۰-۳۱): در انتظار اول، سپس بقیه.
 */
class SettlementAccountController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $status = in_array($request->query('status'), SettlementAccount::STATUSES, true) ? $request->query('status') : null;

        $accounts = SettlementAccount::query()
            ->with(['complex:id,name', 'submitter:id,name,phone,role', 'reviewer:id,name,role'])
            ->when($status, fn ($q) => $q->where('status', $status))
            ->orderByRaw('CASE WHEN status = ? THEN 0 ELSE 1 END', [SettlementAccount::PENDING])
            ->latest('submitted_at')
            ->limit(200)
            ->get();

        return response()->json([
            'data' => $accounts->map(fn (SettlementAccount $a) => $this->present($a))->values(),
            'counts' => SettlementAccount::query()->selectRaw('status, COUNT(*) as total')->groupBy('status')
                ->pluck('total', 'status'),
        ]);
    }

    public function approve(ReviewSettlementAccountRequest $request, SettlementAccount $account, SettlementAccounts $accounts): JsonResponse
    {
        $account = $accounts->approve($account, Auth::user(), $request->validated('note'));

        return response()->json([
            'message' => 'حساب تأیید شد؛ پرداخت اینترنتی قبض این مجتمع باز است.',
            'account' => $this->present($account),
        ]);
    }

    public function reject(ReviewSettlementAccountRequest $request, SettlementAccount $account, SettlementAccounts $accounts): JsonResponse
    {
        $account = $accounts->reject($account, Auth::user(), (string) $request->validated('note'));

        return response()->json(['message' => 'حساب رد شد.', 'account' => $this->present($account)]);
    }

    public function suspend(ReviewSettlementAccountRequest $request, SettlementAccount $account, SettlementAccounts $accounts): JsonResponse
    {
        $account = $accounts->suspend($account, Auth::user(), (string) $request->validated('note'));

        return response()->json([
            'message' => 'حساب معلق شد؛ پرداخت اینترنتی قبض برای این مجتمع غیرفعال است.',
            'account' => $this->present($account),
        ]);
    }

    /** @return array<string, mixed> */
    private function present(SettlementAccount $account): array
    {
        $account->loadMissing(['complex:id,name', 'submitter:id,name,phone,role', 'reviewer:id,name,role']);

        return [
            'id' => $account->id,
            'complexName' => $account->complex?->name,
            'iban' => $account->iban,
            'holderName' => $account->holder_name,
            'status' => $account->status,
            'statusLabel' => $account->statusLabel(),
            'submittedBy' => $account->submitter?->name,
            'submittedByPhone' => $account->submitter?->phone,
            'submittedAt' => $account->submitted_at ? Jalali::dateTime($account->submitted_at) : null,
            // فقط دو مدیرِ کل این صفحه را می‌بینند: نامِ خودِ تصمیم‌گیرنده (همان قاعده‌ی «فعالیتِ مدیران»)، نه «تیم ساکنا»
            'reviewedBy' => $account->reviewer?->name,
            'reviewedAt' => $account->reviewed_at ? Jalali::dateTime($account->reviewed_at) : null,
            'reviewNote' => $account->review_note,
        ];
    }
}
