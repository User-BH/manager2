<?php

namespace App\Services\Documents;

use App\Enums\ResidentRelation;
use App\Models\Complex;
use App\Models\ComplexMembership;
use App\Models\ContractTerm;
use App\Models\Unit;
use App\Models\User;
use App\Services\Account\ComplexMembers;
use App\Services\Charge\RentDesk;
use App\Services\Finance\Revisions;
use App\Support\Audit;
use App\Support\Digits;
use App\Support\Information\UnitNumber;
use App\Support\Jalali;
use App\Support\SearchTerm;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * قراردادِ افراد با مدیر (۱۶/۱۱؛ «تجاری - مدیر»، مدیریت ۲): جدولِ افراد و مبالغِ هر قرارداد.
 *
 * اجاره‌بهای قرارداد جدولِ «تعیین اجاره‌بها» را خودکار پر می‌کند، و فقط وقتی همین‌جا عوض شده باشد: ویرایشِ یک مبلغِ دیگر نباید
 * اجاره‌ای را که مدیر بعداً دستی اصلاح کرده برگرداند. در واحدی که مستأجر دارد قراردادِ مستأجر ملاک است، نه مالک.
 */
final class ContractDesk
{
    private const PER_PAGE = 20;

    public function __construct(private readonly RentDesk $rents) {}

    /** @return LengthAwarePaginator<int, stdClass> مالک‌ها و مستأجرها به ترتیبِ واحد، و رفته‌هایی که قرارداد دارند */
    public function people(Complex $complex, string $search): LengthAwarePaginator
    {
        $unit = ComplexMembers::unitNumberSql('u.id', 'cm.complex_id');
        $people = DB::table('complex_memberships as cm')->join('users as u', 'u.id', '=', 'cm.user_id')
            ->where('cm.complex_id', $complex->id)->whereIn('cm.role', ['owner', 'tenant'])
            // از چند عضویتِ یک نفر (رفته و برگشته) آخری
            ->whereRaw('cm.id = (SELECT MAX(last.id) FROM complex_memberships last WHERE last.complex_id = cm.complex_id AND last.user_id = cm.user_id)')
            ->where(fn (Builder $q) => $q->whereIn('cm.status', ComplexMembership::LIVE)
                ->orWhereExists(fn (Builder $t) => $t->from('contract_terms as ct')->whereColumn('ct.user_id', 'cm.user_id')->whereColumn('ct.complex_id', 'cm.complex_id'))
                ->orWhereExists(fn (Builder $f) => $f->from('complex_files as cf')->whereColumn('cf.owner_id', 'cm.user_id')->whereColumn('cf.complex_id', 'cm.complex_id')->where('cf.owner_type', ContractShelves::PERSON)->whereNull('cf.removed_at')))
            ->selectRaw('u.id as id, u.name as name, u.phone as phone, cm.role as role, cm.status as status')
            ->selectRaw($unit.' as unit_number');

        $query = DB::query()->fromSub($people, 'people');
        $term = SearchTerm::parse($search);
        if ($term->exactUnit) {
            $query->where('unit_number', UnitNumber::key((string) $term->unit));
        } elseif ($term->text !== '') {
            $digits = (string) preg_replace('/\D/', '', (string) Digits::toLatin($term->text));
            $query->where(fn (Builder $q) => $q->where('name', 'like', "%{$term->text}%")
                // رقمِ کوتاه شماره‌ی واحد است، نه تکه‌ای از هر موبایلی
                ->when($digits !== '', fn (Builder $d) => $d->orWhere('unit_number', UnitNumber::key($digits)))
                ->when(strlen($digits) >= 4, fn (Builder $d) => $d->orWhere('phone', 'like', "%{$digits}%")));
        }

        return $query->orderByRaw("CASE WHEN status = 'ended' THEN 1 ELSE 0 END, CASE WHEN unit_number IS NULL THEN 1 ELSE 0 END, LENGTH(unit_number), unit_number")
            ->orderBy('role')->orderBy('id')->paginate(self::PER_PAGE);
    }

    /**
     * واحدهای این نفر برای فرمِ مبالغ: واحدهای فعلی و هر واحدی که قراردادش ثبت شده. بی واحد یک ردیفِ بی واحد.
     *
     * @return list<array{unitId: int|null, label: string, relation: string|null, current: bool}>
     */
    public function units(Complex $complex, User $person): array
    {
        $rows = DB::table('unit_user as uu')->join('units as un', 'un.id', '=', 'uu.unit_id')
            ->where('uu.complex_id', $complex->id)->where('uu.user_id', $person->id)->where('uu.is_current', true)->whereNull('un.deleted_at')
            ->orderByRaw('LENGTH(un.unit_number), un.unit_number')->get(['uu.unit_id', 'un.unit_number', 'uu.relation']);
        $units = $rows->map(fn (stdClass $r) => [
            'unitId' => (int) $r->unit_id, 'label' => 'واحد '.Jalali::digits((string) $r->unit_number),
            'relation' => ResidentRelation::tryFrom((string) $r->relation)?->label(), 'current' => true,
        ])->all();

        $past = ContractTerm::query()->where('complex_id', $complex->id)->where('user_id', $person->id)->with('unit:id,unit_number')->get()
            ->reject(fn (ContractTerm $t) => in_array($t->unit_id, array_column($units, 'unitId'), true));
        foreach ($past as $term) {
            $units[] = ['unitId' => $term->unit_id, 'label' => $term->unit ? 'واحد '.Jalali::digits($term->unit->unit_number) : 'بدون واحد', 'relation' => null, 'current' => false];
        }

        return array_values($units === [] ? [['unitId' => null, 'label' => 'بدون واحد', 'relation' => null, 'current' => true]] : $units);
    }

