<?php

namespace App\Http\Middleware;

use App\Services\System\SiteVisits;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * شمارشِ بازدیدِ صفحه‌های HTML پس از رفتنِ پاسخ («جزئیات ۷»، بندِ ۶) — کاربر منتظرش نمی‌ماند. API، فایل، پیش‌بارگذاری و خودِ سوپر ادمین
 * شمرده نمی‌شوند.
 */
class RecordSiteVisit
{
    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        if ($request->isMethod('GET') && $response->getStatusCode() === 200 && ! $request->expectsJson()
            && ! str_contains(strtolower($request->header('Sec-Purpose', '').$request->header('Purpose', '')), 'prefetch')
            && str_starts_with((string) $response->headers->get('Content-Type'), 'text/html')
            && ! $request->is('up', 'offline')
            && $request->user()?->isSuperAdmin() !== true) {
            SiteVisits::record($request);
        }
    }
}
