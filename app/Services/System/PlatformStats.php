<?php

namespace App\Services\System;

use App\Enums\ComplexType;
use App\Enums\IncidentStatus;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Models\Bill;
use App\Models\Complex;
use App\Models\ErrorEvent;
use App\Models\Incident;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\Unit;
use App\Models\User;
use App\Support\DemoData;
use App\Support\Jalali;
use App\Support\PlatformMoney;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * آمارِ کلِ پلتفرم برای ادمینِ کل (R29).
 *
 * ─── چرا سرویسِ جدا ────────────────────────────────────────────────────────
 * تا امروز داشبوردِ سیستمی سه عدد داشت (تعدادِ مجتمع، واحد، کاربر) که همان‌جا
 * در کنترلر حساب می‌شدند. با افزودنِ درآمد، پرداخت و خطا، آن متد به یک
 * کنترلرِ پُر از کوئری تبدیل می‌شد که نه تست‌پذیر بود و نه از جای دیگری قابل
 * استفاده.
 *
 * ─── همه‌ی کوئری‌ها `withoutGlobalScopes` ───────────────────────────────────
 * این اعداد **کلِ پلتفرم** را می‌شمارند. اگر ادمینِ کل مجتمعی را انتخاب
 * کرده باشد، `ComplexScope` بی‌سروصدا همه‌چیز را به همان مجتمع محدود
 * می‌کرد و آمارِ پلتفرم عددِ یک مجتمع را نشان می‌داد — بی‌آنکه خطایی رخ
 * بدهد.
 */
class PlatformStats
{
    /** طولِ نمودارِ رشد (ماه). */
    private const TREND_MONTHS = 6;

    /** سمتِ بیننده: ادمینِ واقعی فقط دادهٔ واقعی، ادمینِ آزمایشی فقط دادهٔ آزمایشی («جزئیات ۷»، بندِ ۶) */
    private bool $demo = false;

    /**
     * @return array<string, mixed>
     */
    public function all(User $viewer): array
    {
        $this->demo = DemoData::seenBy($viewer);

        return [
            'complexes' => $this->complexes(),
            'people' => $this->people(),
            'money' => $this->money(),
            'health' => $this->health(),
            'trend' => $this->trend(),
        ];
    }

    /** @return array<string, int> */
    private function complexes(): array
    {
        $complexes = $this->realComplexes(Complex::withoutGlobalScopes())->get(['id', 'is_active', 'type']);

        return [
            'total' => $complexes->count(),
            'active' => $complexes->where('is_active', true)->count(),
            'suspended' => $complexes->where('is_active', false)->count(),
            /*
             * تفکیکِ نوع (R67).
             *
             * ⚠️ بدونِ این عدد، ادمینِ کل نمی‌داند تعرفه‌ی تجاری اصلاً
             * مشتری دارد یا نه — و تصمیمِ قیمت‌گذاری بدونِ آن، حدس است.
             */
            'residential' => $complexes->where('type', ComplexType::Residential)->count(),
            'commercial' => $complexes->where('type', ComplexType::Commercial)->count(),
            'units' => Unit::withoutGlobalScopes()->whereIn('complex_id', $this->realComplexes(Complex::withoutGlobalScopes())->select('id'))->count(),
        ];
    }

    /**
     * ─── «کاربرِ فعال» یعنی چه ──────────────────────────────────────────────
     * دو معنای متفاوت دارد و هر دو لازم‌اند: `active` یعنی حسابش مسدود
     * نیست، و `engaged` یعنی در ۳۰ روزِ گذشته واقعاً کاری کرده. عددِ اول
     * می‌گوید چند حساب داریم و دومی می‌گوید چند نفر از سامانه استفاده
     * می‌کنند — و مدیرِ محصول به دومی نیاز دارد.
     *
     * @return array<string, int>
     */
    private function people(): array
    {
        return [
            'total' => $this->realUsers(User::withoutGlobalScopes())->count(),
            'active' => $this->realUsers(User::withoutGlobalScopes())->where('is_active', true)->count(),
            // همان معیارِ «کاربر فعال» در گزارشِ بازه
            'engaged' => $this->realUsers(User::withoutGlobalScopes())->where('is_active', true)->where('last_seen_at', '>=', now()->subDays(30))->count(),
            'openCases' => $this->real(Incident::withoutGlobalScopes())->where('status', '!=', IncidentStatus::Resolved)->count(),
        ];
    }

