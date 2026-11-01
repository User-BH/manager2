<?php

namespace App\Http\Controllers\Api;

use App\Enums\ChargeRuleType;
use App\Enums\ExpenseCategory;
use App\Enums\ExpenseType;
use App\Enums\IncomeType;
use App\Http\Controllers\Controller;
use App\Http\Requests\RejectExpenseRequest;
use App\Http\Requests\StoreExpenseRequest;
use App\Http\Requests\StoreIncomeRequest;
use App\Http\Requests\UpdateFinanceVisibilityRequest;
use App\Http\Requests\VoidFinanceRequest;
use App\Models\Expense;
use App\Models\Income;
use App\Models\Unit;
use App\Services\Account\ManagerAuthority;
use App\Services\Charge\ExpenseSplit;
use App\Services\Finance\ExpenseApproval;
use App\Services\Finance\FinanceVisibility;
use App\Services\Finance\FinanceVoiding;
use App\Support\Jalali;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** هزینه‌ها و درآمدهای هر دوره. */
class FinanceController extends Controller
{
    public function index(Request $request, FinanceVisibility $visibility): JsonResponse
    {
        $complex = $this->requireComplex();
        $period = $request->query('period', Jalali::currentPeriod());

        $expenses = Expense::where('period', $period)->latest()->get();
        $incomes = Income::where('period', $period)->latest()->get();

        return response()->json([
            'period' => $period,
            'periodLabel' => Jalali::periodLabel($period),
            'periods' => collect(range(-6, 1))
                ->map(fn ($i) => Jalali::shiftPeriod(Jalali::currentPeriod(), $i))
                ->map(fn ($p) => ['value' => $p, 'label' => Jalali::periodLabel($p)])
                ->values(),
            'currency' => $complex->currencyLabel(),
            'expenseTotal' => (float) $expenses->sum('amount'),
            'incomeTotal' => (float) $incomes->sum('amount'),

            'expenses' => $expenses->map(fn (Expense $e) => [
                'id' => $e->id,
                'title' => $e->title,
                'amount' => (float) $e->amount,
                'category' => $e->category->value,
                'categoryLabel' => $e->category === ExpenseCategory::Owner ? 'مالکانه' : 'مستاجرانه',
                // split_method در مدل به enum کست شده، پس نباید دوباره from() شود
                'splitMethod' => $e->split_method?->value,
                'splitLabel' => $e->split_method?->label(),
                'typeLabel' => ExpenseType::tryFrom((string) $e->expense_type)?->label(),
                'isDistributed' => (bool) $e->is_distributed,
                'description' => $e->description,
                'spendDate' => $e->spend_date ? Jalali::date($e->spend_date) : null,
            ])->values(),

            'incomes' => $incomes->map(fn (Income $i) => [
                'id' => $i->id,
                'title' => $i->title,
                'amount' => (float) $i->amount,
                'source' => $i->source,
                'typeLabel' => IncomeType::tryFrom((string) $i->income_type)?->label(),
                'receivedDate' => $i->received_date ? Jalali::date($i->received_date) : null,
            ])->values(),

            // ۱۴/۲: نوعِ هزینه (واحدهای فرمِ هزینه جدا، از `units()`)
            'expenseTypes' => ExpenseType::options(),
            'incomeTypes' => IncomeType::options(),

            // ۱۴/۳: سیاستِ نمایش به ساکنان (تغییر فقط با مدیرِ اصلی)
            'visibility' => $visibility->of($complex),
            'visibilityLevels' => collect(FinanceVisibility::LEVELS)
                ->map(fn (string $l) => ['value' => $l, 'label' => FinanceVisibility::label($l)])->values(),

            // فقط روش‌های «استخری» قابل تقسیم بین واحدها هستند.
            'splitMethods' => collect(ChargeRuleType::cases())
                ->filter(fn (ChargeRuleType $t) => $t->isPoolBased())
                ->map(fn (ChargeRuleType $t) => ['value' => $t->value, 'label' => $t->label()])
                ->values(),

            'categories' => [
                ['value' => 'owner', 'label' => 'مالکانه'],
                ['value' => 'tenant', 'label' => 'مستاجرانه'],
            ],
        ]);
    }

