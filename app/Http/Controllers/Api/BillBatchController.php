<?php

namespace App\Http\Controllers\Api;

use App\Enums\BillStatus;
use App\Enums\BillType;
use App\Enums\PaymentStatus;
use App\Enums\SplitMethod;
use App\Http\Controllers\Controller;
use App\Http\Requests\SaveBillBatchRequest;
use App\Http\Requests\VoidBillRequest;
use App\Models\AuditLog;
use App\Models\Bill;
use App\Models\BillBatch;
use App\Models\BillFile;
use App\Models\Complex;
use App\Models\Payment;
use App\Models\Unit;
use App\Models\User;
use App\Services\Charge\BillIssuer;
use App\Services\Charge\BillSplit;
use App\Services\Charge\RentDesk;
use App\Services\Finance\RialConversion;
use App\Support\Audit;
use App\Support\Jalali;
use App\Support\PrivateFiles;
use App\Support\Uploads;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * «قبوض و شارژ» و «بررسی پرداخت‌ها» ِ مدیر (۱۶/۸؛ سندِ «مدیر»، مالی ۱ و ۲): قبض‌های صادرشده‌ی هر ماه، فرمِ صدور با
 * پیش‌نمایشِ تقسیم، ویرایش، حذف، و جدولِ پرداخت‌کرده‌ها و نکرده‌های هر قبض.
 */
class BillBatchController extends Controller
{
    private const PER_PAGE = 24;

    public function __construct(private readonly BillIssuer $issuer) {}

