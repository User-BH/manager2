<?php

namespace App\Services\Charge;

use App\Enums\BillStatus;
use App\Enums\BillType;
use App\Enums\SplitMethod;
use App\Exceptions\DomainException;
use App\Models\Bill;
use App\Models\BillBatch;
use App\Models\Complex;
use App\Models\Unit;
use App\Models\UnitDeclaration;
use App\Models\UnitRent;
use App\Models\User;
use App\Services\Finance\Revisions;
use App\Support\Audit;
use App\Support\Information\UnitNumber;
use App\Support\Jalali;
use App\Support\SearchTerm;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * اجاره‌بها (۱۶/۹؛ «تجاری - مدیر»، مالی ۱): تعیینِ مبلغِ ماهانه‌ی هر واحد، و صدور از روی همان جدول.
 *
 *   • مبلغ به **ریال** نوشته می‌شود و هنگامِ صدور به واحدِ پولِ مجتمع درمی‌آید.
 *   • اجاره‌ی صادرشده یک `BillBatch` از نوعِ `rent` است؛ پس صورت‌حساب، پرداخت، رسید، جریمه، حذف، تاریخچه و گزارشش همان
 *     قبض است و مسیرِ پولیِ دومی ساخته نمی‌شود.
 *   • واحدی که مبلغ یا پرداخت‌کننده ندارد صادر نمی‌شود و دلیلش گفته می‌شود. اجاره‌ی «مستأجر» در واحدِ
 *     بی مستأجر گردنِ مالک نمی‌افتد (برخلافِ قبض: آن‌جا هزینه‌ی واحد است، این‌جا اجاره‌ای نیست).
 *   • مدتِ اجاره این‌جا نیست («جزئیات ۲»، بندِ ۱۲)؛ پایانِ قرارداد را «قراردادها» یادآوری می‌کند.
 *   • هر واحد در هر ماه یک اجاره؛ مرزش زیرِ قفلِ مجتمع در `BillIssuer`.
 */
final class RentDesk
{
    private const PER_PAGE = 50;

    public function __construct(private readonly BillIssuer $issuer) {}

    /** @return LengthAwarePaginator<int, Unit> جدولِ «تعیین اجاره‌بها» با جستجوی شماره‌ی واحد، نامِ مالک یا مستأجر و نامِ کسب‌وکار */
    public function units(Complex $complex, string $search): LengthAwarePaginator
    {
        $term = SearchTerm::parse($search);

        return Unit::query()->where('complex_id', $complex->id)->where('is_active', true)
            ->when($term->exactUnit, fn ($q) => $q->whereRaw(SearchTerm::unitSql('unit_number').' = ?', [UnitNumber::key((string) $term->unit)]))
            ->when(! $term->exactUnit, function ($q) use ($complex, $search): void {
                foreach (SearchTerm::words($search) as $word) {
                    // رقمِ کوتاه شماره‌ی واحد است، نه تکه‌ای از هر موبایلی
                    $person = preg_match('/^\d{1,3}$/', $word) === 1 ? ['users.name'] : ['users.name', 'users.phone'];
                    $q->where(fn ($any) => $any
                        ->where(fn ($unit) => SearchTerm::loose($unit, ['unit_number', DB::raw("'واحد'"), 'details->business_name'], $word))
                        ->orWhereHas('residents', fn ($r) => SearchTerm::loose($r->where('unit_user.is_current', true), $person, $word))
                        ->orWhereIn('id', SearchTerm::loose(UnitDeclaration::query()->where('complex_id', $complex->id)->whereNotNull('unit_id'), ['details->business_name'], $word)->select('unit_id')));
                }
            })
            ->with(['owners:id,name', 'tenants:id,name'])
            ->orderByRaw('unit_number + 0, length(unit_number), unit_number')->paginate(self::PER_PAGE);
    }

    /**
     * نامِ کسب‌وکارِ چند واحد: نوشته‌ی مالک، بعد مستأجر، بعد ثبت‌شده‌ی مدیر («جزئیات ۲»، بندِ ۱۲). هر بار از خودِ فرم‌ها خوانده
     * می‌شود، پس با نوشتنِ هر کدام جدول هم پر است.
     *
     * @param  array<int, Unit>  $units  با رابطه‌ی `owners` و `tenants`
     * @return array<int, string|null>
     */
    public function businessNames(Complex $complex, array $units): array
    {
        $people = collect($units)->flatMap(fn (Unit $u) => [...$u->owners->modelKeys(), ...$u->tenants->modelKeys()])->unique()->values();
        $written = UnitDeclaration::query()->where('complex_id', $complex->id)->whereIn('user_id', $people)->get()->keyBy('user_id');

        $names = [];
        foreach ($units as $unit) {
            $name = null;
            foreach ([...$unit->owners->modelKeys(), ...$unit->tenants->modelKeys()] as $id) {
                $form = $written->get($id);
                $name ??= $form !== null && $form->describes($unit) ? (trim((string) ($form->details['business_name'] ?? '')) ?: null) : null;
            }
            $names[$unit->id] = $name ?? (trim((string) ($unit->details['business_name'] ?? '')) ?: null);
        }

        return $names;
    }

