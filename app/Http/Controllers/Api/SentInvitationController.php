<?php

namespace App\Http\Controllers\Api;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\BulkInviteRequest;
use App\Http\Requests\ImportInvitationsRequest;
use App\Http\Resources\InvitationPresenter;
use App\Models\Complex;
use App\Models\ComplexInvitation;
use App\Models\ComplexMembership;
use App\Services\Account\BulkInvitations;
use App\Services\Account\ComplexMembers;
use App\Services\Account\Membership;
use App\Services\Account\PhoneSheet;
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
        $complex = Complex::query()->findOrFail($this->requireComplex()->id);
        $complexId = $complex->id;
        $requests = $request->query('kind') === 'requests';
        $cleared = $requests ? $complex->requests_history_cleared_at : $complex->invites_history_cleared_at;
        $status = (string) $request->query('status', '');

        $page = ComplexInvitation::query()->where('complex_id', $complexId)
            ->where('direction', $requests ? ComplexInvitation::REQUEST : ComplexInvitation::INVITE)
            // درخواست با شماره‌ی مدیر تا پیش از تأیید مالِ داشبوردِ اولیه‌ی اوست، نه سابقه‌ی این مجتمع
            ->when($requests, fn ($q) => $q->where(fn ($w) => $w->whereNull('recipient_id')->orWhere('status', ComplexInvitation::ACCEPTED)))
            ->with(['unit:id,unit_number', 'inviter:id,name', 'user:id,name'])
            // «پاک کردن تاریخچه»: ردیفِ بسته‌ی پیش از آن دیده نمی‌شود؛ آن‌چه هنوز در انتظار است تاریخچه نیست
            ->when($cleared !== null, fn ($q) => $q->where(fn ($w) => $w->where('created_at', '>', $cleared)->orWhere(fn ($o) => $requests ? $o->pending() : $o->live())))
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

    /** «پاک کردن تاریخچه» (۱۶/۶): فقط نما. ردیف‌ها و لاگِ ممیزی می‌مانند، و خودِ پاک‌کردن هم ثبت می‌شود. */
    public function clearHistory(Request $request): JsonResponse
    {
        $column = $request->query('kind') === 'requests' ? 'requests_history_cleared_at' : 'invites_history_cleared_at';
        $complex = Complex::query()->findOrFail($this->requireComplex()->id);
        $complex->forceFill([$column => now()])->save();
        Audit::log('invitation.history_cleared', 'پاک‌کردن نمای تاریخچه‌ی دعوت', $complex, ['kind' => $column === 'requests_history_cleared_at' ? 'requests' : 'invites']);

        return response()->json(['message' => 'تاریخچه پاک شد.']);
    }

    /** پیش‌نمایشِ فایلِ اکسل: شماره‌ها خوانده می‌شوند و هیچ دعوتی ساخته نمی‌شود؛ ارسال با تأییدِ مدیر از `bulk` */
    public function import(ImportInvitationsRequest $request, PhoneSheet $sheet): JsonResponse
    {
        $complex = $this->requireComplex();
        $file = $request->file('file');
        $read = $sheet->read((string) $file->getRealPath(), $file->getClientOriginalExtension());
        $members = ComplexMembers::query($complex->id, ComplexMembership::ROLES, withSuspended: true)
            ->whereIn('users.phone', $read['phones'])->pluck('users.phone')->all();
        $ready = array_values(array_diff($read['phones'], $members));

        return response()->json([
            'phones' => array_slice($ready, 0, BulkInvitations::MAX_IMPORT),
            'alreadyMembers' => array_values($members),
            'duplicates' => $read['duplicates'],
            'unreadable' => $read['unreadable'],
            // بیش از سقفِ یک ارسال: مدیر باید بداند چند تا ماند، نه این‌که بی‌صدا بیفتند
            'leftOut' => max(0, count($ready) - BulkInvitations::MAX_IMPORT),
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
        /** @var list<array{phone: string, role?: string, unit_id?: int|string|null}> $rows */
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

        Audit::log('invitation.revoked', 'ابطال دعوت', $invitation, ['phone' => $invitation->phone]);

        return response()->json(['message' => 'دعوت باطل شد؛ لینکش دیگر کار نمی‌کند.']);
    }
}
