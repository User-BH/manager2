<?php

namespace App\Http\Controllers\Api;

use App\Enums\ManagerPermission;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Account\ComplexMembers;
use App\Services\Account\ProfilePhoto;
use Illuminate\Http\JsonResponse;

/**
 * «مدیرانِ مجتمع» برای ساکن (۱۴/۵؛ سندِ واحد ۲۵–۲۸) — فقط‌خواندنی: مدیرِ اصلی و مدیرانِ فرعی با مجوزهای واقعی‌شان به زبانِ
 * ساده، از همان عضویت و همان `ManagerPermission` که سرور اعمال می‌کند. هیچ مسیرِ نوشتنی ندارد و مدیرِ فرعی معادلِ مدیرِ
 * اصلی نشان داده نمی‌شود.
 */
class CommunityManagersController extends Controller
{
    public function index(): JsonResponse
    {
        $complex = $this->requireComplex();

        $managers = ComplexMembers::query($complex->id, [UserRole::ComplexAdmin])
            ->orderByDesc('cm.is_primary')->orderBy('users.name')->get();

        return response()->json([
            'data' => $managers->map(fn (User $m) => $this->present($m))->values(),
        ]);
    }

    /** @return array<string, mixed> */
    private function present(User $manager): array
    {
        $primary = (bool) $manager->getAttribute('membership_is_primary');
        $stored = json_decode((string) $manager->getAttribute('membership_permissions'), true);
        $granted = $primary ? ManagerPermission::values() : array_intersect(ManagerPermission::values(), is_array($stored) ? $stored : []);

        return [
            'id' => $manager->id,
            'name' => $manager->name,
            'phone' => $manager->phone,
            'avatarUrl' => ProfilePhoto::url($manager),
            'isPrimary' => $primary,
            'roleLabel' => $primary ? 'مدیرِ اصلی' : 'مدیرِ فرعی',
            'isActive' => (bool) $manager->is_active,
            'permissions' => array_values(array_map(fn (string $key) => ManagerPermission::from($key)->label(), $granted)),
        ];
    }
}