    /**
     * اجاره‌بهای ثبت‌شده در «قراردادها» برای مالک و مستأجرِ **امروزِ** هر واحد؛ قراردادِ کسی که رفته حساب نیست. از چند مالکِ یک
     * واحد، نخستین کسی که اجاره‌بها دارد.
     *
     * @param  list<int>|null  $unitIds  null یعنی همه‌ی واحدهای فعال
     * @return array<int, array{owner?: array{amountRial: int, person: string}, tenant?: array{amountRial: int, person: string}}>
     */
    public function contractRents(Complex $complex, ?array $unitIds = null): array
    {
        $rows = DB::table('unit_user as uu')
            ->join('contract_terms as ct', fn ($join) => $join->on('ct.user_id', '=', 'uu.user_id')->on('ct.unit_id', '=', 'uu.unit_id')->on('ct.complex_id', '=', 'uu.complex_id'))
            ->join('users as u', 'u.id', '=', 'uu.user_id')
            ->where('uu.complex_id', $complex->id)->where('uu.is_current', true)->whereNotNull('ct.rent_rial')
            ->when($unitIds !== null, fn ($q) => $q->whereIn('uu.unit_id', $unitIds))
            ->orderBy('uu.id')->get(['uu.unit_id', 'uu.relation', 'ct.rent_rial', 'u.name']);

        $rents = [];
        foreach ($rows as $row) {
            $rents[(int) $row->unit_id][(string) $row->relation] ??= ['amountRial' => (int) $row->rent_rial, 'person' => (string) $row->name];
        }

        return $rents;
    }

    public function set(Unit $unit, ?int $amountRial, User $by): UnitRent
    {
        return DB::transaction(function () use ($unit, $amountRial, $by): UnitRent {
            // قفلِ خودِ واحد: نخستین ثبت ردیفی برای قفل ندارد و دو درخواستِ هم‌زمان به قیدِ یکتا می‌خوردند
            Unit::query()->whereKey($unit->id)->lockForUpdate()->firstOrFail();
            $rent = UnitRent::query()->where('unit_id', $unit->id)->first();
            if ($rent === null || $rent->amount_rial !== $amountRial) {
                $rent = $this->write($unit, $rent, $amountRial, null, $by);
                Audit::log('rent.set', 'تعیین اجاره‌بهای واحد '.$unit->unit_number, $unit, ['amount_rial' => $amountRial]);
            }

            return $rent;
        }, attempts: 3);
    }

    /**
     * پر کردنِ یک‌جای جدول از «قراردادها» («جزئیات ۲»، بندِ ۱۲). `any` یعنی قراردادِ مالک و اگر نبود مستأجر. واحدی که قراردادِ
     * خواسته‌شده را ندارد دست نمی‌خورد: مبلغی که مدیر دستی نوشته با این کار پاک نمی‌شود.
     *
     * @param  'any'|'owner'|'tenant'  $source
     * @return array{applied: int, same: int, without: list<string>}
     */
    public function applyContracts(Complex $complex, string $source, User $by): array
    {
        return DB::transaction(function () use ($complex, $source, $by): array {
            // همان قفلِ مجتمع که صدور می‌گیرد: جدول وسطِ صدورِ اجاره عوض نمی‌شود
            Complex::query()->whereKey($complex->id)->lockForUpdate()->firstOrFail();
            $units = Unit::query()->where('complex_id', $complex->id)->where('is_active', true)
                ->orderByRaw('unit_number + 0, length(unit_number), unit_number')->lockForUpdate()->get();
            $rents = UnitRent::query()->where('complex_id', $complex->id)->get()->keyBy('unit_id');
            $contracts = $this->contractRents($complex);
            $applied = $same = 0;
            $without = [];

            foreach ($units as $unit) {
                $contract = $source === 'any'
                    ? $contracts[$unit->id]['owner'] ?? $contracts[$unit->id]['tenant'] ?? null
                    : $contracts[$unit->id][$source] ?? null;
                $rent = $rents->get($unit->id);
                if ($contract === null) {
                    $without[] = $unit->unit_number;
                } elseif ($rent?->amount_rial === $contract['amountRial']) {
                    $same++;
                } else {
                    $this->write($unit, $rent, $contract['amountRial'], 'از قرارداد '.$contract['person'], $by);
                    $applied++;
                }
            }

            if ($applied > 0) {
                Audit::log('rent.applied', 'اعمال اجاره‌بها از قراردادها برای '.$applied.' واحد', $complex, ['source' => $source, 'applied' => $applied, 'without' => count($without)]);
            }

            return ['applied' => $applied, 'same' => $same, 'without' => $without];
        }, attempts: 3);
    }

