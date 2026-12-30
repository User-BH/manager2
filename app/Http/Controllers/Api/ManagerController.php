<?php

namespace App\Http\Controllers\Api;

use App\Enums\ManagerPermission;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateManagerDutiesRequest;
use App\Http\Requests\UpdateManagerPermissionsRequest;
use App\Models\ComplexMembership;
use App\Models\User;
use App\Services\Account\ComplexMembers;
use App\Services\Account\ManagerAuthority;
use App\Services\Account\ProfilePhoto;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * «مدیران مجتمع» (مرحلهٔ ۱۶ · فاز ۷): کارتِ اول برای همه‌ی اعضا (`index`)، کارتِ دوم — تعیینِ مدیرِ اصلی و فرعی — فقط برای
 * مدیرِ اصلی. مدیر از میانِ **اعضای همین مجتمع** برگزیده می‌شود، نه با شماره‌ی تازه.
 */
class ManagerController extends Controller
{
    /** «۲»، «۲ ب»، «۱۰»: اول عددِ واحد، بعد نوشته‌اش؛ عضوِ بی واحد آخر */
    private const UNIT_ORDER = 'CASE WHEN unit_number IS NULL THEN 1 ELSE 0 END, unit_number + 0, LENGTH(unit_number), unit_number';

    public function __construct(private readonly ManagerAuthority $authority) {}

    /** همان فهرستی که واحدها هم می‌بینند: مدیرانِ اصلی، سپس فرعی‌ها، با تواناییِ واقعی و شرحِ وظایف */
    public function index(Request $request): JsonResponse
    {
        $complex = $this->requireComplex();

        $managers = ComplexMembers::managers($complex->id)
            ->orderByRaw("case when cm.role = 'complex_admin' then 0 else 1 end")->orderBy('users.name')->orderBy('users.id')->get();

        return response()->json([
            'data' => $managers->map(fn (User $m): array => $this->present($m, $complex->founder_id))
                ->filter(fn (array $m): bool => $m['permissions'] !== [])->values(),
            'canManage' => $request->user()->isAdmin(),
        ]);
    }

