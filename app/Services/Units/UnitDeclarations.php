<?php

namespace App\Services\Units;

use App\Enums\ComplexType;
use App\Enums\ResidentRelation;
use App\Enums\UserRole;
use App\Models\Complex;
use App\Models\ComplexMembership;
use App\Models\Unit;
use App\Models\UnitDeclaration;
use App\Models\UnitTenure;
use App\Models\User;
use App\Services\Account\MembershipLedger;
use App\Services\Subscription\PlanGate;
use App\Support\Audit;
use App\Support\Information\InformationForms;
use App\Support\Information\UnitNumber;
use Illuminate\Support\Facades\DB;

/**
 * «اطلاعات واحد» که خودِ عضو پر می‌کند (مرحلهٔ ۱۶ · فاز ۵؛ سندهای «مسکونی/تجاری - واحد» و «- مدیر»).
 *
 * سند چند چیز را با هم می‌خواهد:
 *   - عضو هر شماره‌ای بنویسد، هیچ خطایی نمی‌بیند («اصلاً ده نفر می‌توانند یک شماره واحد را بنویسند»)؛ ناسازگاری فقط
 *     داشبوردِ مدیر را قفل می‌کند (`CapacityCheck`).
 *   - اطلاعاتِ خودکار پر شود و مدیر دوباره ننویسد؛ ولی پس از «ثبت» ِ مدیر، ثبت‌شده‌ی او مبنا باشد.
 *
 * پس اعلام همیشه ذخیره می‌شود، و **اگر جایش باز باشد** به واحد وصل می‌شود: واحد ساخته یا پیدا می‌شود و دوره‌ی سکونت باز
 * می‌شود. جای پُر (مالک یا مستأجرِ دیگری همان‌جاست) یا ظرفیتِ تمام‌شده یعنی `unit_id` خالی می‌ماند.
 *
 * 🔴 نوشتنِ شماره‌ی واحدِ دیگران چیزی باز نمی‌کند: تا جای همان نسبت خالی نباشد دوره‌ای باز نمی‌شود، پس قبض و اطلاعاتِ آن
 * واحد دیده نمی‌شود. و مساحتِ واحدی که مدیر ثبت کرده با نوشته‌ی عضو عوض نمی‌شود (مبنای تقسیمِ قبض است).
 */
final class UnitDeclarations
{
    public function __construct(
        private readonly TenureService $tenures,
        private readonly MembershipLedger $ledger,
        private readonly PlanGate $plans,
    ) {}

    public function of(User $user, int $complexId): ?UnitDeclaration
    {
        return UnitDeclaration::withoutGlobalScopes()->where('complex_id', $complexId)->where('user_id', $user->id)->first();
    }

    /**
     * واحدی که **مدیر** (با دعوت یا تخصیص) به این عضو داده: شماره و نسبتش را عضو عوض نمی‌کند.
     */
    public function assignedTenure(User $user, int $complexId, ?UnitDeclaration $declaration): ?UnitTenure
    {
        $tenure = $this->currentTenure($user, $complexId);

        return $tenure !== null && $tenure->unit_id !== $declaration?->unit_id ? $tenure : null;
    }

    public function currentTenure(User $user, int $complexId): ?UnitTenure
    {
        return UnitTenure::withoutGlobalScopes()->current()->where('complex_id', $complexId)->where('user_id', $user->id)
            ->with(['unit' => fn ($q) => $q->withoutGlobalScopes()])->latest('id')->first();
    }

    /**
     * @param  array<string, mixed>  $details  سنجیده‌شده با `InformationForms::unit`
     */
    public function save(User $user, Complex $complex, string $number, ResidentRelation $relation, array $details): UnitDeclaration
    {
        return DB::transaction(function () use ($user, $complex, $number, $relation, $details): UnitDeclaration {
            // همه‌ی اعلام‌های یک مجتمع پشتِ هم: دو نفر هم‌زمان جای یک مستأجر را نمی‌گیرند و ظرفیت رد نمی‌شود
            Complex::withoutGlobalScopes()->lockForUpdate()->findOrFail($complex->id);

            $declaration = $this->of($user, $complex->id) ?? new UnitDeclaration(['complex_id' => $complex->id, 'user_id' => $user->id]);
            $assigned = $this->assignedTenure($user, $complex->id, $declaration->exists ? $declaration : null);
            if ($assigned !== null) {
                $number = (string) $assigned->unit?->unit_number;
                $relation = $assigned->relation;
            }

            $moved = $declaration->exists
                && (UnitNumber::key($declaration->unit_number) !== UnitNumber::key($number) || $declaration->relation !== $relation);
            if ($moved && $declaration->unit_id !== null && $assigned === null) {
                $this->leave($user, $complex->id);
                $declaration->unit_id = null;
            }

            $declaration->fill(['relation' => $relation, 'unit_number' => $number, 'details' => $details]);
            if ($assigned !== null) {
                $declaration->unit_id = $assigned->unit_id;
            }
            $declaration->save();

            $this->attach($declaration, $user, $complex);
            Audit::log('unit.declared', 'ثبت اطلاعات واحد به‌دست ساکن', $declaration, [
                'unit_number' => $declaration->unit_number,
                'relation' => $relation->value,
                'attached' => $declaration->unit_id !== null,
            ]);

            return $declaration;
        }, attempts: 3);
    }

