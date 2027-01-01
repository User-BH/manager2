<?php

namespace App\Http\Controllers\Api\System;

use App\Enums\ComplexType;
use App\Enums\UserRole;
use App\Http\Controllers\Api\ComplexInformationController;
use App\Http\Controllers\Api\UnitInformationController;
use App\Http\Controllers\Controller;
use App\Http\Resources\ProfileResource;
use App\Models\Complex;
use App\Models\ComplexMembership;
use App\Models\User;
use App\Services\Units\UnitDeclarations;
use App\Support\Audit;
use App\Support\Jalali;
use App\Support\SearchTerm;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * «نمای کلی» ِ یک مجتمع و یک کاربر برای سوپر ادمین («جزئیات ۷»، بندهای ۲ و ۳). فقط خواندن، از همان داده و همان فرمی که مدیر و واحد در
 * داشبوردِ خودشان می‌بینند. رمزِ عبور درهم‌ریخته ذخیره می‌شود و هیچ‌کس، حتی سوپر ادمین، نمی‌بیندش؛ فقط گفته می‌شود ثبت شده یا نه. هر مشاهده
 * ردِ audit دارد.
 */
class AccountDetailController extends Controller
{
    /** سربرگِ نمای کلیِ مجتمع؛ خودِ اطلاعات در دو کارتِ زیرش است */
    public function complex(int $complex): JsonResponse
    {
        $row = $this->find($complex);

        return response()->json([
            'id' => $row->id,
            'name' => $row->name,
            'typeLabel' => $row->type->label(),
            'isSuspended' => ! $row->is_active,
            'isClosed' => $row->closed_at !== null,
            'suspensionReason' => $row->suspension_reason,
            'createdAt' => $row->created_at ? Jalali::date($row->created_at) : null,
        ]);
    }

    /** کارتِ «اطلاعات مجتمع»: همان فرمِ داشبوردِ مدیر */
    public function complexInformation(int $complex, ComplexInformationController $form): JsonResponse
    {
        $row = $this->find($complex);
        Audit::log('system.complex_viewed', 'مشاهده‌ی اطلاعات مجتمع', $row, [], $row->id);

        return response()->json($form->payload($row));
    }