    /**
     * واحدهای فعالِ مجتمع برای فرمِ هزینه (۱۴/۲؛ مشمول، معاف با دلیل، سهمِ سفارشی) — جدا از `index` تا فهرستِ مالی
     * کوئریِ اضافه نزند؛ فقط شماره و متراژ، نه ساکنان.
     */
    public function units(): JsonResponse
    {
        $this->requireComplex();

        return response()->json([
            'data' => Unit::query()->where('is_active', true)->orderByRaw('length(unit_number), unit_number')
                ->get(['id', 'unit_number', 'area'])
                ->map(fn (Unit $u) => ['id' => $u->id, 'label' => 'واحد '.$u->unit_number, 'area' => (float) $u->area])->values(),
        ]);
    }

    public function storeExpense(StoreExpenseRequest $request, ExpenseApproval $approval, ExpenseSplit $split): JsonResponse
    {
        $complex = $this->requireComplex();
        // هزینه‌ی مدیرِ فرعی تا تأییدِ مدیرِ اصلی اثرِ مالی ندارد (۱۴/۱، د-۳)
        $pending = $approval->needsApproval($request->user(), $complex->id);

        $data = $request->validated();

        /*
         * ⚠️ `split_method` در قواعد `nullable` است، پس وقتی کلاینت
         * نفرستدش **اصلاً در `validated()` نیست**.
         *
         * پیش از این `$data['split_method']` مستقیم خوانده می‌شد و همان
         * درخواست با خطای «Undefined array key» به **۵۰۰** می‌رسید — در
         * حالی که خطِ بعدی (`is_distributed`) همان کلید را با `?? null`
         * می‌خواند. یعنی نویسنده یک خط پایین‌تر می‌دانست کلید ممکن است
         * نباشد، ولی یک خط بالاتر نه.
         *
         * حالا یک بار خوانده می‌شود و هر دو جا از همان یک مقدار استفاده
         * می‌کنند.
         */
        $splitMethod = $data['split_method'] ?? null;

        // تقسیم پیش از ثبت سنجیده می‌شود (۱۴/۲؛ ۱۱.۲–۱۱.۶): مجتمع، معافیت، جمعِ سهمِ سفارشی، متراژ
        $distribution = filled($splitMethod)
            ? $split->build($data, (float) $data['amount'])
            : ['target_units' => null, 'split_config' => ['exempt_ground_floor' => true]];

        $expense = new Expense([
            'title' => $data['title'],
            'amount' => $data['amount'],
            'category' => ExpenseCategory::from($data['category']),
            'period' => $data['period'],
            'spend_date' => now(),
            'split_method' => $splitMethod ?: null,
            'is_distributed' => filled($splitMethod),
            'split_config' => $distribution['split_config'],
            'target_units' => $distribution['target_units'],
            'description' => $data['description'] ?? null,
            'created_by' => Auth::id(),
        ]);
        // وضعیتِ تأیید بیرون از `fillable`: فقط سرور تعیینش می‌کند، نه بدنه‌ی درخواست
        $expense->forceFill([
            'expense_type' => $data['expense_type'] ?? ExpenseType::Other->value,
            'approval_status' => $pending ? Expense::PENDING : Expense::APPROVED,
            'requested_by' => $pending ? Auth::id() : null,
        ])->save();

        return response()->json([
            'message' => $pending ? 'هزینه ثبت شد و پس از تأییدِ مدیرِ اصلی در حساب‌ها می‌آید.' : 'هزینه ثبت شد.',
            'approvalStatus' => $expense->approval_status,
        ], 201);
    }

    /**
     * صفِ تأیید (۱۴/۱، د-۳): مدیرِ اصلی همه‌ی هزینه‌های در انتظار را می‌بیند، مدیرِ فرعی فقط درخواست‌های خودش (و
     * سرنوشتِ ۹۰ روزِ اخیرشان).
     */
    public function pendingExpenses(Request $request, ManagerAuthority $authority): JsonResponse
    {
        $complex = $this->requireComplex();
        $user = $request->user();
        $all = $user->isSuperAdmin() || $authority->isPrimary($user, $complex->id);

        $rows = Expense::withoutGlobalScope(Expense::APPROVAL_SCOPE)
            ->with(['requester:id,name', 'decider:id,name'])
            ->whereNotNull('requested_by')
            ->where(fn ($q) => $q->where('approval_status', Expense::PENDING)
                ->orWhere('decided_at', '>=', now()->subDays(90)))
            ->when(! $all, fn ($q) => $q->where('requested_by', $user->id))
            ->latest()->limit(50)->get();

        return response()->json([
            'canDecide' => $all,
            'currency' => $complex->currencyLabel(),
            'pending' => $rows->where('approval_status', Expense::PENDING)->map(fn (Expense $e) => $this->presentRequest($e))->values(),
            'decided' => $rows->where('approval_status', '!=', Expense::PENDING)->take(10)->map(fn (Expense $e) => $this->presentRequest($e))->values(),
        ]);
    }

