<?php

namespace App\Http\Controllers\Api\System;

use App\Enums\ManagerPermission;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\AccountRecoveryRequest;
use App\Models\AuditLog;
use App\Models\Backup;
use App\Models\Complex;
use App\Models\ComplexMembership;
use App\Models\SettlementAccount;
use App\Models\Subscription;
use App\Models\SupportTicket;
use App\Models\Unit;
use App\Models\User;
use App\Support\Audit;
use App\Support\Iban;
use App\Support\Jalali;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * صفحه‌های جزئیاتِ مجتمع و حساب برای سوپر ادمین (۱۴/۹؛ سند ۱۴–۱۵، ۱۸). فقط خواندن از داده‌ی canonical؛ هیچ عددی جدا نگه داشته نمی‌شود. شبا پوشیده است، پیام‌های
 * خصوصی و رمز هرگز نمی‌آیند و دیدنِ جزئیات حقِ تغییرِ نقش نمی‌دهد. هر مشاهده ردِ audit دارد.
 */
class AccountDetailController extends Controller
{
    public function complex(Request $request, int $complex): JsonResponse
    {
        $row = Complex::withoutGlobalScopes()->findOrFail($complex);
        Audit::log('system.complex_viewed', 'مشاهده‌ی جزئیاتِ مجتمع', $row, [], $row->id);

        $units = Unit::withoutGlobalScopes()->where('complex_id', $row->id);
        $occupied = DB::table('unit_user')->where('complex_id', $row->id)->where('is_current', true)->distinct()->count('unit_id');
        $unitTotal = (clone $units)->count();

        $managers = DB::table('complex_memberships as cm')->join('users', 'users.id', '=', 'cm.user_id')
            ->where('cm.complex_id', $row->id)
            ->where(fn ($q) => $q->where('cm.role', UserRole::ComplexAdmin->value)->orWhereNotNull('cm.permissions'))
            ->orderByRaw("case when cm.role = 'complex_admin' then 0 else 1 end")->orderBy('cm.started_at')
            ->get(['users.id', 'users.name', 'users.phone', 'users.is_active', 'users.last_seen_at', 'cm.status', 'cm.role', 'cm.permissions', 'cm.started_at', 'cm.ended_at']);

        $settlement = SettlementAccount::withoutGlobalScopes()->where('complex_id', $row->id)->latest('id')->first();
        $subscriptions = Subscription::withoutGlobalScopes()->where('complex_id', $row->id)->with('planRef:id,name')->latest('id')->limit(30)->get();

        return response()->json([
            'identity' => [
                'id' => $row->id,
                'name' => $row->name,
                'brandName' => $row->brand_name,
                'typeLabel' => $row->type->label(),
                'address' => $row->address,
                'city' => $row->city,
                'province' => $row->province,
                'postalCode' => $row->postal_code,
                'description' => $row->description,
                'facilities' => $row->facilities ?? [],
                'isActive' => (bool) $row->is_active,
                'suspensionReason' => $row->suspension_reason,
                'isComplete' => $row->information_completed_at !== null,
                'createdAt' => $row->created_at ? Jalali::dateTime($row->created_at) : null,
            ],
            'structure' => [
                'buildings' => DB::table('buildings')->where('complex_id', $row->id)->count(),
                'blocks' => (clone $units)->whereNotNull('block')->where('block', '!=', '')->distinct()->count('block'),
                'floors' => (clone $units)->max('floor'),
                'units' => $unitTotal,
                'occupied' => $occupied,
                'vacant' => max(0, $unitTotal - $occupied),
                'structure' => $row->structure,
                'commonAreas' => $row->common_areas,
                'members' => DB::table('complex_memberships')->where('complex_id', $row->id)->where('status', ComplexMembership::ACTIVE)->count(),
            ],
            'managers' => $managers->map(fn ($m) => [
                'id' => $m->id,
                'name' => $m->name,
                'phone' => $m->phone,
                'accountActive' => (bool) $m->is_active,
                'isPrimary' => $m->role === UserRole::ComplexAdmin->value,
                'status' => $m->status,
                'startedAt' => $m->started_at ? Jalali::dateTime($m->started_at) : null,
                'endedAt' => $m->ended_at ? Jalali::dateTime($m->ended_at) : null,
                'lastSeenAt' => $m->last_seen_at ? Jalali::dateTime($m->last_seen_at) : null,
                'permissions' => $m->role === UserRole::ComplexAdmin->value ? ['همه‌ی مجوزها'] : self::permissionLabels($m->permissions),
            ])->values(),
            'subscriptions' => $subscriptions->map(fn (Subscription $s) => [
                'id' => $s->id,
                'plan' => $s->planLabel(),
                'statusLabel' => $s->statusLabel(),
                'amount' => (float) $s->amount,
                'startsAt' => $s->starts_at ? Jalali::date($s->starts_at) : null,
                'endsAt' => $s->ends_at ? Jalali::date($s->ends_at) : null,
                'paidAt' => $s->paid_at ? Jalali::dateTime($s->paid_at) : null,
                'reference' => $s->ref_id,
            ])->values(),
            // شبا فقط پوشیده؛ تغییرش مسیرِ بررسیِ خودش را دارد (سند ۱۴.۶)
            'settlement' => $settlement ? [
                'holder' => $settlement->holder_name,
                'iban' => Iban::masked($settlement->iban),
                'status' => $settlement->status,
                'submittedAt' => $settlement->submitted_at ? Jalali::dateTime($settlement->submitted_at) : null,
            ] : null,
            'backups' => Backup::withoutGlobalScopes()->where('complex_id', $row->id)->count(),
            'history' => AuditLog::query()->where('complex_id', $row->id)->with('user:id,name')->latest('id')->limit(40)->get()
                ->map(fn (AuditLog $a) => self::auditRow($a))->values(),
        ]);
    }