    /** کارت‌های یک ماه — همین ماه، یا هر ماهی که در «تاریخچه» جستجو شود */
    public function index(Request $request): JsonResponse
    {
        $complex = $this->requireComplex();
        $period = $this->period($request);
        $kind = $request->query('kind');
        $page = $this->withCounts(BillBatch::query())->with('remover:id,name')
            // حذف‌شده‌ها در تاریخچه می‌مانند («جزئیات ۲»، بندهای ۱۳ و ۱۴)؛ فهرستِ پیگیریِ همین ماه فقط قبض‌های زنده است
            ->when(! $request->boolean('with_removed'), fn (Builder $q) => $q->whereNull('voided_at'))
            // «قبوض و شارژ» و «اجاره‌بها» هرکدام مالِ خودش؛ «بررسی پرداخت‌ها» هر دو (۱۶/۹)
            ->when(in_array($kind, [BillBatch::BILL, BillBatch::RENT], true), fn (Builder $q) => $q->where('kind', $kind))
            ->where('period', $period)
            ->orderByDesc('issued_at')->orderByDesc('id')
            ->paginate(self::PER_PAGE);

        return response()->json([
            'period' => $period,
            'periodLabel' => Jalali::periodLabel($period),
            'currency' => $complex->currencyLabel(),
            'items' => array_map(fn (BillBatch $b): array => $this->card($b), $page->items()),
            'meta' => ['currentPage' => $page->currentPage(), 'lastPage' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    /** گزینه‌های فرم: نوع‌ها، روش‌ها، واحدها با مشخصاتِ تقسیم */
    public function options(): JsonResponse
    {
        $complex = $this->requireComplex();
        $type = $complex->type;
        $methods = array_filter(SplitMethod::cases(), fn (SplitMethod $m) => $m->availableFor($type) && $m->usesCoefficients());

        return response()->json([
            'currency' => $complex->currencyLabel(),
            'rialRate' => $complex->rialRate(),
            'payers' => BillBatch::payerOptions(),
            'types' => BillType::options($type),
            'splitMethods' => SplitMethod::options($type),
            'coefficients' => (object) array_column(array_map(fn (SplitMethod $m) => [$m->value, BillSplit::coefficientOptions($m)], $methods), 1, 0),
            'penalties' => BillBatch::penaltyOptions(),
            'units' => Unit::query()->where('complex_id', $complex->id)->where('is_active', true)
                ->orderByRaw('unit_number + 0, length(unit_number), unit_number')->get(['id', 'unit_number'])
                ->map(fn (Unit $u) => ['value' => $u->id, 'label' => 'واحد '.$u->unit_number])->values(),
        ]);
    }

    public function preview(SaveBillBatchRequest $request): JsonResponse
    {
        $rows = $this->issuer->preview($this->requireComplex(), $request->validated());

        return response()->json(['rows' => $rows, 'total' => array_sum(array_column($rows, 'amount'))]);
    }

    public function store(SaveBillBatchRequest $request): JsonResponse
    {
        $complex = $this->requireComplex();
        $data = $request->validated();
        $batch = $this->withFiles($request, $complex, fn (array $files) => $this->issuer->issue($complex, $data, $request->user(), $files));

        return response()->json(['message' => 'قبض صادر شد و در صورت‌حساب واحدها آمد.', 'id' => $batch->id], 201);
    }

    public function show(BillBatch $batch): JsonResponse
    {
        $complex = $this->requireComplex();
        $row = $this->withCounts(BillBatch::query())->with(['files', 'creator:id,name', 'remover:id,name'])->findOrFail($batch->id);
        $rialSince = CarbonImmutable::parse($complex->settings['rial_since'] ?? '2000-01-01');
        // قبضِ حذف‌شده همان واحدها و مبلغ‌های لحظه‌ی حذف را نشان می‌دهد
        $bills = ($row->isVoid() ? $row->bills() : $row->activeBills())->with('unit:id,unit_number')->get()
            ->sortBy(fn (Bill $b) => [mb_strlen((string) $b->unit?->unit_number), (string) $b->unit?->unit_number])->values();
        $active = $row->isVoid() ? $bills->take(0) : $bills;
        $history = AuditLog::query()->where('complex_id', $complex->id)->where('subject_type', $row->getMorphClass())
            ->where('subject_id', $row->id)->with('user:id,name')->orderByDesc('id')->limit(50)->get();

        return response()->json([
            'currency' => $complex->currencyLabel(),
            'rialRate' => $complex->rialRate(),
            'penalties' => BillBatch::penaltyOptions(),
            'batch' => [
                ...$this->card($row),
                'type' => $row->type->value,
                'title' => $row->title,
                'description' => $row->description,
                'splitMethod' => $row->split_method->value,
                'splitLabel' => $row->split_method->label(),
                'coefficients' => (object) ($row->split_config['coefficients'] ?? []),
                // مبلغِ نوشته‌شده هنگامِ صدور؛ `totalAmount` ِ کارت جریمه‌ها را هم دارد
                'splitTotal' => (int) $row->total_amount,
                // همه‌ی واحدهایی که این قبض برایشان صادر شده، با مبلغِ فعلی
                'units' => $bills->map(fn (Bill $b) => [
                    'unitId' => $b->unit_id, 'label' => 'واحد '.$b->unit?->unit_number,
                    'amount' => $row->isVoid() ? (int) ($b->void_total ?? $b->base_amount) : (int) $b->base_amount, 'paid' => (float) $b->paid_amount,
                ])->values(),
                'allUnits' => $row->all_units,
                'unitIds' => $active->pluck('unit_id'),
                // سهم‌های فعلی، برای بازکردنِ فرمِ «دلخواه»
                'shares' => (object) $active->pluck('base_amount', 'unit_id')->map(fn ($v) => (int) $v)->all(),
                'payer' => $row->payer,
                'dueOn' => $row->due_date->toDateString(),
                'penaltyType' => $row->penalty_type,
                'penaltyValue' => (float) $row->penalty_value,
                'penaltyLabel' => $row->penaltyLabel($complex->currencyLabel()),
                'createdBy' => $row->creator?->name,
                'files' => $row->files->map(fn (BillFile $f) => ['id' => $f->id, 'name' => $f->name, 'url' => '/api/v1/bill-files/'.$f->id])->values(),
            ],
            'history' => $history->map(fn (AuditLog $log) => [
                'id' => $log->id,
                'label' => $log->description,
                'details' => implode('؛ ', array_map(
                    // تغییرِ پیش از یکدست‌شدنِ واحدِ پول بی واحد نوشته شده و تومان است
                    fn (string $change): string => $log->created_at !== null && $rialSince->gt($log->created_at) ? RialConversion::withToman($change) : $change,
                    array_filter((array) (data_get($log->properties, 'changes', [])), 'is_string'),
                )),
                'by' => $log->user?->name,
                'at' => $log->created_at ? Jalali::dateTime($log->created_at) : null,
            ])->values(),
        ]);
    }

    public function update(SaveBillBatchRequest $request, BillBatch $batch): JsonResponse
    {
        RentDesk::assertRent($batch, false);
        $data = $request->validated();
        $this->withFiles($request, $this->requireComplex(), fn (array $files) => $this->issuer->update($batch, $data, $request->user(), $files));

        return response()->json(['message' => 'قبض ویرایش شد و صورت‌حساب واحدها به‌روز شد.', 'id' => $batch->id]);
    }

    public function destroy(VoidBillRequest $request, BillBatch $batch): JsonResponse
    {
        $this->issuer->remove($batch, $request->user(), trim((string) $request->validated('reason')) ?: null);

        return response()->json(['message' => ($batch->kind === BillBatch::RENT ? 'اجاره‌بها' : 'قبض').' از صورت‌حساب همه‌ی واحدها حذف شد.']);
    }

    /** جدولِ «پرداخت‌شده» یا «پرداخت‌نشده» ِ یک قبض، به ترتیبِ واحد */
    public function bills(Request $request, BillBatch $batch): JsonResponse
    {
        $paid = $request->query('state') === 'paid';
        $page = Bill::query()->where('batch_id', $batch->id)
            ->when($paid, fn (Builder $q) => $q->where('bills.status', BillStatus::Paid->value),
                fn (Builder $q) => $q->whereIn('bills.status', [BillStatus::Unpaid->value, BillStatus::Partial->value, BillStatus::Pending->value]))
            ->join('units', 'units.id', '=', 'bills.unit_id')
            ->orderByRaw('units.unit_number + 0, length(units.unit_number), units.unit_number')->orderBy('bills.id')
            ->select('bills.*')->with(['unit', 'unit.owners:id,name,phone', 'unit.tenants:id,name,phone'])
            ->paginate(50);

        /** @var list<Bill> $bills */
        $bills = $page->items();
        $ids = array_map(fn (Bill $b) => $b->id, $bills);
        $people = User::withoutGlobalScopes()->whereIn('id', array_filter(array_map(fn (Bill $b) => $b->owner_payer_id ?? $b->tenant_payer_id, $bills)))->get(['id', 'name', 'phone'])->keyBy('id');
        $waiting = Payment::query()->whereIn('bill_id', $ids)->where('status', PaymentStatus::Pending->value)->whereNotNull('receipt_path')->pluck('bill_id')->flip();

        return response()->json([
            'state' => $paid ? 'paid' : 'unpaid',
            'currency' => $this->requireComplex()->currencyLabel(),
            'items' => array_map(function (Bill $bill) use ($people, $waiting): array {
                $payer = $people[$bill->owner_payer_id ?? $bill->tenant_payer_id] ?? null;

                return [
                    'id' => $bill->id,
                    'unitLabel' => 'واحد '.$bill->unit?->unit_number,
                    'payerName' => $payer?->name,
                    'payerPhone' => $payer?->phone,
                    'payerLabel' => $bill->responsibleLabel(),
                    'totalAmount' => (float) $bill->total_amount,
                    'penaltyAmount' => (float) $bill->penalty_amount,
                    'remaining' => $bill->remaining(),
                    'status' => $bill->status->value,
                    'statusLabel' => $bill->status->label(),
                    'receiptWaiting' => $waiting->has($bill->id),
                    'dueDate' => $bill->due_date ? Jalali::date($bill->due_date) : null,
                    'paidAt' => $bill->paid_at ? Jalali::date($bill->paid_at) : null,
                ];
            }, $bills),
            'meta' => ['currentPage' => $page->currentPage(), 'lastPage' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    /** فایلِ قبض (`BillFilePolicy`)؛ نشانیِ فایل به‌تنهایی کافی نیست */
    public function file(BillFile $file): Response
    {
        $this->authorize('view', $file);
        abort_unless(PrivateFiles::disk()->exists($file->path), 404);

        return Uploads::serveDocument($file->path, $file->name);
    }

    public function destroyFile(BillFile $file): JsonResponse
    {
        $batch = BillBatch::query()->findOrFail($file->batch_id);
        $file->delete();
        PrivateFiles::disk()->delete($file->path);
        Audit::log('bill.file_removed', 'حذف فایل «'.$file->name.'»', $batch, [], $batch->complex_id);

        return response()->json(['message' => 'فایل حذف شد.']);
    }

    /** @param  Closure(list<array{path: string, name: string}>): BillBatch  $save */
    private function withFiles(SaveBillBatchRequest $request, Complex $complex, Closure $save): BillBatch
    {
        return Uploads::keepAll(array_values($request->file('files') ?? []), 'bills/'.$complex->id, $save);
    }

    /** @return array<string, mixed> */
    private function card(BillBatch $batch): array
    {
        $count = fn (string $key): int => (int) $batch->getAttribute($key);

        return [
            'id' => $batch->id,
            'kind' => $batch->kind,
            'name' => $batch->name(),
            'typeLabel' => $batch->type->label(),
            'periodLabel' => Jalali::periodLabel($batch->period),
            'issuedAt' => Jalali::dateTime($batch->issued_at),
            'dueDate' => Jalali::date($batch->due_date),
            'isOverdue' => $batch->due_date->lt(today()) && $count('unpaid_count') > 0,
            'payerLabel' => BillBatch::payerLabel($batch->payer),
            // سهم‌های حذف‌شده صفرند؛ کارتِ حذف‌شده مبلغِ خودِ صدور را نشان می‌دهد
            'totalAmount' => $batch->isVoid() ? (float) $batch->total_amount : (float) $batch->getAttribute('billed_total'),
            'collected' => (float) $batch->getAttribute('collected_total'),
            'unitsCount' => $count('units_count'),
            'paidCount' => $count('paid_count'),
            'unpaidCount' => $count('unpaid_count'),
            'waitingCount' => $count('waiting_count'),
            'isVoid' => $batch->isVoid(),
            'removed' => $batch->isVoid() ? [
                'at' => $batch->voided_at !== null ? Jalali::dateTime($batch->voided_at) : null,
                'by' => $batch->remover?->name,
                'reason' => $batch->void_reason,
                'unitsCount' => $count('all_units_count'),
            ] : null,
        ];
    }

    /**
     * @param  Builder<BillBatch>  $query
     * @return Builder<BillBatch>
     */
    private function withCounts(Builder $query): Builder
    {
        $active = fn (Builder $q) => $q->where('bills.status', '!=', BillStatus::Void->value);

        return $query->withCount([
            'bills as units_count' => $active,
            'bills as all_units_count',
            'bills as paid_count' => fn (Builder $q) => $q->where('bills.status', BillStatus::Paid->value),
            'bills as unpaid_count' => fn (Builder $q) => $q->whereNotIn('bills.status', [BillStatus::Paid->value, BillStatus::Void->value]),
            'bills as waiting_count' => fn (Builder $q) => $q->whereHas('payments', fn (Builder $p) => $p->where('payments.status', PaymentStatus::Pending->value)->whereNotNull('receipt_path')),
        ])->withSum(['bills as billed_total' => $active], 'total_amount')->withSum(['bills as collected_total' => $active], 'paid_amount');
    }

    private function period(Request $request): string
    {
        $period = (string) $request->query('period', Jalali::currentPeriod());

        return preg_match('/^1[34]\d{2}-(0[1-9]|1[0-2])$/', $period) === 1 ? $period : Jalali::currentPeriod();
    }
}
