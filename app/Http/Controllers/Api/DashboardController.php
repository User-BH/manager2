<?php

namespace App\Http\Controllers\Api;

use App\Enums\ManagerPermission;
use App\Http\Controllers\Controller;
use App\Http\Middleware\SetCurrentComplex;
use App\Models\Bill;
use App\Models\Complex;
use App\Models\Message;
use App\Models\MessagePoll;
use App\Models\ServiceRequest;
use App\Models\Unit;
use App\Services\Account\ManagerAuthority;
use App\Services\Completion\CompletionPolicy;
use App\Services\Finance\ResidentDebt;
use App\Services\Poll\PollService;
use App\Services\ReportService;
use App\Support\Jalali;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;

/**
 * دادهٔ داشبورد برای اپلیکیشن React.
 *
 * محاسبات از همان ReportService موجود می‌آید؛ اینجا فقط به JSON تبدیل
 * می‌شود. اعداد خام (نه فرمت‌شده) برگردانده می‌شوند تا نمودار Recharts
 * بتواند مستقیم مصرفشان کند؛ قالب‌بندی فارسی سمت کلاینت انجام می‌شود.
 */
class DashboardController extends Controller
{
    /** بیش از این، کارتِ نظرسنجی داشبورد را می‌بلعد. */
    private const POLL_CARDS = 3;

    public function index(): JsonResponse
    {
        $user = Auth::user();

        if ($user->isSuperAdmin() && ! $this->currentComplex()) {
            return response()->json(['type' => 'system'] + $this->systemData());
        }

        /*
         * نظرسنجیِ باز و شمارِ درخواست‌های باز برای هر دو نقش می‌آیند؛ فقط
         * محتوایشان با دامنه‌ی دید فرق دارد.
         */
        $shared = [
            'openPolls' => $this->openPolls(),
            'openRequests' => $this->openRequestCount(),
        ];

        if ($user->isAdmin()) {
            return response()->json(['type' => 'admin'] + $this->adminData() + $shared);
        }

        return response()->json(['type' => 'resident'] + $this->residentData() + $shared);
    }

    private function systemData(): array
    {
        $complexes = Complex::withCount(['units', 'users'])->get();

        return [
            'totalComplexes' => $complexes->count(),
            'totalUnits' => (int) $complexes->sum('units_count'),
            'totalUsers' => (int) $complexes->sum('users_count'),
            'complexes' => $complexes->map(fn (Complex $c) => [
                'id' => $c->id,
                'name' => $c->name,
                'units' => (int) $c->units_count,
                'users' => (int) $c->users_count,
            ])->values(),
        ];
    }

    private function adminData(): array
    {
        $complex = $this->requireComplex();
        $report = new ReportService($complex);
        $period = Jalali::currentPeriod();
        // مدیرِ فرعی فقط آنچه مدیرِ اصلی داده (۱۴/۱۱؛ سندِ مدیر ۱۰): بی مجوز، کوئریِ مالی هم اجرا نمی‌شود
        $finance = $this->managerMay($complex, ManagerPermission::Reports, ManagerPermission::Expenses);
        $collections = $this->managerMay($complex, ManagerPermission::Reports, ManagerPermission::Bills, ManagerPermission::Payments);

        return [
            // یادآوریِ «اطلاعاتِ مجتمع را تکمیل کنید» تا نخستین تکمیل (مرحلهٔ ۱۰ · فاز ۷؛ بندِ ۷)
            // از ردیفی که زنجیره‌ی مجوز همین درخواست خوانده (`SetCurrentComplex`) — بی کوئریِ تازه و بی نسخه‌ی کهنه
            // ۱۴/۱ (د-۵): از خودِ فیلدهای لازم (`CompletionPolicy`)، نه از «نخستین ذخیره» — و فهرستِ دقیقِ کمبود
            'complexInformationCompleted' => app(CompletionPolicy::class)->complexMissing($this->freshComplexRow($complex)) === [],
            'complexInformationMissing' => app(CompletionPolicy::class)->complexMissing($this->freshComplexRow($complex)),
            'period' => $period,
            'periodLabel' => Jalali::periodLabel($period),
            'currency' => $complex->currencyLabel(),
            'income' => $finance ? (float) $report->monthlyIncome($period) : null,
            'expense' => $finance ? (float) $report->monthlyExpense($period) : null,
            'balance' => $finance ? (float) $report->fundBalance() : null,
            'totalDebt' => $collections ? (float) $report->totalDebt() : null,
            'statusCounts' => $collections ? $report->paymentStatusCounts($period) : null,

            // trend خروجی ReportService سه آرایه‌ی موازی است؛ برای Recharts
            // به آرایه‌ای از رکوردها تبدیل می‌شود تا هر نقطه یک شیء باشد.
            'trend' => $finance ? $this->flattenTrend($report->trend($period)) : null,

            'debtors' => $collections ? $report->debtors()->map(fn ($unit) => [
                'id' => $unit->id,
                'label' => 'واحد '.$unit->unit_number,
                'floor' => (int) $unit->floor,
                'balance' => (float) $unit->balance,
            ])->values() : null,

            'goodPayers' => $collections ? $report->goodPayers(5)->map(fn ($row) => [
                'id' => $row['unit']->id,
                'label' => 'واحد '.$row['unit']->unit_number,
                'onTime' => (int) ($row['on_time'] ?? 0),
            ])->values() : null,
        ];
    }

    private function managerMay(Complex $complex, ManagerPermission ...$any): bool
    {
        $user = Auth::user();
        if ($user->isSuperAdmin()) {
            return true;
        }
        $authority = app(ManagerAuthority::class);

        return collect($any)->contains(fn (ManagerPermission $p) => $authority->can($user, $complex->id, $p));
    }

