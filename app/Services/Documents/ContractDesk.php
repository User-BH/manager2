<?php

namespace App\Services\Documents;

use App\Enums\ResidentRelation;
use App\Models\Complex;
use App\Models\ComplexMembership;
use App\Models\ContractTerm;
use App\Models\Unit;
use App\Models\User;
use App\Services\Account\ComplexMembers;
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
 * ثبتِ قرارداد به جدولِ «تعیین اجاره‌بها» دست نمی‌زند («جزئیات ۲»، بندِ ۱۲): مدیر از همان جدول با دکمه‌های «اعمال اجاره‌بها» و با
 * تأیید می‌گوید مبلغِ مالک یا مستأجر بنشیند (`RentDesk::applyContracts`).
 */
final class ContractDesk
{
    private const PER_PAGE = 20;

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
     */
    public function save(Complex $complex, User $person, ?Unit $unit, array $data, User $by): void
    {
        DB::transaction(function () use ($complex, $person, $unit, $data, $by): void {
            // قفلِ حسابِ همان نفر: نخستین ثبت ردیفی برای قفل ندارد
            User::withoutGlobalScopes()->whereKey($person->id)->lockForUpdate()->firstOrFail();
            $term = ContractTerm::query()->where('complex_id', $complex->id)->where('user_id', $person->id)->where('unit_id', $unit?->id)->first()
                ?? (new ContractTerm)->forceFill(['complex_id' => $complex->id, 'user_id' => $person->id, 'unit_id' => $unit?->id]);

            $before = self::readable($term);
            $term->forceFill(['extras' => $data['extras'] === [] ? null : $data['extras']] + $data);
            $after = self::readable($term);
            $changes = Revisions::diff($before, $after);
            if ($changes === []) {
                return;
            }

            $term->forceFill(['revisions' => Revisions::append($term->revisions, $by, $changes)])->save();
            Audit::log('contract.terms', 'ثبت مبالغ قرارداد '.$person->name, $person, ['changes' => $changes]);
        }, attempts: 3);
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