    private function write(Unit $unit, ?UnitRent $rent, ?int $amountRial, ?string $note, User $by): UnitRent
    {
        $rent ??= (new UnitRent)->forceFill(['complex_id' => $unit->complex_id, 'unit_id' => $unit->id]);
        $before = self::readable($rent);
        $rent->forceFill(['amount_rial' => $amountRial, 'note' => $note]);
        $rent->forceFill(['revisions' => Revisions::append($rent->revisions, $by, Revisions::diff($before, self::readable($rent)))])->save();

        return $rent;
    }

    /**
     * واحدها برای صدورِ یک ماه: مبلغ به واحدِ پولِ مجتمع، پرداخت‌کننده، و اگر آماده نیست دلیلش.
     *
     * @param  list<int>|null  $unitIds  null یعنی همه‌ی واحدهای فعال
     * @return Collection<int, array{unitId: int, unitNumber: string, amount: int, payer: string|null, problem: string|null}>
     */
    public function candidates(Complex $complex, string $period, string $payer, ?array $unitIds = null): Collection
    {
        $units = Unit::query()->where('complex_id', $complex->id)->where('is_active', true)
            ->when($unitIds !== null, fn ($q) => $q->whereIn('id', $unitIds))
            ->with(['owners:id,name', 'tenants:id,name'])->orderByRaw('unit_number + 0, length(unit_number), unit_number')->get();
        if ($unitIds !== null && $units->count() !== count(array_unique($unitIds))) {
            throw ValidationException::withMessages(['unit_ids' => 'واحدهای انتخاب‌شده معتبر نیستند.']);
        }

        $rents = UnitRent::query()->where('complex_id', $complex->id)->get()->keyBy('unit_id');
        $issued = $this->issuedUnits($complex, $period);

        /** @var Collection<int, array{unitId: int, unitNumber: string, amount: int, payer: string|null, problem: string|null}> $rows */
        $rows = collect($units->all())->map(function (Unit $unit) use ($complex, $payer, $rents, $issued): array {
            $rent = $rents[$unit->id] ?? null;
            $person = self::person($unit, $payer);

            return [
                'unitId' => $unit->id,
                'unitNumber' => $unit->unit_number,
                'amount' => $complex->fromRial((int) $rent?->amount_rial),
                'payer' => $person,
                'problem' => match (true) {
                    isset($issued[$unit->id]) => 'اجاره‌ی این ماه صادر شده است',
                    (int) $rent?->amount_rial === 0 => 'مبلغ اجاره تعیین نشده است',
                    $person === null => $payer === BillBatch::OWNER ? 'مالکی ثبت نشده است' : 'مستأجری ثبت نشده است',
                    default => null,
                },
            ];
        });

        return $rows;
    }

    /** نامِ مالک یا مستأجرِ فعلیِ واحد؛ رابطه از پیش بارگذاری شده */
    public static function person(Unit $unit, string $payer): ?string
    {
        $person = ($payer === BillBatch::OWNER ? $unit->owners : $unit->tenants)->first();

        return $person instanceof User ? $person->name : null;
    }

    /**
     * صدور برای یک ماه. «همه» یعنی همه‌ی واحدهای آماده و بقیه با دلیل گزارش می‌شوند؛ در انتخابِ دستی، واحدِ ناآماده خطاست.
     *
     * @param  array{period: string, payer: string, all_units: bool, unit_ids?: list<int>|null, due_date: string, penalty_type?: string|null, penalty_value?: int|float|string|null, description?: string|null}  $data
     * @param  list<int>|null  $only  واحدهای صدورِ خودکار؛ واحدِ ناآماده یا حذف‌شده‌اش رد می‌شود، نه خطا
     * @return array{batch: BillBatch|null, issued: int, skipped: list<string>}
     */
    public function issue(Complex $complex, array $data, ?User $by, ?array $only = null): array
    {
        $rows = $this->candidates($complex, $data['period'], $data['payer'], $data['all_units'] ? null : array_map('intval', $data['unit_ids'] ?? []));
        if ($only !== null) {
            $rows = $rows->whereIn('unitId', $only);
        }
        [$ready, $blocked] = $rows->partition(fn (array $row) => $row['problem'] === null);
        $skipped = $blocked->map(fn (array $row) => 'واحد '.$row['unitNumber'].': '.$row['problem'])->values()->all();

        if (($skipped !== [] && ! $data['all_units']) || ($by !== null && $ready->isEmpty())) {
            throw ValidationException::withMessages(['unit_ids' => $skipped === [] ? 'حداقل یک واحد را انتخاب کنید.' : implode('؛ ', array_slice($skipped, 0, 10))]);
        }
        if ($ready->isEmpty()) {
            return ['batch' => null, 'issued' => 0, 'skipped' => $skipped];
        }

        $batch = $this->issuer->issue($complex, [
            ...$this->form($data, $ready->pluck('amount', 'unitId')->all()),
            'period' => $data['period'],
        ], $by, kind: BillBatch::RENT);

        return ['batch' => $batch, 'issued' => $ready->count(), 'skipped' => $skipped];
    }

