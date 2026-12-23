<?php

namespace App\Http\Middleware;

use App\Enums\ManagerPermission;
use App\Services\Account\ManagerAuthority;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * `manager:<مجوز>`، `manager:<الف>|<ب>` (هر یک کافی) یا `manager:primary` — درِ کارهای مدیریتی در سرور (مرحلهٔ ۱۴/۱).
 *
 * از ۱۶/۷ مدیرِ فرعی مالک یا مستأجری است که مجوز گرفته، پس این لایه خودش **در** است، نه صافیِ پس از نقش: مدیرِ اصلی و
 * سوپر ادمین همه را دارند، عضوِ واحد فقط کاری را که صریحاً گرفته، و بقیه هیچ. مجوز در هر درخواست از دیتابیس می‌آید، پس
 * لغو در درخواستِ بعدی اثر دارد.
 */
class EnsureManagerPermission
{
    public const PRIMARY = 'primary';

    public function __construct(private readonly ManagerAuthority $authority) {}

    public function handle(Request $request, Closure $next, string $permission): Response
    {
        $user = $request->user();

        if ($user !== null && $user->isAdmin()) {
            return $next($request);
        }

        if ($permission === self::PRIMARY) {
            return response()->json([
                'message' => 'این کار فقط با مدیرِ اصلیِ مجتمع است.',
                'code' => 'manager.primary_only',
            ], 403);
        }

        $anyOf = array_map(fn (string $key) => ManagerPermission::from($key), explode('|', $permission));
        if ($user !== null && $this->authority->allows($user, ...$anyOf)) {
            return $next($request);
        }

        return response()->json([
            'message' => "برای این کار دسترسیِ «{$anyOf[0]->label()}» لازم است که مدیرِ اصلی می‌دهد.",
            'code' => 'manager.permission_required',
            'permission' => $anyOf[0]->value,
        ], 403);
    }
}
