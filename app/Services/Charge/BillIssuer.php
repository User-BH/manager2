<?php

namespace App\Services\Charge;

use App\Enums\BillStatus;
use App\Enums\BillType;
use App\Enums\PaymentStatus;
use App\Enums\SplitMethod;
use App\Exceptions\DomainException;
use App\Models\Bill;
use App\Models\BillBatch;
use App\Models\BillEvent;
use App\Models\BillFile;
use App\Models\Complex;
use App\Models\Payment;
use App\Models\Unit;
use App\Models\User;
use App\Notifications\BillChangedNotification;
use App\Services\Payment\RefundLedger;
use App\Support\Audit;
use App\Support\Jalali;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * صدور، ویرایش و حذفِ قبض (۱۶/۸؛ سندِ «مدیر»، مالی ۱) — تنها نویسنده‌ی `BillBatch` و سهم‌هایش.
 *
 *   • صدور: مبلغِ کل با `BillSplit` بین واحدها تقسیم و برای هر واحد یک `Bill` ساخته می‌شود؛ پرداخت‌کننده همان لحظه ثبت
 *     و تاریخی می‌شود (تغییرِ بعدیِ مستأجر بدهیِ قبلی را جابه‌جا نمی‌کند).
 *   • ویرایش: سهم‌ها فقط وقتی دوباره حساب می‌شوند که مبلغ، روش یا واحدها عوض شده باشد. سهمِ پرداخت‌شده‌ای که کم یا حذف
 *     شود مازادش را به «بازپرداختِ معوق» می‌برد و سهمی که زیاد شود دوباره بدهکار می‌شود — و چون پولِ مردم درگیر است،
 *     بی تأییدِ صریحِ مدیر (`acknowledge_payments`) رد می‌شود.
 *   • حذف: همه‌ی سهم‌ها باطل می‌شوند (`BillVoiding`)؛ از داشبوردِ واحد می‌روند و سابقه می‌ماند.
 *   • هر تغییر زیرِ قفلِ ردیفِ قبض، با رویدادِ هر سهم (`BillEvent`) و ردِ حسابرسی.
 */
final class BillIssuer
{
    private const REPEAT_SECONDS = 20;

    public function __construct(
        private readonly BillSplit $split,
        private readonly BillVoiding $voiding,
        private readonly RefundLedger $refunds,
        private readonly LatePenalty $penalty,
    ) {}