    /**
     * اصلاحِ اجاره‌ی صادرشده: مبلغ‌ها، مهلت، جریمه، پرداخت‌کننده؛ واحدی که در `amounts` نباشد از این اجاره حذف می‌شود.
     *
     * @param  array{amounts: array<int, int>, payer: string, due_date: string, penalty_type?: string|null, penalty_value?: int|float|string|null, description?: string|null, acknowledge_payments?: bool}  $data
     */
    public function update(BillBatch $batch, array $data, User $by): BillBatch
    {
        $billed = $batch->activeBills()->pluck('unit_id')->all();
        $amounts = array_map('intval', $data['amounts']);
        if ($amounts === [] || array_diff(array_keys($amounts), $billed) !== []) {
            throw ValidationException::withMessages(['amounts' => 'فقط مبلغ واحدهای همین اجاره را می‌شود تغییر داد؛ برای حذف همه، خود اجاره را حذف کنید.']);
        }
        if ($data['payer'] !== $batch->payer) {
            $missing = Unit::query()->whereIn('id', array_keys($amounts))->whereDoesntHave($data['payer'] === BillBatch::OWNER ? 'owners' : 'tenants')->pluck('unit_number');
            if ($missing->isNotEmpty()) {
                throw ValidationException::withMessages(['payer' => ($data['payer'] === BillBatch::OWNER ? 'مالک' : 'مستأجر').' این واحدها ثبت نشده است: '.$missing->implode('، ')]);
            }
        }

        return $this->issuer->update($batch, $this->form($data, $amounts) + ['acknowledge_payments' => $data['acknowledge_payments'] ?? false], $by);
    }

    /** @return array<int, true> واحدهایی که اجاره‌ی این ماهشان صادر شده و حذف نشده است */
    private function issuedUnits(Complex $complex, string $period): array
    {
        $ids = Bill::query()->where('bills.complex_id', $complex->id)->where('bills.period', $period)->where('bills.status', '!=', BillStatus::Void->value)
            ->whereHas('batch', fn ($q) => $q->where('kind', BillBatch::RENT))->pluck('unit_id')->all();

        return array_fill_keys(array_map('intval', $ids), true);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<int, int>  $amounts
     * @return array<string, mixed>
     */
    private function form(array $data, array $amounts): array
    {
        return [
            'type' => BillType::Rent->value,
            'description' => $data['description'] ?? null,
            'total_amount' => array_sum($amounts),
            'split_method' => SplitMethod::Custom->value,
            'shares' => $amounts,
            'all_units' => false,
            'unit_ids' => array_keys($amounts),
            'payer' => $data['payer'],
            'due_date' => CarbonImmutable::parse($data['due_date'])->toDateString(),
            'penalty_type' => $data['penalty_type'] ?? null,
            'penalty_value' => $data['penalty_value'] ?? null,
        ];
    }

    /** @return array<string, string|null> */
    private static function readable(UnitRent $rent): array
    {
        return ['مبلغ' => $rent->amount_rial !== null ? Jalali::money($rent->amount_rial).' ریال' : null, 'توضیحات' => $rent->note];
    }

    /** اجاره از مسیرِ خودش اصلاح می‌شود، نه از فرمِ قبض (نوع و تقسیمش مالِ جدولِ اجاره است) */
    public static function assertRent(BillBatch $batch, bool $rent = true): void
    {
        if (($batch->kind === BillBatch::RENT) !== $rent) {
            throw DomainException::invalid($rent ? 'این قبض اجاره‌بها نیست.' : 'اجاره‌بها از صفحه‌ی «اجاره‌بها» ویرایش می‌شود.', 'bill.kind');
        }
    }
}
