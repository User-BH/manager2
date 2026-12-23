<?php

namespace Tests\Concerns;

use App\Enums\ManagerPermission;
use App\Enums\PlanTier;
use App\Enums\ResidentRelation;
use App\Enums\UserRole;
use App\Models\Complex;
use App\Models\Unit;
use App\Models\User;
use App\Services\Account\ManagerAuthority;
use App\Services\Units\TenureService;
use Illuminate\Support\Facades\DB;

/** یک مجتمع با مدیرِ اصلی و دو ساکن در دو واحد — برای آزمون‌های امورِ عمومی (۱۶/۱۰) */
trait BuildsCommunity
{
    protected Complex $complex;

    protected User $primary;

    protected User $owner;

    protected User $neighbor;

    protected Unit $ownerUnit;

    protected Unit $neighborUnit;

    protected function buildCommunity(PlanTier $tier = PlanTier::Advanced, string $type = 'residential'): void
    {
        $this->complex = Complex::factory()->create(['type' => $type]);
        TestPlans::subscribe($this->complex, $tier);
        $this->primary = User::factory()->create(['complex_id' => $this->complex->id, 'role' => UserRole::ComplexAdmin, 'is_active' => true, 'phone' => '09120000801', 'name' => 'مدیر اصلی']);
        [$this->owner, $this->ownerUnit] = $this->member('09120000803', 'ساکن یک', '21');
        [$this->neighbor, $this->neighborUnit] = $this->member('09120000804', 'همسایه', '22');
    }

    /** @return array{User, Unit} */
    protected function member(string $phone, string $name, string $number, ?Complex $complex = null): array
    {
        $complex ??= $this->complex;
        $unit = Unit::factory()->create(['complex_id' => $complex->id, 'unit_number' => $number]);
        $user = User::factory()->create(['complex_id' => $complex->id, 'role' => UserRole::Owner, 'is_active' => true, 'phone' => $phone, 'name' => $name]);
        app(TenureService::class)->open($unit, $user, ResidentRelation::Owner, 100, now()->subYear());

        return [$user, $unit];
    }

    /** مجوزِ مدیرِ فرعی، مستقیم روی عضویت؛ مسیرِ دادنش آزمونِ خودش را دارد */
    protected function permit(User $user, ManagerPermission ...$permissions): void
    {
        DB::table('complex_memberships')->where('user_id', $user->id)->where('complex_id', $this->complex->id)
            ->update(['permissions' => json_encode(array_map(fn (ManagerPermission $p) => $p->value, $permissions))]);
        app()->forgetInstance(ManagerAuthority::class);
    }

    protected function as(User $user): static
    {
        $this->flushSession();
        app()->forgetInstance(ManagerAuthority::class);

        return $this->actingAs(User::withoutGlobalScopes()->findOrFail($user->id));
    }
}