    public function approveExpense(int $expense, Request $request, ExpenseApproval $approval): JsonResponse
    {
        $row = $approval->approve($this->queued($expense), $request->user());

        return response()->json(['message' => 'هزینه تأیید شد و در حساب‌ها آمد.', 'expense' => $this->presentRequest($row)]);
    }

    public function rejectExpense(int $expense, RejectExpenseRequest $request, ExpenseApproval $approval): JsonResponse
    {
        $row = $approval->reject($this->queued($expense), $request->user(), $request->validated('reason'));

        return response()->json(['message' => 'هزینه رد شد.', 'expense' => $this->presentRequest($row)]);
    }

    /** هزینه‌ی صفِ همین مجتمع — دامنه‌ی مستأجر می‌ماند، فقط دامنه‌ی «تأییدشده» برداشته می‌شود */
    private function queued(int $id): Expense
    {
        return Expense::withoutGlobalScope(Expense::APPROVAL_SCOPE)->whereNotNull('requested_by')->findOrFail($id);
    }

    /** @return array<string, mixed> */
    private function presentRequest(Expense $e): array
    {
        $e->loadMissing(['requester:id,name', 'decider:id,name']);

        return [
            'id' => $e->id,
            'title' => $e->title,
            'amount' => (float) $e->amount,
            'period' => $e->period,
            'periodLabel' => Jalali::periodLabel($e->period),
            'status' => $e->approval_status,
            'statusLabel' => match ($e->approval_status) {
                Expense::PENDING => 'در انتظارِ تأیید',
                Expense::REJECTED => 'ردشده',
                default => 'تأییدشده',
            },
            'requestedBy' => $e->requester?->name,
            'decidedBy' => $e->decider?->name,
            'decidedAt' => $e->decided_at ? Jalali::dateTime($e->decided_at) : null,
            'note' => $e->decision_note,
            'createdAt' => $e->created_at ? Jalali::dateTime($e->created_at) : null,
        ];
    }

    /**
     * ابطالِ هزینه‌ی تأییدشده (۱۴/۳؛ سندِ مدیر ۱۵.۲) — جای حذف: ردیف با دلیل می‌ماند و از جمع‌ها و صندوق بیرون می‌رود.
     * هزینه‌ی تقسیم‌شده با صدورِ دوباره‌ی همان دوره از قبض‌های پرداخت‌نشده بیرون می‌رود.
     */
    public function voidExpense(int $expense, VoidFinanceRequest $request, FinanceVoiding $voiding): JsonResponse
    {
        $this->requireComplex();
        $row = $voiding->voidExpense($expense, $request->user(), $request->validated('reason'));

        return response()->json([
            'message' => $row->is_distributed
                ? 'هزینه ابطال شد. برای بیرون رفتنش از قبض‌های پرداخت‌نشده، قبض‌های همین دوره را دوباره صادر کنید.'
                : 'هزینه ابطال شد.',
        ]);
    }

    /** سیاستِ نمایشِ هزینه، درآمد و صندوق به ساکنان (۱۴/۳؛ سندِ مدیر ۱۴.۴) */
    public function updateVisibility(UpdateFinanceVisibilityRequest $request, FinanceVisibility $visibility): JsonResponse
    {
        $complex = $this->requireComplex();
        $visibility->set($complex, $request->validated());

        return response()->json(['message' => 'سیاستِ نمایش ذخیره شد.', 'visibility' => $visibility->of($complex->refresh())]);
    }

    public function storeIncome(StoreIncomeRequest $request): JsonResponse
    {
        $this->requireComplex();

        $data = $request->validated();

        Income::create([
            'title' => $data['title'],
            'amount' => $data['amount'],
            'source' => $data['source'] ?? null,
            'income_type' => $data['income_type'] ?? IncomeType::Other->value,
            'period' => $data['period'],
            'received_date' => now(),
            'created_by' => Auth::id(),
        ]);

        return response()->json(['message' => 'درآمد ثبت شد.'], 201);
    }

    public function voidIncome(int $income, VoidFinanceRequest $request, FinanceVoiding $voiding): JsonResponse
    {
        $this->requireComplex();
        $voiding->voidIncome($income, $request->user(), $request->validated('reason'));

        return response()->json(['message' => 'درآمد ابطال شد.']);
    }
}
