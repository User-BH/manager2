<?php

namespace App\Http\Controllers\Api;

use App\Enums\ExpenseType;
use App\Enums\Feature;
use App\Enums\IncomeType;
use App\Http\Controllers\Controller;
use App\Models\Expense;
use App\Models\Income;
use App\Services\Finance\FinanceVisibility;
use App\Services\Finance\FundLedger;
use App\Services\Subscription\Entitlements;
use App\Support\Jalali;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * هزینه، درآمد و صندوقِ مجتمع برای ساکن (۱۴/۳؛ سندِ واحد ۳۶–۵۳؛ سندِ مدیر ۱۴.۴، ۱۴.۵ و ۱۵.۳).
 *
 * فقط بخش‌هایی که سیاستِ نمایشِ مدیر به نقشِ همین ساکن داده (`FinanceVisibility`) و پلنِ مجتمع دارد؛ بخشِ پنهان اصلاً در
 * پاسخ نیست (null). از هر ردیف فقط عنوان، نوع، مبلغ و تاریخ — نه ثبت‌کننده، فروشنده، شرح یا هیچ داده‌ی واحدِ دیگری.
 */
class CommunityFinanceController extends Controller
{
    public function show(Request $request, FinanceVisibility $visibility, FundLedger $ledger, Entitlements $entitlements): JsonResponse
    {
        // سیاستِ نمایش تازه خوانده می‌شود: نمونه‌ی کنترلر در فرایندِ ماندگار مجتمعِ درخواستِ قبلی را نگه می‌دارد و بستنِ
        // یک بخش باید در همان درخواستِ بعدی اثر کند
        $complex = $this->requireComplex()->refresh();
        $role = $request->user()->role;
        $period = (string) $request->query('period', Jalali::currentPeriod());
        abort_unless(preg_match('/^\d{4}-\d{2}$/', $period) === 1, 422);

        $expenses = $visibility->allows($complex, 'expenses', $role)
            ? Expense::query()->where('period', $period)->orderBy('spend_date')->get()->map(fn (Expense $e) => [
                'title' => $e->title,
                'typeLabel' => ExpenseType::tryFrom((string) $e->expense_type)?->label(),
                'amount' => (float) $e->amount,
                'date' => $e->spend_date ? Jalali::date($e->spend_date) : null,
            ])->values()
            : null;

        $incomes = $visibility->allows($complex, 'incomes', $role) && $entitlements->allows($complex, Feature::Incomes)
            ? Income::query()->where('period', $period)->orderBy('received_date')->get()->map(fn (Income $i) => [
                'title' => $i->title,
                'typeLabel' => IncomeType::tryFrom((string) $i->income_type)?->label(),
                'amount' => (float) $i->amount,
                'date' => $i->received_date ? Jalali::date($i->received_date) : null,
            ])->values()
            : null;

        $fund = $visibility->allows($complex, 'fund', $role) && $entitlements->allows($complex, Feature::BuildingFund)
            ? ['balance' => $ledger->balanceAt($complex)]
            : null;

        return response()->json([
            'period' => $period,
            'periodLabel' => Jalali::periodLabel($period),
            'currency' => $complex->currencyLabel(),
            'expenses' => $expenses,
            'expenseTotal' => $expenses?->sum('amount'),
            'incomes' => $incomes,
            'incomeTotal' => $incomes?->sum('amount'),
            'fund' => $fund,
            'shared' => $expenses !== null || $incomes !== null || $fund !== null,
        ]);
    }
}
