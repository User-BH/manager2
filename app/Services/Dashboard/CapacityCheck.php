<?php

namespace App\Services\Dashboard;

use App\Enums\ResidentRelation;
use App\Enums\UserRole;
use App\Models\Complex;
use App\Models\ComplexMembership;
use App\Models\Unit;
use App\Models\UnitTenure;
use App\Services\Subscription\PlanGate;

/**
 * ناسازگاریِ ظرفیت (مرحلهٔ ۱۶ · فاز ۱؛ فایلِ اجرایی، «محدودیت‌های تعداد واحد و اعضا»).
 *
 * چهار قاعده، از خودِ داده و نه از شمارنده‌ای که جا بماند:
 *   - اعضا ≤ ۲ × واحدهای خریداری‌شده (مدیرانِ اصلی بیرون از شمارش)؛
 *   - هر واحد حداکثر دو نفر؛
 *   - آن دو یک مالک و یک مستأجر (نه دو مالک، نه دو مستأجر)؛
 *   - شناسه‌های متمایزِ واحد ≤ خریداری‌شده.
 *
 * مجتمعی که `units_purchased` ندارد (خریدِ پیش از ۱۶/۱) سنجیده نمی‌شود — عددی برای مقایسه نیست. هر ردیف می‌گوید چه
 * چیزی، کجا و چه کسانی، تا مدیر بی حدس اصلاح کند؛ پس از اصلاح، درخواستِ بعدی خودش دوباره می‌سنجد (چیزی ذخیره نمی‌شود).
 * آشکارسازِ کامل‌تر (اعلامِ شماره‌ی واحد به‌دستِ عضو) در فاز ۶.
 */
final class CapacityCheck
{
    /**
     * `$purchased`: ظرفیتِ مؤثر اگر صدازننده پیش‌تر دانسته — `DashboardLock` آن را از کوئریِ دوره‌ی خودش می‌سازد تا
     * هر درخواست کوئریِ تازه نسازد؛ وگرنه از `PlanGate::purchasedUnits` (تعدادِ ویرایش‌شده، نه بیش از پرداخت‌شده‌ی
     * دوره‌ی جاری؛ ۱۶/۳).
     *
     * @return list<array{kind: string, message: string, unit: string|null, people: list<string>}>
     */
    public function issues(Complex $complex, ?int $purchased = null, bool $known = false): array
    {
        if (! $known) {
            $purchased = app(PlanGate::class)->purchasedUnits($complex);
        }
        if ($purchased === null) {
            return [];
        }

        $issues = [];

        $members = ComplexMembership::withoutGlobalScopes()->active()->where('complex_id', $complex->id)
            ->where(fn ($q) => $q->where('role', '!=', UserRole::ComplexAdmin->value)->orWhere('is_primary', false))
            ->count();
        if ($members > 2 * $purchased) {
            $issues[] = $this->issue('members', "اعضای مجتمع {$members} نفرند؛ سقفِ {$purchased} واحدِ خریداری‌شده ".(2 * $purchased).' نفر است.');
        }

        $units = Unit::withoutGlobalScopes()->where('complex_id', $complex->id)->count();
        if ($units > $purchased) {
            $issues[] = $this->issue('units', "{$units} واحد ثبت شده؛ اشتراک برای {$purchased} واحد است.");
        }

        $tenures = UnitTenure::withoutGlobalScopes()->current()
            ->whereHas('unit', fn ($q) => $q->withoutGlobalScopes()->where('complex_id', $complex->id))
            ->with(['unit' => fn ($q) => $q->withoutGlobalScopes(), 'user' => fn ($q) => $q->withoutGlobalScopes()])
            ->get()
            ->groupBy('unit_id');

        foreach ($tenures as $rows) {
            $unit = $rows->first()?->unit?->unit_number;
            $people = $rows->map(fn (UnitTenure $t) => (string) $t->user?->name)->values()->all();
            $owners = $rows->where('relation', ResidentRelation::Owner)->count();
            $tenants = $rows->where('relation', ResidentRelation::Tenant)->count();

            if ($rows->count() > 2) {
                $issues[] = $this->issue('unit_people', "واحدِ {$unit} {$rows->count()} نفر دارد؛ هر واحد حداکثر دو نفر.", $unit, $people);
            } elseif ($owners > 1 || $tenants > 1) {
                $issues[] = $this->issue('unit_roles', "واحدِ {$unit} باید یک مالک و یک مستأجر داشته باشد.", $unit, $people);
            }
        }

        return $issues;
    }

    /**
     * @param  list<string>  $people
     * @return array{kind: string, message: string, unit: string|null, people: list<string>}
     */
    private function issue(string $kind, string $message, ?string $unit = null, array $people = []): array
    {
        return ['kind' => $kind, 'message' => $message, 'unit' => $unit, 'people' => $people];
    }
}