    /** همان ردیفی که میان‌افزار برای این درخواست بار کرد؛ برای ادمینِ کل (بی آن) یک کوئری */
    private function freshComplexRow(Complex $complex): Complex
    {
        $loaded = request()->attributes->get(SetCurrentComplex::COMPLEX);

        return $loaded instanceof Complex && $loaded->id === $complex->id ? $loaded : (Complex::find($complex->id) ?? $complex);
    }

    private function residentData(): array
    {
        $user = Auth::user();
        /** @var Collection<int, Unit> $units */
        $units = $user->currentUnits()->get();

        // آخرین قبضِ **دوره‌ی خودش** — نه قبضِ ساکنِ قبلی (مرحلهٔ ۹ · فاز ۶، F4)
        $latestBills = Bill::query()->visibleToResident($user)
            ->orderByDesc('period')
            ->get()
            ->unique('unit_id')
            ->keyBy('unit_id');

        // بدهیِ دوره‌های خودِ ساکن، نه مانده‌ی کلِ واحد (۱۰/۱۳؛ همان عددِ «قبض‌های من» و پروفایل)
        $debts = app(ResidentDebt::class)->perUnit($user);

        return [
            'unitCount' => $units->count(),
            'totalDebt' => round(array_sum($debts), 2),
            'currency' => $user->complex?->currencyLabel() ?? 'تومان',
            'units' => $units->map(function (Unit $unit) use ($latestBills, $debts) {
                /** @var Bill|null $latest */
                $latest = $latestBills->get($unit->id);

                return [
                    'id' => $unit->id,
                    'label' => Jalali::digits($unit->label()),
                    // یادآوریِ «اطلاعاتِ واحد خود را تکمیل کنید» (مرحلهٔ ۱۰ · فاز ۷؛ بندِ ۹) — بی کوئریِ تازه
                    'informationCompleted' => app(CompletionPolicy::class)->unitComplete($unit),
                    // ۱۴/۱: تا تکمیل، بقیه‌ی داشبوردِ واحد بسته است (`EnsureUnitComplete`)
                    'informationMissing' => app(CompletionPolicy::class)->unitMissing($unit),
                    // درصدِ تکمیل (۱۴/۱۱؛ سندِ واحد ۹.۱۰)
                    'informationPercent' => app(CompletionPolicy::class)->unitPercent($unit),
                    'balance' => $debts[$unit->id] ?? 0.0,
                    'latestBill' => $latest ? [
                        'id' => $latest->id,
                        'periodLabel' => Jalali::periodLabel($latest->period),
                        'total' => (float) $latest->total_amount,
                        'status' => $latest->status->value,
                    ] : null,
                ];
            })->values(),
        ];
    }

    /**
     * نظرسنجی‌های بازِ قابلِ دیدِ کاربر — کارتِ داشبورد (R24).
     *
     * ─── چرا داشبورد و نه فقط پیام‌رسان ────────────────────────────────────
     * نظرسنجی در جریانِ گفت‌وگو بالا می‌رود و پس از چند پیام دیده نمی‌شود.
     * مشارکتِ پایین معمولاً بی‌علاقگی نیست، فراموشی است. کارتِ داشبورد همان
     * نظرسنجی را جلوی چشم نگه می‌دارد تا مهلتش تمام نشده.
     *
     * دامنه‌ی دید همان `visibleTo` است، پس ساکن نظرسنجیِ واحدِ دیگری را
     * اینجا هم نمی‌بیند.
     *
     * @return array<int, array<string, mixed>>
     */
    private function openPolls(): array
    {
        $user = Auth::user();
        $complex = $this->currentComplex();

        if (! $complex) {
            return [];
        }

        $service = app(PollService::class);

        return MessagePoll::query()
            ->where(fn ($q) => $q->whereNull('closes_at')->orWhere('closes_at', '>', now()))
            /*
             * `whereIn` روی زیرکوئریِ `Message` و نه `whereHas`: این‌طور
             * اسکوپِ `visibleTo` روی خودِ `Message` صدا زده می‌شود و نه روی
             * سازنده‌ی بی‌نوعِ رابطه.
             */
            ->whereIn('message_id', Message::where('complex_id', $complex->id)
                ->where('is_hidden', false)
                ->visibleTo($user)
                ->select('id'))
            ->with(['message', 'options', 'votes'])
            ->latest('id')
            ->limit(self::POLL_CARDS)
            ->get()
            ->map(fn (MessagePoll $poll) => $service->results($poll, $user))
            ->all();
    }

    /**
     * شمارِ درخواست‌های بازِ قابلِ دیدِ کاربر (R25).
     *
     * برای مدیر یعنی «چند کار روی زمین مانده» و برای ساکن یعنی «چند
     * درخواستِ من هنوز نتیجه نگرفته». همان `visibleTo` هر دو را می‌سازد،
     * پس عددِ داشبورد هرگز چیزی را نمی‌شمارد که کاربر در فهرست نمی‌بیند.
     */
    private function openRequestCount(): int
    {
        $user = Auth::user();

        if (! $this->currentComplex()) {
            return 0;
        }

        return ServiceRequest::query()->visibleTo($user)->open()->count();
    }

    /** @param array{labels: string[], income: float[], expense: float[]} $trend */
    private function flattenTrend(array $trend): array
    {
        return collect($trend['labels'])
            ->map(fn ($label, $i) => [
                'label' => $label,
                'income' => (float) ($trend['income'][$i] ?? 0),
                'expense' => (float) ($trend['expense'][$i] ?? 0),
            ])
            ->values()
            ->all();
    }
}
