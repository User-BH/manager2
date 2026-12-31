<?php

namespace App\Http\Middleware;

use App\Models\Complex;
use App\Services\Dashboard\DashboardLock;
use App\Support\ComplexResolver;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * `dashboard-lock` — مرزِ سرورِ ترتیبِ قفل‌ها (مرحلهٔ ۱۶ · فاز ۱؛ `DashboardLock`). روی همه‌ی مسیرهای واردشده‌ی API و
 * پرداختِ آنلاین؛ جانشینِ `unit-complete` ِ ۱۴/۱ که فقط قفلِ واحد را داشت.
 *
 * مسیری که قفلِ فعال بازش نگذاشته ۴۲۳ می‌گیرد با کدِ همان قفل، پیامِ دقیق و جزئیات (فیلدهای مانده، شناسه‌ی واحد،
 * ردیف‌های ناسازگاری)، تا رابط کاربر را به همان فرم ببرد. کدهای ۱۴/۱ (`unit.incomplete` و `complex.incomplete`) همان‌اند.
 */
class EnsureDashboardUnlocked
{
    private const CODES = [
        DashboardLock::SUSPENDED => 'complex.suspended',
        DashboardLock::DISABLED => 'membership.disabled',
        DashboardLock::PERSONAL => 'account.incomplete',
        DashboardLock::EXPIRED => 'subscription.expired',
        DashboardLock::COMPLEX_INFO => 'complex.incomplete',
        DashboardLock::UNIT_INFO => 'unit.incomplete',
        DashboardLock::CAPACITY => 'complex.capacity_mismatch',
    ];

    public function __construct(private readonly DashboardLock $locks) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user === null || $user->isSuperAdmin()
            || ($request->routeIs(...DashboardLock::ALWAYS_OPEN) && ! $request->routeIs(...DashboardLock::CLOSED_WHEN_DISABLED))) {
            return $next($request);
        }

        $complex = $request->attributes->get(SetCurrentComplex::COMPLEX);
        if (! $complex instanceof Complex) {
            $id = ComplexResolver::idFor($user);
            $complex = $id === null ? null : Complex::withoutGlobalScopes()->find($id);
        }

        // اعلان‌ها فقط برای کاربرِ غیرفعال و مجتمعِ تعلیق‌شده بسته‌اند؛ برای بقیه قفل‌ها (و کوئری‌هایشان) سنجیده نمی‌شوند
        if ($request->routeIs(...DashboardLock::CLOSED_WHEN_DISABLED) && ($complex === null || ! $this->locks->closed($user, $complex))) {
            return $next($request);
        }

        $lock = $this->locks->of($user, $complex);
        if ($lock === null || DashboardLock::allows($lock, $request)) {
            return $next($request);
        }

        return response()->json([
            'message' => $lock['message'],
            'code' => self::CODES[$lock['code']],
            'lock' => $lock['code'],
            ...$lock['details'],
        ], 423);
    }
}