    /**
     * مدیر واحد یا نسبتِ عضو را خودش تعیین کرد (۱۶/۶): اعلامِ عضو با همان یکی می‌شود، وگرنه نوشته‌ی اشتباهِ قبلی‌اش همچنان
     * «ناسازگاری» می‌ماند. جای خالی‌شده هم به منتظرِ بعدی می‌رسد.
     */
    public function assign(User $user, Complex $complex, Unit $unit, ResidentRelation $relation): void
    {
        $this->of($user, $complex->id)?->forceFill([
            'unit_id' => $unit->id, 'unit_number' => $unit->unit_number, 'relation' => $relation,
        ])->save();
        $this->reconcile($complex);
    }

    /**
     * اعلام‌های وصل‌نشده‌ی مجتمع را دوباره می‌سنجد — پس از رفتنِ کسی، افزایشِ واحد یا حذفِ واحد. به ترتیبِ ثبت.
     */
    public function reconcile(Complex $complex): void
    {
        DB::transaction(function () use ($complex): void {
            Complex::withoutGlobalScopes()->lockForUpdate()->findOrFail($complex->id);
            UnitDeclaration::withoutGlobalScopes()->where('complex_id', $complex->id)->whereNull('unit_id')
                // مدیرِ اصلی جای واحد نمی‌گیرد
                ->whereNotIn('user_id', ComplexMembership::withoutGlobalScopes()->active()->where('complex_id', $complex->id)
                    ->where('role', UserRole::ComplexAdmin->value)->select('user_id'))
                ->with('user')->orderBy('id')->get()
                ->each(function (UnitDeclaration $declaration) use ($complex): void {
                    if ($declaration->user !== null) {
                        $this->attach($declaration, $declaration->user, $complex);
                    }
                });
        }, attempts: 3);
    }

    /**
     * پایانِ عضویت: اعلامِ شخص می‌رود و داده‌ی شخصی‌اش از ردیفِ واحد پاک می‌شود؛ مشخصاتِ خودِ واحد می‌ماند (سندِ مدیر:
     * «فقط جای اسم و موبایل و نوع کسب و کار … حذف شود و باقی موارد از قبیل متراژ … باقی بماند»).
     */
    public function forget(User $user, int $complexId): void
    {
        $declaration = $this->of($user, $complexId);
        $unitIds = array_filter([$declaration?->unit_id, $this->currentTenure($user, $complexId)?->unit_id]);
        $declaration?->delete();

        foreach (Unit::withoutGlobalScopes()->whereIn('id', $unitIds)->get() as $unit) {
            $others = UnitTenure::withoutGlobalScopes()->current()->where('unit_id', $unit->id)->where('user_id', '!=', $user->id)->exists();
            if (! $others) {
                $this->clearPerson($unit);
            }
        }
    }

    /**
     * عضو مدیرِ اصلی شد («جزئیات ۱»، بندِ ۱۲): جایش در واحد باز می‌شود. نوشته‌اش می‌ماند (و اگر نداشت، از واحدی که مدیر داده
     * بود ساخته می‌شود) تا با بازگشت به داشبوردِ واحد همان واحد و نسبت را داشته باشد.
     */
    public function release(User $user, Complex $complex): void
    {
        $declaration = $this->of($user, $complex->id);
        $tenure = $this->currentTenure($user, $complex->id);

        if ($declaration !== null) {
            $declaration->forceFill(['unit_id' => null])->save();
        } elseif ($tenure?->unit !== null) {
            (new UnitDeclaration(['complex_id' => $complex->id, 'user_id' => $user->id]))
                ->fill(['relation' => $tenure->relation, 'unit_number' => $tenure->unit->unit_number, 'details' => []])->save();
        }

        if ($tenure !== null) {
            $this->tenures->close($tenure);
        }
    }

    /** شماره‌ی واحدِ امروزِ عضو — واحدِ فعلی، وگرنه شماره‌ای که خودش نوشته */
    public function numberOf(User $user, int $complexId): ?string
    {
        return $this->currentTenure($user, $complexId)?->unit->unit_number ?? $this->of($user, $complexId)?->unit_number;
    }