    /**
     * کارتِ «اطلاعات واحدها»: مدیرانِ اصلی و بعد واحدها به ترتیبِ شماره؛ مالک و مستأجر هر کدام یک ردیف. عضوی که هنوز به واحدی وصل
     * نشده در انتها می‌آید.
     */
    public function people(Request $request, int $complex): JsonResponse
    {
        $row = $this->find($complex);
        $filter = (string) $request->query('filter', '');
        $managers = $filter === '' || $filter === 'managers';
        $residents = $filter !== 'managers';

        $query = DB::query()->fromSub($this->managers($row->id)->when(! $managers, fn (Builder $q) => $q->whereRaw('0 = 1'))
            ->unionAll($this->residents($row->id)->when(! $residents, fn (Builder $q) => $q->whereRaw('0 = 1'))), 'people')
            ->when($filter === 'owners', fn (Builder $q) => $q->where('role', UserRole::Owner->value))
            ->when($filter === 'tenants', fn (Builder $q) => $q->where('role', UserRole::Tenant->value));
        SearchTerm::people($query, [
            'name' => 'people.name', 'phone' => 'people.phone', 'unit' => 'people.unit_number', 'role' => 'people.role',
            'labels' => [UserRole::ComplexAdmin->value => 'مدیر', UserRole::Owner->value => 'مالک', UserRole::Tenant->value => 'مستأجر'],
        ], (string) $request->query('q', ''));

        $page = $query->orderBy('section')->orderByRaw('unit_number is null, unit_number + 0, length(unit_number), unit_number')
            ->orderBy('role')->orderBy('name')->orderBy('user_id')->paginate(30);

        return response()->json([
            'data' => array_map(fn (object $p): array => [
                'key' => $p->section.':'.$p->user_id.':'.$p->unit_id,
                'userId' => (int) $p->user_id,
                'name' => $p->name,
                'phone' => $p->phone,
                'role' => $p->role,
                'roleLabel' => match ($p->role) {
                    UserRole::ComplexAdmin->value => 'مدیر',
                    UserRole::Owner->value => 'مالک',
                    default => 'مستأجر',
                },
                'unitNumber' => $p->unit_number,
            ], array_values($page->items())),
            'meta' => ['currentPage' => $page->currentPage(), 'lastPage' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    /** «نمای کلی» ِ یک واحد: همان فرمِ «اطلاعات واحد» که مالک یا مستأجر پر کرده */
    public function unitInformation(int $complex, int $user, UnitInformationController $form, UnitDeclarations $declarations): JsonResponse
    {
        $row = $this->find($complex);
        abort_unless(ComplexMembership::withoutGlobalScopes()->live()->where('complex_id', $row->id)->where('user_id', $user)->exists(), 404);
        $person = User::withoutGlobalScopes()->findOrFail($user);
        Audit::log('system.unit_viewed', 'مشاهده‌ی اطلاعات واحد «'.$person->name.'»', $person, [], $row->id);

        return response()->json([...$form->minePayload($person, $row, $declarations), 'person' => ['name' => $person->name, 'phone' => $person->phone]]);
    }

    public function member(int $user): JsonResponse
    {
        $row = User::withoutGlobalScopes()->findOrFail($user);
        Audit::log('system.member_viewed', 'مشاهده‌ی اطلاعات کاربر', $row);

        return response()->json([
            'profile' => (new ProfileResource($row))->toArray(request()),
            // خودِ رمز خواندنی نیست؛ فقط این‌که گذاشته یا نه
            'passwordSet' => $row->hasPasswordLogin() || $row->usesPassword(),
            'complexes' => DB::table('complex_memberships as cm')->join('complexes', 'complexes.id', '=', 'cm.complex_id')
                ->where('cm.user_id', $row->id)->whereIn('cm.status', ComplexMembership::LIVE)
                ->orderBy('complexes.name')->get(['cm.id', 'cm.complex_id', 'cm.role', 'cm.status', 'complexes.name', 'complexes.type'])
                ->map(fn (object $m): array => [
                    'id' => (int) $m->id,
                    'complexId' => (int) $m->complex_id,
                    'name' => $m->name,
                    'roleLabel' => UserRole::from($m->role)->label(),
                    'typeLabel' => ComplexType::from($m->type)->label(),
                    'isSuspended' => $m->status !== ComplexMembership::ACTIVE,
                ])->values(),
        ]);
    }

    private function managers(int $complex): Builder
    {
        return DB::table('complex_memberships as cm')->join('users', 'users.id', '=', 'cm.user_id')
            ->where('cm.complex_id', $complex)->whereIn('cm.status', ComplexMembership::LIVE)->where('cm.role', UserRole::ComplexAdmin->value)
            ->selectRaw('0 as section, users.id as user_id, users.name as name, users.phone as phone, cm.role as role, null as unit_id, null as unit_number');
    }

    private function residents(int $complex): Builder
    {
        return DB::table('complex_memberships as cm')->join('users', 'users.id', '=', 'cm.user_id')
            ->leftJoin('unit_user as uu', fn ($join) => $join->on('uu.user_id', '=', 'cm.user_id')->on('uu.complex_id', '=', 'cm.complex_id')->where('uu.is_current', true))
            ->leftJoin('units', 'units.id', '=', 'uu.unit_id')
            ->where('cm.complex_id', $complex)->whereIn('cm.status', ComplexMembership::LIVE)
            ->where(fn (Builder $q) => $q->whereIn('cm.role', [UserRole::Owner->value, UserRole::Tenant->value])->orWhereNotNull('uu.id'))
            // نسبت از خودِ واحد است؛ مدیری که مالکِ واحدی هم هست این‌جا «مالک» است
            ->selectRaw('1 as section, users.id as user_id, users.name as name, users.phone as phone, coalesce(uu.relation, cm.role) as role, units.id as unit_id, units.unit_number as unit_number');
    }

    private function find(int $complex): Complex
    {
        return Complex::withoutGlobalScopes()->findOrFail($complex);
    }
}
