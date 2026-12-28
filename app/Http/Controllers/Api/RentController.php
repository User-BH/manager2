<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ApplyContractRentsRequest;
use App\Http\Requests\IssueRentRequest;
use App\Http\Requests\RentCandidatesRequest;
use App\Http\Requests\SaveRentScheduleRequest;
use App\Http\Requests\SaveUnitRentRequest;
use App\Http\Requests\UpdateRentRequest;
use App\Models\BillBatch;
use App\Models\RentSchedule;
use App\Models\Unit;
use App\Models\UnitRent;
use App\Services\Charge\RentDesk;
use App\Support\Audit;
use App\Support\Jalali;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Morilog\Jalali\Jalalian;

/**
 * اجاره‌بها (۱۶/۹؛ «تجاری - مدیر»، مالی ۱): تعیین، صدورِ دستی و خودکار، و اصلاح. دیدن و حذفِ اجاره‌های صادرشده همان
 * `bill-batches` است. همه پشتِ `manager:primary` و `entitled:rent` (فقط تجاری).
 */
class RentController extends Controller
{
    public function __construct(private readonly RentDesk $rents) {}

    /** جدولِ «تعیین اجاره‌بها» */
    public function index(Request $request): JsonResponse
    {
        $complex = $this->requireComplex();
        $page = $this->rents->units($complex, (string) $request->query('q', ''));
        $ids = array_values(array_map(fn (Unit $u) => $u->id, $page->items()));
        $rents = UnitRent::query()->whereIn('unit_id', $ids)->get()->keyBy('unit_id');
        $contracts = $this->rents->contractRents($complex, $ids);
        $business = $this->rents->businessNames($complex, $page->items());

        return response()->json([
            'items' => array_map(fn (Unit $unit): array => [
                // کلیدهای نسخه‌ی پیش، یک چرخه برای تبِ باز (`docs/API_COMPATIBILITY.md`)
                'specs' => $business[$unit->id] ?? '', 'startsOn' => null, 'endsOn' => null, 'startLabel' => null, 'endLabel' => null,
                'ended' => false, 'note' => null, 'revisions' => [], 'contract' => null,
                'unitId' => $unit->id,
                'unitNumber' => $unit->unit_number,
                'business' => $business[$unit->id],
                'owner' => RentDesk::person($unit, BillBatch::OWNER),
                'tenant' => RentDesk::person($unit, BillBatch::TENANT),
                'amountRial' => ($rents[$unit->id] ?? null)?->amount_rial,
                // اجاره‌ی ثبت‌شده در «قراردادها»، برای دو دکمه‌ی پنجره‌ی ویرایش
                'ownerContract' => $contracts[$unit->id]['owner'] ?? null,
                'tenantContract' => $contracts[$unit->id]['tenant'] ?? null,
            ], $page->items()),
            'meta' => ['currentPage' => $page->currentPage(), 'lastPage' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    public function set(SaveUnitRentRequest $request, Unit $unit): JsonResponse
    {
        $amount = $request->validated('amount_rial');
        $this->rents->set($unit, $amount !== null ? (int) $amount : null, $request->user());

        return response()->json(['message' => 'اجاره‌بهای واحد ذخیره شد.']);
    }

    /** سه دکمه‌ی بالای جدول («جزئیات ۲»، بندِ ۱۲) */
    public function applyContracts(ApplyContractRentsRequest $request): JsonResponse
    {
        $result = $this->rents->applyContracts($this->requireComplex(), $request->validated('source'), $request->user());
        $message = match (true) {
            $result['applied'] > 0 => 'اجاره‌بهای '.Jalali::digits($result['applied']).' واحد از قراردادها اعمال شد.',
            $result['same'] > 0 => 'اجاره‌بهای واحدها همین حالا با قراردادها یکی است.',
            default => 'در «قراردادها» اجاره‌بهایی برای این انتخاب ثبت نشده است.',
        };

        return response()->json(['message' => $message, ...$result]);
    }

    /** واحدهای یک ماه با مبلغ و آماده‌بودن یا نبودنشان، برای فرمِ صدور */
    public function candidates(RentCandidatesRequest $request): JsonResponse
    {
        $complex = $this->requireComplex();
        $data = $request->validated();

        return response()->json([
            'currency' => $complex->currencyLabel(),
            'rialRate' => $complex->rialRate(),
            'penalties' => BillBatch::penaltyOptions(),
            'units' => $this->rents->candidates($complex, $data['period'], $data['payer']),
        ]);
    }

    public function issue(IssueRentRequest $request): JsonResponse
    {
        $result = $this->rents->issue($this->requireComplex(), $request->validated(), $request->user());

        return response()->json([
            'message' => 'اجاره‌بها برای '.Jalali::digits($result['issued']).' واحد صادر شد.',
            'skipped' => $result['skipped'],
        ], 201);
    }

    public function update(UpdateRentRequest $request, BillBatch $batch): JsonResponse
    {
        RentDesk::assertRent($batch);
        $this->rents->update($batch, $request->validated(), $request->user());

        return response()->json(['message' => 'اجاره‌بها اصلاح شد و صورت‌حساب واحدها به‌روز شد.']);
    }

    public function schedule(): JsonResponse
    {
        $complex = $this->requireComplex();
        $row = RentSchedule::query()->where('complex_id', $complex->id)->first();

        return response()->json([
            'currency' => $complex->currencyLabel(),
            'rialRate' => $complex->rialRate(),
            'penalties' => BillBatch::penaltyOptions(),
            'units' => Unit::query()->where('complex_id', $complex->id)->where('is_active', true)->orderByRaw('unit_number + 0, length(unit_number), unit_number')
                ->get(['id', 'unit_number'])->map(fn (Unit $u) => ['value' => $u->id, 'label' => 'واحد '.$u->unit_number]),
            'schedule' => $row === null ? null : [
                'isActive' => $row->is_active, 'day' => $row->day, 'dueDays' => $row->due_days, 'payer' => $row->payer,
                'allUnits' => $row->all_units, 'unitIds' => $row->unit_ids ?? [],
                'penaltyType' => $row->penalty_type, 'penaltyValue' => (float) $row->penalty_value,
                'lastResult' => $row->last_result,
                'nextLabel' => $row->is_active ? $this->nextRun($row) : null,
            ],
        ]);
    }

    /**
     * ذخیره‌ی زمان‌بندی. روزی که امسالِ همین ماه گذشته از ماهِ بعد شروع می‌شود: روشن‌کردنِ کلید در روزِ ۲۰ نباید همان شب
     * اجاره‌ی «روزِ ۵» را صادر کند.
     */
    public function saveSchedule(SaveRentScheduleRequest $request): JsonResponse
    {
        $complex = $this->requireComplex();
        $data = $request->validated();
        $ids = $data['all_units'] ? null : array_values(array_unique(array_map('intval', $data['unit_ids'])));
        if ($ids !== null && Unit::query()->where('complex_id', $complex->id)->whereIn('id', $ids)->count() !== count($ids)) {
            throw ValidationException::withMessages(['unit_ids' => 'واحدهای انتخاب‌شده معتبر نیستند.']);
        }

        $row = RentSchedule::query()->where('complex_id', $complex->id)->first() ?? (new RentSchedule)->forceFill(['complex_id' => $complex->id]);
        $changedDay = ! $row->exists || ! $row->is_active || $row->day !== (int) $data['day'];
        $today = Jalalian::fromDateTime(now(Jalali::zone()));
        $passed = $today->getDay() >= min((int) $data['day'], $today->getMonthDays());

        $row->forceFill([
            'is_active' => $data['is_active'], 'day' => $data['day'], 'due_days' => $data['due_days'], 'payer' => $data['payer'],
            'all_units' => $data['all_units'], 'unit_ids' => $ids,
            'penalty_type' => $data['penalty_type'] ?? null, 'penalty_value' => isset($data['penalty_type']) ? $data['penalty_value'] : 0,
            ...($changedDay && $passed ? ['last_period' => Jalali::currentPeriod()] : []),
        ])->save();
        Audit::log('rent.schedule', $row->is_active ? 'صدور خودکار اجاره‌بها: روز '.Jalali::digits($row->day).' هر ماه' : 'صدور خودکار اجاره‌بها خاموش شد', $row);

        return response()->json(['message' => $row->is_active ? 'ذخیره شد؛ صدور بعدی: '.$this->nextRun($row).'.' : 'صدور خودکار خاموش شد.']);
    }

    private function nextRun(RentSchedule $row): string
    {
        $period = Jalali::currentPeriod();
        if ($row->last_period !== null && $row->last_period >= $period) {
            $period = Jalali::shiftPeriod($period, 1);
        }

        return Jalali::digits($row->day).' '.Jalali::periodLabel($period);
    }
}
