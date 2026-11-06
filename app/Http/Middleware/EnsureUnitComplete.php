<?php

namespace App\Http\Middleware;

use App\Enums\UserRole;
use App\Models\Complex;
use App\Services\Completion\CompletionPolicy;
use App\Support\ComplexResolver;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * قفلِ واحدِ ناقص (مرحلهٔ ۱۴/۱؛ تصمیمِ د-۵؛ سندِ واحد ۱۵ و ۱۵.۱) — سمتِ سرور، روی همه‌ی مسیرهای واردشده.
 *
 * مالک یا مستأجری که واحدِ فعلی‌اش در همین مجتمع اطلاعاتِ لازم را ندارد، فقط به نمای کلی و استثناهای صریحِ ۱۵.۱
 * می‌رسد؛ بقیه ۴۲۳ با فهرستِ دقیقِ کمبود و شناسه‌ی واحد تا رابط او را به همان فرم ببرد. استثناها (`OPEN`) همان‌هایی‌اند
 * که بی آن‌ها کاربر در وضعیتی گیر می‌کند که خودش نمی‌تواند حلش کند: خودِ فرمِ واحد، تعویضِ زمینه و خروج، حساب و امنیت،
 * اعلان، و پشتیبانی. مدیر و سوپر ادمین از این قفل بیرون‌اند — قفلِ مدیر قفلِ مجتمع است (`EnsureComplexComplete`).
 */
class EnsureUnitComplete
{
    /** الگوهای نامِ مسیر (هر دو پیشوندِ `api.` و مسیرهای قدیمیِ `/api`) */
    public const OPEN = [
        '*.me', '*.logout', '*.csrf-token', '*.dashboard', '*.dashboard.overview', '*.features.index', '*.site-settings', '*.ads.index',
        '*.units.information.show', '*.units.information.update',
        '*.account.*', '*.profile.*', '*.users.avatar',
        '*.notifications.*', '*.invitations.*', '*.join-requests.lookup', '*.join-requests.store',
        '*.manager-transfer.*', '*.presence.offline',
        '*.support.*', '*.feedback.store', '*.client-errors.store', '*.web-vitals.store',
    ];

    public function __construct(private readonly CompletionPolicy $completion) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null || ! in_array($user->role, [UserRole::Owner, UserRole::Tenant], true) || $request->routeIs(...self::OPEN)) {
            return $next($request);
        }

        $complex = $request->attributes->get(SetCurrentComplex::COMPLEX);
        $complexId = $complex instanceof Complex ? $complex->id : ComplexResolver::idFor($user);
        if ($complexId === null) {
            return $next($request);
        }

        $unit = $this->completion->incompleteUnitsOf($user, $complexId)->first();
        if ($unit === null) {
            return $next($request);
        }

        return response()->json([
            'message' => 'ابتدا اطلاعاتِ واحد را تکمیل کنید. مانده: '.implode('، ', $this->completion->unitMissing($unit)).'.',
            'code' => 'unit.incomplete',
            'unitId' => $unit->id,
            'missing' => $this->completion->unitMissing($unit),
        ], 423);
    }
}
