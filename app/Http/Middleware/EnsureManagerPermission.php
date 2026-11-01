<?php

namespace App\Http\Middleware;

use App\Enums\ManagerPermission;
use App\Enums\UserRole;
use App\Models\Complex;
use App\Services\Account\ManagerAuthority;
use App\Support\ComplexResolver;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * `manager:<مجوز>`، `manager:<الف>|<ب>` (هر یک کافی) یا `manager:primary` — مجوزِ مدیرِ فرعی سمتِ سرور (مرحلهٔ ۱۴/۱؛
 * سندِ مدیر ۱۰.۲ و ۱۰.۴).
 *
 * فقط مدیرِ مجتمع را می‌سنجد: سوپر ادمین و مدیرِ اصلی همه را دارند، مدیرِ فرعی فقط آنچه صریحاً گرفته. ساکن و حسابِ
 * بی‌مجتمع از این‌جا بی‌تغییر رد می‌شوند — دسترسیِ آن‌ها را نقش و سیاستِ همان مسیر تعیین می‌کند (این لایه چیزی باز
 * نمی‌کند، فقط برای مدیرِ فرعی می‌بندد). مجوز هر بار از دیتابیس خوانده می‌شود، پس لغو در درخواستِ بعدی اثر دارد.
 */
class EnsureManagerPermission
{
    public const PRIMARY = 'primary';

    public function __construct(private readonly ManagerAuthority $authority) {}

    public function handle(Request $request, Closure $next, string $permission): Response
    {
        $user = $request->user();

        if ($user === null || $user->isSuperAdmin() || $user->role !== UserRole::ComplexAdmin) {
            return $next($request);
        }

        $complex = $request->attributes->get(SetCurrentComplex::COMPLEX);
        $complexId = $complex instanceof Complex ? $complex->id : ComplexResolver::idFor($user);

        if ($complexId === null) {
            return $next($request);
        }

        // همان ردیفِ عضویتی که `SetCurrentComplex` همین درخواست خواند؛ بی آن (مسیرِ بیرون از آن)، از دیتابیس
        $known = $request->attributes->get(SetCurrentComplex::MANAGER);
        $known = is_array($known) && ($known['complex_id'] ?? null) === $complexId ? $known : null;
        $isPrimary = $known !== null ? $known['is_primary'] : $this->authority->isPrimary($user, $complexId);

        if ($permission === self::PRIMARY) {
            return $isPrimary ? $next($request) : response()->json([
                'message' => 'این کار فقط با مدیرِ اصلیِ مجتمع است.',
                'code' => 'manager.primary_only',
            ], 403);
        }

        $anyOf = array_map(fn (string $key) => ManagerPermission::from($key), explode('|', $permission));
        $granted = match (true) {
            $isPrimary => ManagerPermission::values(),
            $known !== null => array_values(array_intersect(ManagerPermission::values(), $known['permissions'])),
            default => $this->authority->permissionsOf($user, $complexId),
        };

        foreach ($anyOf as $required) {
            if (in_array($required->value, $granted, true)) {
                return $next($request);
            }
        }

        return response()->json([
            'message' => "مدیرِ اصلی دسترسیِ «{$anyOf[0]->label()}» را به شما نداده است.",
            'code' => 'manager.permission_required',
            'permission' => $anyOf[0]->value,
        ], 403);
    }
}
