<?php

namespace App\Services\System;

use App\Services\Blog\BlogViews;
use App\Support\Jalali;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * بازدیدِ سایت برای «گزارش بازه» («جزئیات ۷»، بندِ ۶). تعریف: هر بار باز شدنِ یک صفحه با مرورگر؛ رفت‌وآمدِ درونِ داشبورد صفحه‌ی تازه نیست. ربات
 * شمرده نمی‌شود. IP ذخیره نمی‌شود: بازدیدکننده هشِ کلیددارِ IP و نامِ مرورگر است، پس «یکتا» یعنی دستگاه، نه آدم. شکستش صفحه را نمی‌شکند.
 */
final class SiteVisits
{
    public static function record(Request $request): void
    {
        try {
            $agent = (string) $request->userAgent();
            if ($agent === '' || BlogViews::isBot($agent)) {
                return;
            }

            DB::table('site_visits')->upsert(
                [['day' => now(Jalali::zone())->toDateString(), 'visitor' => hash_hmac('sha256', $request->ip().'|'.$agent, (string) config('app.key')), 'views' => 1]],
                ['day', 'visitor'],
                ['views' => DB::raw('site_visits.views + 1')],
            );
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** @return array{pageViews: int, uniqueVisitors: int} */
    public static function between(string $from, string $to): array
    {
        $row = DB::table('site_visits')->whereBetween('day', [$from, $to])->selectRaw('coalesce(sum(views), 0) as views, count(distinct visitor) as visitors')->first();

        return ['pageViews' => (int) ($row->views ?? 0), 'uniqueVisitors' => (int) ($row->visitors ?? 0)];
    }
}