    private function attach(UnitDeclaration $declaration, User $user, Complex $complex): void
    {
        $unit = $declaration->unit_id !== null
            ? Unit::withoutGlobalScopes()->find($declaration->unit_id)
            : $this->place($declaration, $user, $complex);

        if ($unit === null) {
            return;
        }

        if ($declaration->unit_id !== $unit->id) {
            $declaration->forceFill(['unit_id' => $unit->id])->save();
        }
        $this->mirror($unit, $declaration, $complex->type);
        $this->syncRole($user, $complex, $declaration->relation);
    }

    /** واحدِ همین شماره با جای خالی برای همین نسبت، یا null */
    private function place(UnitDeclaration $declaration, User $user, Complex $complex): ?Unit
    {
        $key = UnitNumber::key($declaration->unit_number);
        $units = Unit::withoutGlobalScopes()->withTrashed()->where('complex_id', $complex->id)->get();
        $unit = $units->first(fn (Unit $u): bool => UnitNumber::key($u->unit_number) === $key);

        // واحدِ خالی هم جای تازه است: شماره‌ی متفاوتِ دیگری که کسی در آن زندگی می‌کند
        if ($unit === null || $unit->trashed() || ! UnitTenure::withoutGlobalScopes()->current()->where('unit_id', $unit->id)->exists()) {
            $purchased = $this->plans->purchasedUnits($complex);
            if ($purchased !== null && $this->plans->occupiedUnits($complex) >= $purchased) {
                return null;
            }
        }

        if ($unit !== null) {
            $taken = UnitTenure::withoutGlobalScopes()->current()->where('unit_id', $unit->id)
                ->where('relation', $declaration->relation)->where('user_id', '!=', $user->id)->exists();
            if ($taken) {
                return null;
            }
            // شماره‌ی واحدِ حذف‌شده رزرو است (یکتاییِ دیتابیس)؛ همان واحد با تاریخچه‌اش برمی‌گردد
            if ($unit->trashed()) {
                $unit->restore();
            }
        } else {
            $unit = Unit::create(['complex_id' => $complex->id, 'unit_number' => $declaration->unit_number]);
        }

        if ($this->currentTenure($user, $complex->id)?->unit_id !== $unit->id) {
            $this->tenures->open($unit, $user, $declaration->relation);
        }

        return $unit;
    }

    /**
     * ردیفِ واحد از نوشته‌ی عضو پر می‌شود: همه‌ی فیلدها تا وقتی مدیر ثبت نکرده؛ پس از آن فقط جای خالی و فیلدهای شخصی.
     */
    private function mirror(Unit $unit, UnitDeclaration $declaration, ComplexType $type): void
    {
        $registered = $unit->registered_at !== null;
        $details = $unit->details ?? [];
        $columns = [];

        foreach (InformationForms::labels(InformationForms::unit($type)) as $name => $label) {
            $value = $declaration->details[$name] ?? null;
            $column = in_array($name, InformationForms::UNIT_COLUMNS, true);
            $current = $column ? $unit->getAttribute($name) : ($details[$name] ?? null);
            $blank = $current === null || $current === '' || $current === [] || ($name === 'area' && (float) $current === 0.0);

            if ($value === null || ($registered && ! $blank && ! in_array($name, InformationForms::PERSON_FIELDS, true))) {
                continue;
            }
            $column ? $columns[$name] = $value : $details[$name] = $value;
        }

        $unit->forceFill([
            ...$columns,
            'details' => $details ?: null,
            'unit_type' => $unit->unit_type ?? $type->value,
            'information_completed_at' => $unit->information_completed_at ?? now(),
        ])->save();
    }

    private function clearPerson(Unit $unit): void
    {
        $unit->forceFill([
            'details' => array_diff_key($unit->details ?? [], array_flip(InformationForms::PERSON_FIELDS)) ?: null,
            'residents_count' => 1,
        ])->save();
    }

    private function leave(User $user, int $complexId): void
    {
        $tenure = $this->currentTenure($user, $complexId);
        if ($tenure !== null) {
            $this->tenures->close($tenure);
        }
    }

    /** نقشِ عضویت همان نسبتِ واحد است؛ بی این، مستأجر با نقشِ مالک قبضِ مالک را می‌دید */
    private function syncRole(User $user, Complex $complex, ResidentRelation $relation): void
    {
        $role = $relation === ResidentRelation::Owner ? UserRole::Owner : UserRole::Tenant;
        $membership = ComplexMembership::withoutGlobalScopes()->active()->where('user_id', $user->id)->where('complex_id', $complex->id)->first();

        if ($membership !== null && in_array($membership->role, [UserRole::Owner, UserRole::Tenant], true) && $membership->role !== $role) {
            $this->ledger->changeRole($user, $role, null, $complex->id);
        }
    }
}