    /**
     * @param  array{rent_rial: int|null, increase_rial: int|null, extras: list<array{label: string, amount: int}>, starts_on: string|null, ends_on: string|null, note: string|null}  $data
     * @return bool آیا جدولِ اجاره‌بها هم به‌روز شد
     */
    public function save(Complex $complex, User $person, ?Unit $unit, array $data, User $by): bool
    {
        return DB::transaction(function () use ($complex, $person, $unit, $data, $by): bool {
            // قفلِ حسابِ همان نفر: نخستین ثبت ردیفی برای قفل ندارد
            User::withoutGlobalScopes()->whereKey($person->id)->lockForUpdate()->firstOrFail();
            $term = ContractTerm::query()->where('complex_id', $complex->id)->where('user_id', $person->id)->where('unit_id', $unit?->id)->first()
                ?? (new ContractTerm)->forceFill(['complex_id' => $complex->id, 'user_id' => $person->id, 'unit_id' => $unit?->id]);

            $before = self::readable($term);
            $term->forceFill(['extras' => $data['extras'] === [] ? null : $data['extras']] + $data);
            $after = self::readable($term);
            $changes = Revisions::diff($before, $after);
            if ($changes === []) {
                return false;
            }

            $term->forceFill(['revisions' => Revisions::append($term->revisions, $by, $changes)])->save();
            Audit::log('contract.terms', 'ثبتِ مبالغِ قراردادِ '.$person->name, $person, ['changes' => $changes]);

            $moved = array_filter(['اجاره‌بها', 'شروع', 'پایان'], fn (string $k) => ($before[$k] ?? null) !== $after[$k]) !== [];
            if ($unit === null || $term->rent_rial === null || ! $moved || ! $this->governs($unit, $person)) {
                return false;
            }
            $this->rents->set($unit, [
                'amount_rial' => $term->rent_rial, 'starts_on' => $term->starts_on?->toDateString(), 'ends_on' => $term->ends_on?->toDateString(), 'note' => 'از قراردادِ '.$person->name,
            ], $by);

            return true;
        }, attempts: 3);
    }

    /**
     * قراردادِ ملاکِ اجاره‌ی چند واحد، برای «برداشتن از قراردادها» در تعیینِ اجاره‌بها.
     *
     * @param  list<int>  $unitIds
     * @return array<int, array{amountRial: int, startsOn: string|null, endsOn: string|null, person: string}>
     */
    public function rentOf(Complex $complex, array $unitIds): array
    {
        $current = DB::table('unit_user')->where('complex_id', $complex->id)->whereIn('unit_id', $unitIds)->where('is_current', true)->get(['unit_id', 'user_id', 'relation'])->groupBy('unit_id');
        $result = [];
        foreach (ContractTerm::query()->where('complex_id', $complex->id)->whereIn('unit_id', $unitIds)->whereNotNull('rent_rial')->with('user:id,name')->get() as $term) {
            $people = $current->get((int) $term->unit_id, collect());
            $tenants = $people->where('relation', ResidentRelation::Tenant->value);
            if (($tenants->isNotEmpty() ? $tenants : $people)->contains('user_id', $term->user_id)) {
                $result[(int) $term->unit_id] = [
                    'amountRial' => (int) $term->rent_rial, 'startsOn' => $term->starts_on?->toDateString(),
                    'endsOn' => $term->ends_on?->toDateString(), 'person' => $term->user->name ?? '—',
                ];
            }
        }

        return $result;
    }

    private function governs(Unit $unit, User $person): bool
    {
        $current = DB::table('unit_user')->where('unit_id', $unit->id)->where('is_current', true)->get(['user_id', 'relation']);
        $tenants = $current->where('relation', ResidentRelation::Tenant->value);

        return ($tenants->isNotEmpty() ? $tenants : $current)->contains('user_id', $person->id);
    }

    /** @return array<string, string|null> */
    private static function readable(ContractTerm $term): array
    {
        $rial = fn (?int $amount): ?string => $amount !== null ? Jalali::money($amount).' ریال' : null;

        return [
            'اجاره‌بها' => $rial($term->rent_rial),
            'افزایش سالانه' => $rial($term->increase_rial),
            'مبالغ دیگر' => ($term->extras ?? []) === [] ? null : implode('، ', array_map(fn (array $e) => $e['label'].' '.$rial((int) $e['amount']), $term->extras ?? [])),
            'شروع' => $term->starts_on ? Jalali::date($term->starts_on->toDateString()) : null,
            'پایان' => $term->ends_on ? Jalali::date($term->ends_on->toDateString()) : null,
            'توضیحات' => $term->note,
        ];
    }
}
