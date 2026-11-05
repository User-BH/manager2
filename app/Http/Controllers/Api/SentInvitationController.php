<?php

namespace App\Http\Controllers\Api;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\BulkInviteRequest;
use App\Http\Resources\InvitationPresenter;
use App\Models\ComplexInvitation;
use App\Services\Account\BulkInvitations;
use App\Services\Account\Membership;
use App\Support\Audit;
use App\Support\Jalali;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * دعوت‌های فرستاده‌ی مجتمعِ فعال — دیدن و ابطال (مرحلهٔ ۹ · فاز ۶، F7).
 *
 * فقط «در انتظار»ها؛ منقضی‌ها هم با برچسب دیده می‌شوند تا مدیر بداند باید
 * دوباره بفرستد. پیوند دوباره نشان داده نمی‌شود (توکنِ خام جایی نیست)؛ برای
 * پیوندِ تازه همان فرمِ «ساکن جدید» یا «مدیر جدید» دعوتِ قبلی را باطل و تازه
 * می‌سازد.
 */
class SentInvitationController extends Controller
{
    public function __construct(private readonly Membership $membership) {}

    public function index(Request $request): JsonResponse
    {
        $complexId = $this->requireComplex()->id;

        $roles = $request->query('kind') === 'managers'
            ? [UserRole::ComplexAdmin->value]
            : [UserRole::Owner->value, UserRole::Tenant->value];

        $invitations = ComplexInvitation::query()
            ->where('complex_id', $complexId)
            ->invites()
            ->pending()
            ->whereIn('role', $roles)
            ->with(['unit:id,unit_number'])
            ->latest()
            ->get();

        return response()->json([
            'data' => $invitations->map(fn (ComplexInvitation $i) => InvitationPresenter::forSender($i))->values(),
        ]);
    }

    /**
     * تاریخچه‌ی دعوت‌ها و درخواست‌ها (۱۴/۵؛ سندِ مدیر ۸.۱ و ۸.۸): ساخته‌شده، پذیرفته، منقضی، باطل، رد. سوابقِ همین مجتمع.
     */
    public function history(Request $request): JsonResponse
    {
        $complexId = $this->requireComplex()->id;
        $requests = $request->query('kind') === 'requests';
        $status = (string) $request->query('status', '');

        $page = ComplexInvitation::query()->where('complex_id', $complexId)
            ->where('direction', $requests ? ComplexInvitation::REQUEST : ComplexInvitation::INVITE)
            ->with(['unit:id,unit_number', 'inviter:id,name', 'user:id,name'])
            ->when($status === 'pending' && ! $requests, fn ($q) => $q->live())
            ->when($status === 'pending' && $requests, fn ($q) => $q->pending())
            // منقضی فقط دعوت است؛ درخواست تا تصمیمِ مدیر می‌ماند
            ->when($status === 'expired', fn ($q) => $q->pending()->where(fn ($w) => $w->whereNull('expires_at')->orWhere('expires_at', '<=', now())))
            ->when(in_array($status, [ComplexInvitation::ACCEPTED, ComplexInvitation::DECLINED, ComplexInvitation::REVOKED], true), fn ($q) => $q->where('status', $status))
            ->latest('id')->paginate(20);

        return response()->json([
            'data' => collect($page->items())->map(fn (ComplexInvitation $i) => InvitationPresenter::forHistory($i))->values(),
            'meta' => ['currentPage' => $page->currentPage(), 'lastPage' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    /** آنچه فرمِ دعوتِ چندشماره پیش از ارسال باید بداند (۸.۴) */
    public function bulkOptions(Request $request, BulkInvitations $bulk): JsonResponse
    {
        $reason = $bulk->smsBlocker($this->requireComplex(), $request->user());

        return response()->json(['maxRows' => BulkInvitations::MAX_ROWS, 'canSendSms' => $reason === null, 'smsBlockReason' => $reason]);
    }

    /** دعوت به چند شماره (۸.۴) — نتیجه‌ی هر شماره جدا؛ پیوندِ هر دعوت فقط در همین پاسخ */
    public function bulk(BulkInviteRequest $request, BulkInvitations $bulk): JsonResponse
    {
        /** @var list<array{phone: string, role: string, unit_id: int|string}> $rows */
        $rows = $request->validated('rows');
        $outcome = $bulk->invite($this->requireComplex(), $request->user(), $rows, $request->boolean('send_sms'));

        return response()->json([
            ...$outcome,
            'message' => Jalali::digits((string) $outcome['invited']).' دعوت ساخته شد'
                .($outcome['failed'] > 0 ? ' و '.Jalali::digits((string) $outcome['failed']).' ردیف انجام نشد.' : '.'),
        ]);
    }

    public function destroy(ComplexInvitation $invitation): JsonResponse
    {
        /*
         * ۴۰۴ برای دعوتِ مجتمعِ دیگر — همان قاعده‌ی `JoinRequestController`:
         * وجودِ یک دعوت هم اطلاعات است.
         */
        abort_unless(
            $invitation->complex_id === $this->requireComplex()->id
                && $invitation->direction === ComplexInvitation::INVITE,
            404,
        );

        $this->membership->revoke($invitation);

        Audit::log('invitation.revoked', 'ابطالِ دعوت', $invitation, ['phone' => $invitation->phone]);

        return response()->json(['message' => 'دعوت باطل شد؛ پیوندش دیگر کار نمی‌کند.']);
    }
}