    /** فهرستِ صفحه‌بندی‌شده‌ی واحدها با ساکنانِ جاری (سند ۱۴.۴) */
    public function complexUnits(Request $request, int $complex): JsonResponse
    {
        $row = Complex::withoutGlobalScopes()->findOrFail($complex);
        $term = trim((string) $request->query('q', ''));

        $page = Unit::withoutGlobalScopes()->where('complex_id', $row->id)
            ->when($term !== '', fn ($q) => $q->where('unit_number', 'like', '%'.addcslashes($term, '%_\\').'%'))
            ->with(['residents' => fn ($q) => $q->withoutGlobalScopes()->select('users.id', 'users.name')])
            ->orderByRaw('length(unit_number), unit_number')->paginate(20);

        return response()->json([
            'data' => collect($page->items())->map(fn (Unit $u) => [
                'id' => $u->id,
                'number' => $u->unit_number,
                'block' => $u->block,
                'floor' => $u->floor,
                'area' => $u->area,
                'type' => $u->unit_type,
                'rooms' => $u->rooms_count,
                'parking' => $u->parking_numbers,
                'storage' => $u->storage_numbers,
                'occupancy' => $u->occupancy_status?->value,
                'isComplete' => $u->information_completed_at !== null,
                'residents' => $u->residents->map(fn (User $r) => [
                    'id' => $r->id,
                    'name' => $r->name,
                    'relation' => self::relationLabel($r->pivot->relation ?? null),
                    'isCurrent' => (bool) ($r->pivot->is_current ?? false),
                ])->sortByDesc('isCurrent')->values(),
            ])->values(),
            'meta' => ['currentPage' => $page->currentPage(), 'lastPage' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    public function member(int $user): JsonResponse
    {
        $row = User::withoutGlobalScopes()->findOrFail($user);
        Audit::log('system.member_viewed', 'مشاهده‌ی جزئیاتِ حساب', $row);

        $memberships = ComplexMembership::query()->withoutGlobalScopes()->where('user_id', $row->id)->with(['complex' => fn ($q) => $q->withoutGlobalScopes()->select('id', 'name')])->latest('started_at')->get();
        $units = DB::table('unit_user')->join('units', 'units.id', '=', 'unit_user.unit_id')->join('complexes', 'complexes.id', '=', 'unit_user.complex_id')
            ->where('unit_user.user_id', $row->id)->orderByDesc('unit_user.is_current')->orderByDesc('unit_user.id')->limit(50)
            ->get(['units.unit_number', 'complexes.name as complex', 'unit_user.relation', 'unit_user.is_current', 'unit_user.start_date', 'unit_user.end_date']);

        return response()->json([
            'profile' => [
                'id' => $row->id,
                'name' => $row->name,
                'phone' => $row->phone,
                'username' => $row->getAttribute('username'),
                'roleLabel' => $row->role->label(),
                'isActive' => (bool) $row->is_active,
                'phoneVerified' => $row->getAttribute('phone_verified_at') !== null,
                'createdAt' => $row->created_at ? Jalali::dateTime($row->created_at) : null,
                'lastSeenAt' => $row->getAttribute('last_seen_at') ? Jalali::dateTime($row->getAttribute('last_seen_at')) : null,
            ],
            'memberships' => $memberships->map(fn (ComplexMembership $m) => [
                'id' => $m->id,
                'complexId' => $m->complex_id,
                'complex' => $m->complex?->name,
                'roleLabel' => $m->role->label(),
                'status' => $m->status,
                'isPrimary' => $m->role === UserRole::ComplexAdmin,
                'isCurrent' => $m->status !== ComplexMembership::ENDED,
                'startedAt' => Jalali::dateTime($m->started_at),
                'endedAt' => $m->ended_at ? Jalali::dateTime($m->ended_at) : null,
                'endReason' => $m->end_reason,
            ])->values(),
            'units' => $units->map(fn ($u) => [
                'unit' => $u->unit_number,
                'complex' => $u->complex,
                'relation' => self::relationLabel($u->relation),
                'isCurrent' => (bool) $u->is_current,
                'from' => $u->start_date ? Jalali::date($u->start_date) : null,
                'to' => $u->end_date ? Jalali::date($u->end_date) : null,
            ])->values(),
            'recoveries' => AccountRecoveryRequest::query()->where('user_id', $row->id)->latest('id')->limit(10)->get(['id', 'status', 'created_at'])
                ->map(fn (AccountRecoveryRequest $r) => ['id' => $r->id, 'status' => $r->status, 'createdAt' => $r->created_at ? Jalali::dateTime($r->created_at) : null])->values(),
            'tickets' => SupportTicket::query()->where('user_id', $row->id)->latest('id')->limit(20)->get(['id', 'title', 'status', 'created_at'])
                ->map(fn (SupportTicket $t) => ['id' => $t->id, 'title' => $t->title, 'statusLabel' => $t->status->label()])->values(),
            'history' => AuditLog::query()->where('subject_type', User::class)->where('subject_id', $row->id)->with('user:id,name')->latest('id')->limit(30)->get()
                ->map(fn (AuditLog $a) => self::auditRow($a))->values(),
        ]);
    }

    /** @return array<string, mixed> */
    private static function auditRow(AuditLog $a): array
    {
        return [
            'id' => $a->id,
            'action' => $a->action,
            'description' => $a->description,
            'actor' => $a->user?->name,
            'at' => $a->created_at ? Jalali::dateTime($a->created_at) : null,
            'requestId' => $a->getAttribute('request_id'),
        ];
    }

    /** @return list<string> */
    private static function permissionLabels(?string $stored): array
    {
        $values = json_decode((string) $stored, true);

        return is_array($values)
            ? array_values(array_filter(array_map(fn ($v) => ManagerPermission::tryFrom((string) $v)?->label(), $values)))
            : [];
    }

    private static function relationLabel(mixed $relation): string
    {
        $value = $relation instanceof \BackedEnum ? $relation->value : $relation;

        return $value === 'owner' ? 'مالک' : ($value === 'tenant' ? 'مستأجر' : '—');
    }
}