    /** @return array<string, float|int|string> */
    private function money(): array
    {
        $period = Jalali::currentPeriod();

        $paid = $this->real(Payment::withoutGlobalScopes())->where('status', PaymentStatus::Success->value);

        return [
            'periodLabel' => Jalali::periodLabel($period),
            'paymentsCount' => (clone $paid)->count(),
            'paymentsVolume' => (float) (clone $paid)->sum('amount'),
            'paymentsThisPeriod' => (float) (clone $paid)->where('period', $period)->sum('amount'),

            // ماندهٔ قبض‌های تسویه‌نشده‌ی همه‌ی مجتمع‌ها
            'outstanding' => (float) $this->real(Bill::withoutGlobalScopes())
                ->where('status', '!=', 'paid')
                ->sum(DB::raw('total_amount - paid_amount')),

            /*
             * درآمدِ **پلتفرم** (نه مجتمع‌ها): فقط اشتراک‌های پرداخت‌شده.
             * این تنها عددی است که به کسب‌وکارِ ما مربوط است؛ بقیه پولِ
             * ساختمان‌هاست که فقط از سامانه رد می‌شود.
             */
            'subscriptionRevenue' => PlatformMoney::RIALS * (float) $this->real(Subscription::withoutGlobalScopes())
                ->whereNotNull('paid_at')->where('method', '!=', 'manual')
                ->sum('amount'),
            'activeSubscriptions' => $this->real(Subscription::withoutGlobalScopes())
                ->where('status', 'active')
                ->where('ends_at', '>=', now())
                ->count(),
        ];
    }

    /** @return array<string, int> */
    private function health(): array
    {
        return [
            'unresolvedErrors' => ErrorEvent::withoutGlobalScopes()->where('is_resolved', false)->count(),
            'errorsToday' => ErrorEvent::withoutGlobalScopes()
                ->where('created_at', '>=', now()->startOfDay())
                ->count(),
            'failedJobs' => DB::table('failed_jobs')->count(),
        ];
    }

    /**
     * رشدِ شش‌ماهه: مجتمع‌ها و کاربرانِ تازه در هر ماه.
     *
     * ─── چرا در PHP و نه با `GROUP BY` ─────────────────────────────────────
     * دوره‌ها **جلالی**‌اند و مرزِ ماهِ شمسی وسطِ ماهِ میلادی می‌افتد؛ هیچ
     * `GROUP BY MONTH()` در SQL این را درست نمی‌دهد. تعدادِ ردیف‌ها هم در
     * حدِ چند هزار است، پس گروه‌بندی در حافظه هزینه‌ای ندارد.
     *
     * @return array<int, array<string, mixed>>
     */
    private function trend(): array
    {
        $from = now()->subMonths(self::TREND_MONTHS);

        $complexes = $this->realComplexes(Complex::withoutGlobalScopes())
            ->where('created_at', '>=', $from)->pluck('created_at');
        $users = $this->realUsers(User::withoutGlobalScopes())
            ->where('created_at', '>=', $from)->pluck('created_at');

        $bucket = fn ($dates) => $dates
            ->groupBy(fn ($date) => Jalali::period($date))
            ->map->count();

        $complexBuckets = $bucket($complexes);
        $userBuckets = $bucket($users);

        $period = Jalali::currentPeriod();
        $months = [];

        for ($i = self::TREND_MONTHS - 1; $i >= 0; $i--) {
            $key = Jalali::shiftPeriod($period, -$i);

            $months[] = [
                'period' => $key,
                'label' => Jalali::periodLabel($key),
                'complexes' => (int) ($complexBuckets[$key] ?? 0),
                'users' => (int) ($userBuckets[$key] ?? 0),
            ];
        }

        return $months;
    }

    /**
     * ردیف‌های مجتمع‌های سمتِ بیننده. ردیفِ بی‌مجتمع (مثلاً اشتراکِ پیش از ساختِ مجتمع) واقعی است: `NOT IN` روی `NULL` نتیجه‌ی نامعلوم
     * می‌دهد و آن ردیف را بی‌صدا بیرون می‌انداخت.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    private function real(Builder $query, string $column = 'complex_id'): Builder
    {
        $demo = Complex::withoutGlobalScopes()->select('id')->where('is_demo', true);

        return $this->demo
            ? $query->whereIn($column, $demo)
            : $query->where(fn (Builder $q) => $q->whereNull($column)->orWhereNotIn($column, $demo));
    }

    /**
     * بی مجتمع‌های حذف‌شده، مثلِ فهرستِ «مجتمع‌ها»
     *
     * @param  Builder<Complex>  $query
     * @return Builder<Complex>
     */
    private function realComplexes(Builder $query): Builder
    {
        return $query->where('is_demo', $this->demo)->whereNull('closed_at');
    }

    /**
     * بی مدیرانِ سامانه، مثلِ فهرستِ «کاربران»
     *
     * @param  Builder<User>  $query
     * @return Builder<User>
     */
    private function realUsers(Builder $query): Builder
    {
        return $query->where('is_demo', $this->demo)->where('role', '!=', UserRole::SuperAdmin->value);
    }
}