    /**
     * پیش‌نمایشِ سهم‌ها، پیش از صدور — همان محاسبه‌ی صدور.
     *
     * @param  array<string, mixed>  $data
     * @return list<array{unitId: int, unitNumber: string, basis: string, amount: int, payer: string|null, payerLabel: string}>
     */
    public function preview(Complex $complex, array $data): array
    {
        $units = $this->units($complex, $data);
        $shares = $this->shares($data, SplitMethod::from($data['split_method']), $units);
        $payers = $this->payersOf(array_keys($shares), (string) $data['payer']);
        $names = User::withoutGlobalScopes()->whereIn('id', array_filter(array_map(fn (array $p) => $p[0] ?? $p[1], $payers)))->pluck('name', 'id');

        return $units->map(function (Unit $unit) use ($shares, $payers, $names, $data): array {
            [$owner, $tenant] = $payers[$unit->id];

            return [
                'unitId' => $unit->id,
                'unitNumber' => $unit->unit_number,
                'basis' => $shares[$unit->id]['basis'],
                'amount' => $shares[$unit->id]['amount'],
                'payer' => $names[$owner ?? $tenant] ?? null,
                'payerLabel' => BillBatch::payerLabel(self::side($owner, $tenant) ?? (string) $data['payer']),
            ];
        })->values()->all();
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<array{path: string, name: string}>  $files
     */
    public function issue(Complex $complex, array $data, ?User $by, array $files = [], string $kind = BillBatch::BILL): BillBatch
    {
        $batch = DB::transaction(function () use ($complex, $data, $by, $files, $kind): BillBatch {
            // اجاره سدِ خودش را دارد (هر واحد در ماه یک بار)؛ چند ماهِ عقب‌افتاده پشتِ سرِ هم صادر می‌شود
            $this->assertNotRepeated($complex, $data, $kind === BillBatch::RENT ? null : $by);
            $units = $this->units($complex, $data);
            if ($kind === BillBatch::RENT) {
                $this->assertRentNotIssued($complex, $units, $data['period']);
            }
            $method = SplitMethod::from($data['split_method']);
            $shares = $this->shares($data, $method, $units);

            $batch = new BillBatch;
            $batch->forceFill([
                'complex_id' => $complex->id,
                'kind' => $kind,
                'period' => $data['period'] ?? Jalali::currentPeriod(),
                'issued_at' => now(),
                'created_by' => $by?->id,
                ...$this->attributes($data),
            ])->save();

            $this->createBills($batch, $shares);
            $this->addFiles($batch, $files);
            $this->audit($batch, 'bill.issued', 'صدور قبض', ['units' => count($shares), 'total' => (float) $batch->total_amount]);

            return $batch;
        }, attempts: 3);

        $this->notify($batch, $batch->bills()->pluck('id')->all(), 'issued');

        return $batch;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<array{path: string, name: string}>  $files
     */
    public function update(BillBatch $batch, array $data, User $by, array $files = []): BillBatch
    {
        $touched = [];

        $fresh = DB::transaction(function () use ($batch, $data, $by, $files, &$touched): BillBatch {
            $row = $this->lock($batch);
            $complex = Complex::findOrFail($row->complex_id);
            $before = $row->replicate();
            $bills = $row->activeBills()->lockForUpdate()->get()->toBase()->keyBy('unit_id');
            $units = $this->units($complex, $data, $bills->keys()->map(fn ($id) => (int) $id)->all(), $row->all_units);

            $next = $this->attributes($data);
            $row->forceFill($next);
            $resplit = $row->isDirty(['total_amount', 'split_method', 'split_config'])
                || $units->pluck('id')->sort()->values()->all() !== $bills->keys()->sort()->values()->all();
            $payerChanged = $row->isDirty('payer');
            $termsChanged = $row->isDirty(['due_date', 'penalty_type', 'penalty_value']);
            $changes = $this->describe($before, $row);
            $row->save();

            $shares = $resplit
                ? $this->shares($data, $row->split_method, $units)
                : $bills->map(fn (Bill $b) => ['amount' => (int) $this->principal($b), 'basis' => (string) ($b->breakdown[0]['label'] ?? '')])->all();

            $this->assertPaymentsAcknowledged($bills, $shares, (bool) ($data['acknowledge_payments'] ?? false));
            if ($payerChanged) {
                $this->assertNoPayments($bills);
            }

            foreach ($bills->diffKeys($shares) as $removed) {
                $this->voiding->void($removed, $by, 'این واحد از قبض برداشته شد');
                $touched['removed'][] = $removed->id;
            }

            // فقط واحدهایی که می‌مانند؛ واحدِ برداشته‌شده بی مستأجر هم مانع نیست
            $payers = $payerChanged ? $this->payersOf(array_map('intval', $bills->intersectByKeys($shares)->keys()->all()), $row->payer) : [];
            foreach ($bills->intersectByKeys($shares) as $unitId => $bill) {
                if ($this->rewrite($bill, $row, $shares[$unitId], $payers[$unitId] ?? null, $termsChanged, $changes)) {
                    $touched['edited'][] = $bill->id;
                }
            }

            $new = array_diff_key($shares, $bills->all());
            if ($new !== []) {
                $touched['issued'] = $this->createBills($row, $new);
            }

            $this->addFiles($row, $files);
            $this->audit($row, 'bill.edited', 'ویرایش قبض', ['changes' => $changes, 'added' => count($new), 'removed' => count($touched['removed'] ?? [])]);

            return $row;
        }, attempts: 3);

        foreach ($touched as $what => $ids) {
            $this->notify($fresh, $ids, $what);
        }

        return $fresh;
    }

    /** حذفِ همه‌ی قبض: سهم‌ها باطل، پولِ پرداخت‌شده بازپرداختِ معوق */
    public function remove(BillBatch $batch, User $by, ?string $reason): BillBatch
    {
        $ids = [];
        $row = DB::transaction(function () use ($batch, $by, $reason, &$ids): BillBatch {
            $row = $this->lock($batch);

            foreach ($row->activeBills()->orderBy('id')->get() as $bill) {
                $this->voiding->void($bill, $by, $reason);
                $ids[] = $bill->id;
            }
            $this->close($row, $by, $reason);

            return $row;
        }, attempts: 3);

        $this->notify($row, $ids, 'removed');

        return $row;
    }

    /** حذفِ سهمِ یک واحد؛ با رفتنِ آخرین سهم، خودِ قبض هم بسته می‌شود */
    public function removeBill(Bill $bill, User $by, ?string $reason): Bill
    {
        $void = DB::transaction(function () use ($bill, $by, $reason): Bill {
            $batch = $bill->batch_id !== null ? BillBatch::withoutGlobalScopes()->lockForUpdate()->find($bill->batch_id) : null;
            $void = $this->voiding->void($bill, $by, $reason);

            if ($batch !== null && ! $batch->isVoid()) {
                // دیگر «همه‌ی واحدها» نیست؛ ویرایشِ بعدی این واحد را برنمی‌گرداند
                $batch->forceFill(['all_units' => false])->save();
                if ($batch->activeBills()->doesntExist()) {
                    $this->close($batch, $by, $reason);
                }
            }

            return $void;
        }, attempts: 3);

        if ($void->batch !== null) {
            $this->notify($void->batch, [$void->id], 'removed');
        }

        return $void;
    }

    private function close(BillBatch $batch, User $by, ?string $reason): void
    {
        $batch->forceFill(['voided_at' => now(), 'voided_by' => $by->id, 'void_reason' => $reason])->save();
        $this->audit($batch, 'bill.removed', 'حذف قبض', ['reason' => $reason]);
    }

    private function lock(BillBatch $batch): BillBatch
    {
        $row = BillBatch::withoutGlobalScopes()->lockForUpdate()->findOrFail($batch->id);

        if ($row->isVoid()) {
            throw DomainException::conflict('این قبض پیش‌تر حذف شده است.', 'bill.already_void');
        }

        return $row;
    }

    /**
     * دو بار زدنِ دکمه یا تکرارِ درخواست دو قبض نمی‌سازد: زیرِ قفلِ مجتمع، همان قبض در چند ثانیه‌ی اخیر رد می‌شود.
     *
     * @param  array<string, mixed>  $data
     */
    private function assertNotRepeated(Complex $complex, array $data, ?User $by): void
    {
        Complex::query()->whereKey($complex->id)->lockForUpdate()->first();
        if ($by === null) {
            return;
        }

        $repeated = BillBatch::withoutGlobalScopes()->where('complex_id', $complex->id)->where('created_by', $by->id)
            ->where('type', $data['type'])->where('title', $data['title'] ?? null)->where('total_amount', (int) $data['total_amount'])
            ->where('due_date', CarbonImmutable::parse($data['due_date'])->startOfDay())->whereNull('voided_at')
            ->where('issued_at', '>=', now()->subSeconds(self::REPEAT_SECONDS))->exists();

        if ($repeated) {
            throw DomainException::conflict('همین قبض چند لحظه پیش صادر شد.', 'bill.repeated');
        }
    }

    /**
     * هر واحد در هر ماه یک اجاره (۱۶/۹) — زیرِ همان قفلِ مجتمع، تا صدورِ دستی و خودکارِ هم‌زمان دو اجاره نسازند.
     *
     * @param  Collection<int, Unit>  $units
     */
    private function assertRentNotIssued(Complex $complex, Collection $units, string $period): void
    {
        $issued = Bill::withoutGlobalScopes()->where('complex_id', $complex->id)->where('period', $period)->whereIn('unit_id', $units->pluck('id'))
            ->where('status', '!=', BillStatus::Void->value)
            ->whereIn('batch_id', BillBatch::withoutGlobalScopes()->select('id')->where('complex_id', $complex->id)->where('kind', BillBatch::RENT))->exists();

        if ($issued) {
            throw DomainException::conflict('اجاره‌ی '.Jalali::periodLabel($period).' بعضی از این واحدها همین حالا صادر شد؛ فهرست را دوباره بارگذاری کنید.', 'rent.already_issued');
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  Collection<int, Unit>  $units
     * @return array<int, array{amount: int, basis: string}>
     */
    private function shares(array $data, SplitMethod $method, Collection $units): array
    {
        $shares = $this->split->shares((int) $data['total_amount'], $method, $units, $this->config($data));

        // مبنای اجاره جدولِ «تعیین اجاره‌بها» است، نه تقسیم
        return $data['type'] === BillType::Rent->value
            ? array_map(fn (array $share) => ['amount' => $share['amount'], 'basis' => BillType::Rent->label()], $shares)
            : $shares;
    }

    /**
     * واحدهای هدف، به ترتیبِ شماره. شناسه‌ی واحدِ مجتمعِ دیگر یا واحدِ حذف‌شده خطاست، نه چیزی که بی‌صدا کنار برود.
     *
     * در ویرایش، «همه» یعنی همان واحدهایی که قبض را گرفته‌اند: واحدی که بعداً ثبت شده سهمِ دیگران را بی‌خبر عوض نمی‌کند.
     *
     * @param  array<string, mixed>  $data
     * @param  list<int>  $billed  واحدهایی که همین حالا سهمی از این قبض دارند
     * @return Collection<int, Unit>
     */
    private function units(Complex $complex, array $data, array $billed = [], bool $wasAll = false): Collection
    {
        $query = Unit::query()->withTrashed()->where('complex_id', $complex->id)
            ->where(fn ($q) => $q->where(fn ($active) => $active->where('is_active', true)->whereNull('deleted_at'))->orWhereIn('id', $billed))
            ->orderByRaw('unit_number + 0, length(unit_number), unit_number');

        if ($data['all_units'] ?? false) {
            $units = $query->when($wasAll, fn ($q) => $q->whereIn('id', $billed))->get();
            if ($units->isEmpty()) {
                throw ValidationException::withMessages(['unit_ids' => 'هنوز واحدی در این مجتمع ثبت نشده است.']);
            }

            return $units->toBase();
        }

        $ids = array_values(array_unique(array_map('intval', $data['unit_ids'] ?? [])));
        $units = $query->whereIn('id', $ids)->get();
        if ($ids === [] || $units->count() !== count($ids)) {
            throw ValidationException::withMessages(['unit_ids' => 'واحدهای انتخاب‌شده معتبر نیستند؛ حداقل یک واحد همین مجتمع را انتخاب کنید.']);
        }

        return $units->toBase();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{coefficients?: array<string, int|float|string>, shares?: array<int, int|float|string>}
     */
    private function config(array $data): array
    {
        return match (SplitMethod::from($data['split_method'])) {
            SplitMethod::Custom => ['shares' => $this->numbers($data['shares'] ?? [])],
            SplitMethod::Position, SplitMethod::Corners => ['coefficients' => $this->numbers($data['coefficients'] ?? [])],
            default => [],
        };
    }

    /**
     * @param  array<array-key, mixed>  $values
     * @return array<array-key, int|float>
     */
    private function numbers(array $values): array
    {
        return array_map(fn ($v) => $v + 0, array_filter($values, 'is_numeric'));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributes(array $data): array
    {
        $penalty = $data['penalty_type'] ?? null;

        return [
            'type' => BillType::from($data['type']),
            'title' => $data['title'] ?? null,
            'description' => $data['description'] ?? null,
            'total_amount' => (int) $data['total_amount'],
            'split_method' => SplitMethod::from($data['split_method']),
            'split_config' => $this->config($data) ?: null,
            'all_units' => (bool) ($data['all_units'] ?? false),
            'payer' => $data['payer'],
            'due_date' => CarbonImmutable::parse($data['due_date'])->startOfDay(),
            'penalty_type' => $penalty,
            'penalty_value' => $penalty !== null ? $data['penalty_value'] : 0,
        ];
    }

    /**
     * @param  array<int, array{amount: int, basis: string}>  $shares
     * @return list<int>
     */
    private function createBills(BillBatch $batch, array $shares): array
    {
        $payers = $this->payersOf(array_keys($shares), $batch->payer);
        $ids = [];

        foreach ($shares as $unitId => $share) {
            [$owner, $tenant] = $payers[$unitId];
            $bill = new Bill;
            $bill->forceFill([
                'complex_id' => $batch->complex_id,
                'unit_id' => $unitId,
                'batch_id' => $batch->id,
                'period' => $batch->period,
                'payer' => self::side($owner, $tenant),
                'owner_payer_id' => $owner,
                'tenant_payer_id' => $tenant,
                'paid_amount' => 0,
                'status' => BillStatus::Unpaid,
                'due_date' => $batch->due_date,
                'issued_at' => now(),
                ...$this->amounts($batch, $share, 0.0, $owner !== null),
            ])->save();
            BillEvent::record($bill, BillEvent::ISSUED, null, (float) $share['amount']);
            $ids[] = $bill->id;
        }

        return $ids;
    }

    /**
     * @param  array{amount: int, basis: string}  $share
     * @return array<string, mixed>
     */
    private function amounts(BillBatch $batch, array $share, float $penalty, bool $ownerPays): array
    {
        $total = $share['amount'] + $penalty;

        return [
            'base_amount' => $share['amount'],
            'penalty_amount' => $penalty,
            'total_amount' => $total,
            'owner_amount' => $ownerPays ? $total : 0,
            'tenant_amount' => $ownerPays ? 0 : $total,
            'breakdown' => [['label' => $share['basis'], 'category' => $ownerPays ? 'owner' : 'tenant', 'amount' => $share['amount']]],
        ];
    }

    /**
     * سهمِ موجود با مبلغ و شرط‌های تازه.
     *
     * @param  array{amount: int, basis: string}  $share
     * @param  array{0: int|null, 1: int|null}|null  $payer  فقط وقتی پرداخت‌کننده عوض شده
     * @param  list<string>  $changes
     * @return bool چیزی که به پرداخت‌کننده مربوط است (مبلغ، مهلت یا خودِ او) عوض شد
     */
    private function rewrite(Bill $bill, BillBatch $batch, array $share, ?array $payer, bool $termsChanged, array $changes): bool
    {
        $old = (float) $bill->total_amount;
        $settled = $bill->status === BillStatus::Paid;

        if ($payer !== null) {
            $bill->forceFill(['payer' => self::side(...$payer), 'owner_payer_id' => $payer[0], 'tenant_payer_id' => $payer[1]]);
        }

        $penalty = (float) $bill->penalty_amount;
        if ($termsChanged) {
            $bill->due_date = $batch->due_date;
            // مهلت یا جریمه‌ی تازه: جریمه‌ی قبضِ باز از نو حساب می‌شود؛ قبضِ تسویه‌شده همان که پرداخته می‌ماند
            if (! $settled) {
                $penalty = 0.0;
                $bill->penalty_applied_on = null;
            }
        }

        $bill->forceFill($this->amounts($batch, $share, $penalty, $bill->owner_payer_id !== null));
        $total = (float) $bill->total_amount;
        $surplus = round((float) $bill->paid_amount - $total, 2);
        if ($surplus > 0) {
            $this->refunds->oweBillReduction($bill, $surplus, 'کاهش قبض '.$batch->name());
            $bill->paid_amount = $total;
        }

        $matters = $bill->isDirty(['total_amount', 'due_date', 'owner_payer_id', 'tenant_payer_id']);
        if (! $matters && $changes === []) {
            return false;
        }
        $bill->syncStatus();
        BillEvent::record($bill, BillEvent::EDITED, $old, $total, mb_substr(implode('؛ ', $changes), 0, 255) ?: null);
        $this->penalty->apply($bill->id);

        return $matters;
    }

    private function principal(Bill $bill): float
    {
        return (float) $bill->total_amount - (float) $bill->penalty_amount;
    }

    /**
     * @param  Collection<int, Bill>  $bills
     * @param  array<int, array{amount: int, basis: string}>  $shares
     */
    private function assertPaymentsAcknowledged(Collection $bills, array $shares, bool $acknowledged): void
    {
        $affected = $bills->filter(fn (Bill $b) => (float) $b->paid_amount > 0
            && (! isset($shares[$b->unit_id]) || abs($shares[$b->unit_id]['amount'] - $this->principal($b)) >= 0.01));

        if ($affected->isNotEmpty() && ! $acknowledged) {
            throw DomainException::conflict(
                'این تغییر سهم '.Jalali::digits($affected->count()).' واحد را که پرداخت کرده‌اند عوض می‌کند: مازاد در «بازپرداخت‌های معوق» می‌آید و کمبود دوباره بدهی می‌شود.',
                'bill.payments_affected',
            );
        }
    }

    /** @param  Collection<int, Bill>  $bills */
    private function assertNoPayments(Collection $bills): void
    {
        $busy = $bills->contains(fn (Bill $b) => (float) $b->paid_amount > 0)
            || Payment::withoutGlobalScopes()->whereIn('bill_id', $bills->pluck('id'))->where('status', PaymentStatus::Pending->value)->whereNotNull('receipt_path')->exists();

        if ($busy) {
            throw DomainException::conflict('برای این قبض پرداخت یا رسید ثبت شده است؛ پرداخت‌کننده را دیگر نمی‌شود عوض کرد. قبض را حذف و دوباره صادر کنید.', 'bill.payer_locked');
        }
    }

    /**
     * پرداخت‌کننده‌ی هر واحد در همین لحظه («جزئیات ۲»، بندِ ۱۴): مالکِ بیشترین سهم، یا مستأجرِ فعلی.
     *
     *   • «مالک» و «مستأجر» دقیق‌اند: قبضِ مستأجر هیچ‌گاه گردنِ مالک نمی‌افتد و برعکس. واحدی که آن نفر را ندارد صدور را با نامِ
     *     خودش رد می‌کند.
     *   • دو حالتِ «اول … بعد …» در نبودِ اولی سراغِ دومی می‌روند. واحدی که هیچ‌کدام را ندارد سهمش بی پرداخت‌کننده می‌ماند و به
     *     نخستین ساکنش می‌رسد؛ در پیش‌نمایش «ثبت نشده» دیده می‌شود.
     *
     * @param  list<int>  $unitIds
     * @return array<int, array{0: int|null, 1: int|null}> [مالک، مستأجر] — همیشه حداکثر یکی پر است
     */
    private function payersOf(array $unitIds, string $payer): array
    {
        $rows = DB::table('unit_user')->whereIn('unit_id', $unitIds)->where('is_current', true)
            ->orderByDesc('share_percent')->orderBy('id')->get(['unit_id', 'user_id', 'relation'])->groupBy('unit_id');
        $order = match ($payer) {
            BillBatch::OWNER => [BillBatch::OWNER],
            BillBatch::OWNER_FIRST => [BillBatch::OWNER, BillBatch::TENANT],
            BillBatch::TENANT_FIRST => [BillBatch::TENANT, BillBatch::OWNER],
            default => [BillBatch::TENANT],
        };

        $payers = $missing = [];
        foreach ($unitIds as $id) {
            $payers[$id] = [null, null];
            foreach ($order as $relation) {
                $person = ($rows[$id] ?? collect())->firstWhere('relation', $relation)?->user_id;
                if ($person !== null) {
                    $payers[$id] = $relation === BillBatch::OWNER ? [(int) $person, null] : [null, (int) $person];

                    continue 2;
                }
            }
            if (count($order) === 1) {
                $missing[] = $id;
            }
        }

        if ($missing !== []) {
            $numbers = Unit::withoutGlobalScopes()->whereIn('id', $missing)->orderByRaw('unit_number + 0, length(unit_number), unit_number')->pluck('unit_number')
                ->map(fn (string $n): string => Jalali::digits($n))->all();
            throw ValidationException::withMessages(['payer' => 'این واحدها '.($payer === BillBatch::OWNER ? 'مالک' : 'مستأجر').' ثبت‌شده ندارند: '.BillSplit::unitList($numbers)
                .'. این واحدها را از انتخاب بردارید یا پرداخت‌کننده را «'.BillBatch::payerLabel($payer === BillBatch::OWNER ? BillBatch::OWNER_FIRST : BillBatch::TENANT_FIRST).'» بگذارید.']);
        }

        return $payers;
    }

    /** پرداخت‌کننده‌ی واقعیِ یک سهم؛ null یعنی واحد هنوز کسی ندارد */
    private static function side(?int $owner, ?int $tenant): ?string
    {
        return match (true) {
            $owner !== null => BillBatch::OWNER,
            $tenant !== null => BillBatch::TENANT,
            default => null,
        };
    }

    /** @param  list<array{path: string, name: string}>  $files */
    private function addFiles(BillBatch $batch, array $files): void
    {
        foreach ($files as $file) {
            (new BillFile)->forceFill(['complex_id' => $batch->complex_id, 'batch_id' => $batch->id, ...$file])->save();
        }
    }

    /** @return list<string> تغییرها به زبانِ آدم، برای تاریخچه */
    private function describe(BillBatch $before, BillBatch $after): array
    {
        $currency = $after->complex->currencyLabel();
        $money = fn (BillBatch $b) => Jalali::money($b->total_amount).' '.$currency;
        $penalty = fn (BillBatch $b) => $b->penaltyLabel($currency) ?? 'ندارد';
        $fields = [
            'نام' => fn (BillBatch $b) => $b->name(),
            'مبلغ کل' => $money,
            'روش تقسیم' => fn (BillBatch $b) => $b->split_method->label(),
            'مهلت' => fn (BillBatch $b) => Jalali::date($b->due_date),
            'جریمه' => fn (BillBatch $b) => Jalali::digits($penalty($b)),
            'پرداخت‌کننده' => fn (BillBatch $b) => BillBatch::payerLabel($b->payer),
        ];

        $changes = [];
        foreach ($fields as $label => $read) {
            if ($read($before) !== $read($after)) {
                $changes[] = $label.': '.$read($before).' ← '.$read($after);
            }
        }
        if ($before->description !== $after->description) {
            $changes[] = 'توضیحات عوض شد';
        }

        return $changes;
    }

    /** @param  array<string, mixed>  $properties */
    private function audit(BillBatch $batch, string $action, string $description, array $properties): void
    {
        Audit::log($action, $description.' «'.$batch->name().'»', $batch, $properties, $batch->complex_id);
    }

    /**
     * خبر به پرداخت‌کننده‌ها، بیرون از تراکنش — اعلانِ قبضی که برگشت خورده نباید برود.
     *
     * @param  list<int>  $billIds
     */
    private function notify(BillBatch $batch, array $billIds, string $what): void
    {
        $bills = Bill::withoutGlobalScopes()->whereIn('id', $billIds)->get();
        $users = User::withoutGlobalScopes()->whereIn('id', $bills->map(fn (Bill $b) => $b->owner_payer_id ?? $b->tenant_payer_id)->filter())->get()->keyBy('id');

        foreach ($bills as $bill) {
            $user = $users[$bill->owner_payer_id ?? $bill->tenant_payer_id] ?? null;
            if ($user !== null) {
                Notification::send($user, new BillChangedNotification($bill, $batch, $what));
            }
        }
    }
}
