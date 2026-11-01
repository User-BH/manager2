<?php

namespace App\Http\Controllers\Api;

use App\Enums\ExpenseType;
use App\Enums\IncomeType;
use App\Http\Controllers\Controller;
use App\Http\Requests\ReportRequest;
use App\Services\Finance\ReportCenter;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;

/**
 * مرکزِ گزارش برای مدیر (۱۴/۳؛ سندِ مدیر ۱۷) — همان ردیف‌ها و جمع‌هایی که PDF و Excel ِ همین فیلتر می‌دهند.
 */
class ReportController extends Controller
{
    public function index(ReportRequest $request, ReportCenter $reports): JsonResponse
    {
        $complex = $this->requireComplex();
        $data = $request->validated();

        return response()->json([
            ...$reports->build($complex, [
                'type' => $data['type'],
                'from' => CarbonImmutable::parse($data['from']),
                'to' => CarbonImmutable::parse($data['to']),
                'kind' => $data['kind'] ?? null,
            ]),
            'currency' => $complex->currencyLabel(),
            'types' => collect(ReportCenter::TYPES)->map(fn (string $label, string $value) => ['value' => $value, 'label' => $label])->values(),
            'kinds' => ['expenses' => ExpenseType::options(), 'incomes' => IncomeType::options()],
        ]);
    }
}
