<?php

namespace App\Services\Dashboard;

use App\Enums\ResidentRelation;
use App\Enums\UserRole;
use App\Models\Complex;
use App\Models\ComplexMembership;
use App\Models\UnitDeclaration;
use App\Models\UnitTenure;
use App\Services\Subscription\PlanGate;
use App\Support\Information\UnitNumber;
use Illuminate\Database\Eloquent\Builder;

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
 * از ۱۶/۶ اعلامِ عضوهایی که جا نداشتند هم با نام و شماره شمرده می‌شود.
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

        $members = self::members($complex->id)->where('status', ComplexMembership::ACTIVE)->count();
        if ($members > 2 * $purchased) {
            $issues[] = $this->issue('members', "اعضای مجتمع {$members} نفرند؛ سقف {$purchased} واحد خریداری‌شده ".(2 * $purchased).' نفر است.');
        }

        /*
         * هر واحد با همه‌ی کسانش: دوره‌های سکونتِ جاری، و اعلام‌هایی که جا نداشتند (`unit_id` خالی؛ ۱۶/۵). آن دومی‌ها را فقط
         * همین‌جا می‌شود دید: خودِ عضو هیچ خطایی نگرفته و منتظر است.
         */
        /** @var array<string, array{number: string, people: list<string>, owners: int, tenants: int}> $units */
        $units = [];
        $registered = 0;
        // فقط شماره‌هایی که کسی نوشته: واحدِ خالیِ جامانده از ساکنِ قبلی داشبورد را قفل نمی‌کند
        foreach ($this->occupants($complex->id) as [$number, $name, $relation, $placed]) {
            $key = UnitNumber::key($number);
            $registered += $placed && ! isset($units[$key]) ? 1 : 0;
            $units[$key] ??= ['number' => $number, 'people' => [], 'owners' => 0, 'tenants' => 0];
            $units[$key]['people'][] = $name;
            $units[$key][$relation === ResidentRelation::Owner ? 'owners' : 'tenants']++;
        }

        if (count($units) > $purchased) {
            // واحدهای «اضافه» اول آن‌هایی‌اند که فقط با اعلامِ اعضا آمده‌اند؛ نامشان می‌آید چون مدیر باید همان‌ها را بررسی کند
            $extra = $registered <= $purchased ? array_slice($units, $registered) : [];
            $issues[] = $this->issue('units', 'ساکنان '.count($units)." شماره واحد متفاوت نوشته‌اند، ولی اشتراک برای {$purchased} واحد است."
                .($extra !== [] ? ' شماره‌های اضافه: '.implode('، ', array_column($extra, 'number')).'.' : ''),
                null, array_merge([], ...array_column($extra, 'people')));
        }

        foreach ($units as $unit) {
            $people = count($unit['people']);
            if ($people > 2) {
                $issues[] = $this->issue('unit_people', "از واحد {$unit['number']}، {$people} نفر استفاده می‌کنند؛ هر واحد حداکثر دو نفر (یک مالک و یک مستأجر) دارد.", $unit['number'], $unit['people']);
            } elseif ($unit['owners'] > 1 || $unit['tenants'] > 1) {
                $issues[] = $this->issue('unit_roles', "برای واحد {$unit['number']} دو نفر خود را «".($unit['owners'] > 1 ? 'مالک' : 'مستأجر').'» نوشته‌اند؛ هر واحد یک مالک و یک مستأجر دارد.', $unit['number'], $unit['people']);
            }
        }

        return $issues;
    }

    /** @return iterable<array{string, string, ResidentRelation, bool}> شماره‌ی واحد، نام، نسبت، و این‌که در واحد جا گرفته یا منتظر است */
    private function occupants(int $complexId): iterable
    {
        $tenures = UnitTenure::withoutGlobalScopes()->current()->where('complex_id', $complexId)
            ->whereNotIn('user_id', $this->primaries($complexId))
            ->with(['unit' => fn ($q) => $q->withoutGlobalScopes(), 'user:id,name'])->orderBy('id')->get();
        foreach ($tenures as $tenure) {
            if ($tenure->unit !== null && ! $tenure->unit->trashed()) {
                yield [(string) $tenure->unit->unit_number, (string) $tenure->user?->name, $tenure->relation, true];
            }
        }

        $waiting = UnitDeclaration::withoutGlobalScopes()->where('complex_id', $complexId)->whereNull('unit_id')
            ->whereNotIn('user_id', $this->primaries($complexId))
            ->with('user:id,name')->orderBy('id')->get();
        foreach ($waiting as $declaration) {
            yield [$declaration->unit_number, (string) $declaration->user?->name, $declaration->relation, false];
        }
    }

    /**
     * جای خالی برای عضوِ تازه، یا null وقتی سقفی نیست (۱۶/۶: «نباید بیشتر از دو برابر تعداد واحد، افراد به مجتمع دعوت شوند»).
     * عضوِ معلق جایش را نگه می‌دارد، وگرنه با برداشتنِ تعلیق از سقف می‌گذشت.
     */
    public function seatsLeft(Complex $complex): ?int
    {
        $purchased = app(PlanGate::class)->purchasedUnits($complex);

        return $purchased === null ? null : 2 * $purchased - self::members($complex->id)->whereIn('status', ComplexMembership::LIVE)->count();
    }

    /** @return Builder<ComplexMembership> مدیرانِ اصلی عضوِ واحد شمرده نمی‌شوند، پس نوشته‌ی قبلی‌شان هم ناسازگاری نمی‌سازد */
    private function primaries(int $complexId): Builder
    {
        return ComplexMembership::withoutGlobalScopes()->active()->where('complex_id', $complexId)
            ->where('role', UserRole::ComplexAdmin->value)->select('user_id');
    }

    /** @return Builder<ComplexMembership> اعضایی که در سقف شمرده می‌شوند: همه جز مدیرانِ اصلی */
    private static function members(int $complexId): Builder
    {
        return ComplexMembership::withoutGlobalScopes()->where('complex_id', $complexId)
            ->where('role', '!=', UserRole::ComplexAdmin->value);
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