    /**
     * نامزدهای مدیریتِ اصلی («جزئیات ۶»، بندِ ۶): اول مدیرانِ اصلی — نخستین مدیر، سپس بقیه به ترتیبِ مدیر شدن — و بعد همه‌ی
     * اعضا به ترتیبِ شماره‌ی واحد.
     */
    public function members(Request $request): JsonResponse
    {
        $founder = $this->requireComplex()->founder_id;
        $page = $this->people($request, ComplexMembership::ROLES)
            ->orderByRaw("case when users.id = ? then 0 when cm.role = 'complex_admin' then 1 else 2 end", [$founder ?? 0])
            ->orderByRaw("case when cm.role = 'complex_admin' then cm.primary_since end, case when cm.role = 'complex_admin' then cm.id end")
            ->orderByRaw(self::UNIT_ORDER)->orderBy('users.name')->orderBy('users.id')->paginate(20)->withQueryString();

        return response()->json([
            'data' => array_map(fn (User $u): array => [
                ...$this->person($u),
                'isPrimary' => $u->getAttribute('membership_role') === UserRole::ComplexAdmin->value,
                'isFounder' => $u->id === $founder,
                'unit' => $u->getAttribute('unit_number'),
                'roleLabel' => UserRole::from((string) $u->getAttribute('membership_role'))->label(),
                'isSelf' => $u->id === $request->user()->id,
            ], $page->items()),
            'meta' => ['currentPage' => $page->currentPage(), 'lastPage' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    /** نامزدهای مدیریتِ فرعی: همه‌ی مالک‌ها و مستأجرها به ترتیبِ واحد، با مجوزهای فعلی */
    public function unitMembers(Request $request): JsonResponse
    {
        $page = $this->people($request, [UserRole::Owner, UserRole::Tenant])
            ->orderByRaw(self::UNIT_ORDER)
            ->orderBy('users.name')->orderBy('users.id')->paginate(30)->withQueryString();

        return response()->json([
            'data' => array_map(fn (User $u): array => [
                ...$this->person($u),
                'unit' => $u->getAttribute('unit_number'),
                'roleLabel' => UserRole::from((string) $u->getAttribute('membership_role'))->label(),
                'permissions' => self::permissionsOf($u),
            ], $page->items()),
            'permissionOptions' => array_map(fn (ManagerPermission $p): array => [
                'value' => $p->value, 'label' => $p->label(), 'description' => $p->description(),
            ], ManagerPermission::cases()),
            'meta' => ['currentPage' => $page->currentPage(), 'lastPage' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    public function promote(Request $request, User $manager): JsonResponse
    {
        $this->authorize('appointManager', $manager);
        $this->authority->promote($request->user(), $manager, $this->requireComplex());

        return response()->json(['message' => "{$manager->name} مدیر اصلی مجتمع شد."]);
    }

    public function demote(Request $request, User $manager): JsonResponse
    {
        $this->authorize('appointManager', $manager);
        $this->authority->demote($request->user(), $manager, $this->requireComplex());

        if ($manager->is($request->user())) {
            return response()->json(['message' => 'از مدیریت مجتمع خارج شدید؛ داشبورد شما حالا داشبورد واحد است.']);
        }

        return response()->json(['message' => "{$manager->name} دیگر مدیر اصلی نیست و داشبورد واحد دارد."]);
    }

    /** مجوزهای مدیرِ فرعی — اثرِ فوری در درخواستِ بعدیِ او؛ فهرستِ خالی یعنی خارج از مدیریت */
    public function permissions(UpdateManagerPermissionsRequest $request, User $manager): JsonResponse
    {
        $this->authorize('appointManager', $manager);
        $complex = $this->requireComplex();
        $this->authority->setPermissions($request->user(), $manager, $complex, $request->validated('permissions') ?? []);
        $permissions = $this->authority->permissionsOf($manager, $complex->id);

        return response()->json([
            'message' => $permissions === [] ? "{$manager->name} دیگر مدیر فرعی نیست." : "دسترسی‌های {$manager->name} ثبت شد.",
            'permissions' => $permissions,
        ]);
    }

    public function duties(UpdateManagerDutiesRequest $request, User $manager): JsonResponse
    {
        $this->authorize('appointManager', $manager);
        $this->authority->setDuties($request->user(), $manager, $this->requireComplex(), $request->validated('duties'));

        return response()->json(['message' => 'شرح وظایف ثبت شد.']);
    }

    /** @param  list<UserRole>  $roles */
    private function people(Request $request, array $roles)
    {
        $complex = $this->requireComplex();
        $unitSql = ComplexMembers::unitNumberSql('users.id', 'cm.complex_id');

        $people = ComplexMembers::query($complex->id, $roles)
            ->where('users.is_active', true)
            ->selectRaw($unitSql.' as unit_number');

        return ComplexMembers::search($people, $request->string('search')->value());
    }

    /** @return array<string, mixed> */
    private function person(User $user): array
    {
        return ['id' => $user->id, 'name' => $user->name, 'phone' => $user->phone, 'avatarUrl' => ProfilePhoto::url($user)];
    }

    /** @return array<string, mixed> */
    private function present(User $manager, ?int $founder): array
    {
        $primary = $manager->getAttribute('membership_role') === UserRole::ComplexAdmin->value;

        return [
            ...$this->person($manager),
            'isPrimary' => $primary,
            'isFounder' => $founder === $manager->id,
            'roleLabel' => $primary ? 'مدیر اصلی' : 'مدیر فرعی',
            'isActive' => (bool) $manager->is_active,
            'permissions' => array_map(fn (string $key): array => [
                'label' => ManagerPermission::from($key)->label(), 'description' => ManagerPermission::from($key)->description(),
            ], self::permissionsOf($manager)),
            'duties' => $manager->getAttribute('membership_duties'),
        ];
    }

    /** @return list<string> */
    private static function permissionsOf(User $member): array
    {
        return ManagerAuthority::granted(
            UserRole::from((string) $member->getAttribute('membership_role')),
            json_decode((string) $member->getAttribute('membership_permissions'), true),
        );
    }
}
