<?php

namespace App\Services\Account;

use App\Enums\ComplexType;
use App\Enums\UserRole;
use App\Models\Complex;
use App\Models\ComplexMembership;
use App\Models\DeletionRecord;
use App\Models\Unit;
use App\Models\User;
use App\Support\DemoData;
use App\Support\Jalali;
use App\Support\SearchTerm;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

/**
 * تاریخچه‌ی «حذف شده‌ها» ِ سوپر ادمین («جزئیات ۸»، بندِ ۱).
 *
 * هر دو نوشتن **درونِ تراکنشِ خودِ حذف** و پیش از پاک شدن صدا زده می‌شوند: حذفی که انجام شد بی ردیف نمی‌ماند و حذفی که برگشت ردیف
 * ندارد.
 */
final class DeletionHistory
{
    public function user(User $by, User $target): void
    {
        $live = ComplexMembership::withoutGlobalScopes()->live()->where('user_id', $target->id)->orderBy('id')->get();
        $names = Complex::withoutGlobalScopes()->whereKey($live->pluck('complex_id'))->pluck('name', 'id');

        $this->write(DeletionRecord::USER, $by, $target->id, $target->name ?: (string) $target->phone, (bool) $target->is_demo, [
            'phone' => $target->phone,
            'details' => [
                'role' => $target->role->value,
                'registeredAt' => $target->created_at?->toIso8601String(),
                'complexes' => $live->map(fn (ComplexMembership $m): array => [
                    'name' => (string) ($names[$m->complex_id] ?? ''), 'role' => $m->role->label(),
                ])->values()->all(),
            ],
        ]);
    }

    /** پیش از بسته‌شدنِ عضویت‌ها، تا نامِ مدیر و شمارِ اعضا همان باشد که بود */
    public function complex(User $by, Complex $complex, ?string $reason): void
    {
        $live = ComplexMembership::withoutGlobalScopes()->live()->where('complex_id', $complex->id);
        $manager = User::withoutGlobalScopes()->whereIn('id', (clone $live)->where('role', UserRole::ComplexAdmin->value)->select('user_id'))->orderBy('id')->first();

        $this->write(DeletionRecord::COMPLEX, $by, $complex->id, $complex->name, $complex->is_demo, [
            'reason' => $reason,
            'details' => [
                'type' => $complex->type->value,
                'units' => Unit::withoutGlobalScopes()->where('complex_id', $complex->id)->count(),
                'members' => (clone $live)->distinct()->count('user_id'),
                'manager' => $manager?->name,
                'managerPhone' => $manager?->phone,
                'createdAt' => $complex->created_at?->toIso8601String(),
            ],
        ]);
    }

    /**
     * تازه‌ترین حذف اول؛ ادمینِ واقعی فقط واقعی‌ها و ادمینِ آزمایشی فقط آزمایشی‌ها را می‌بیند.
     *
     * @param  array{0: CarbonInterface, 1: CarbonInterface}|null  $range
     * @return LengthAwarePaginator<int, DeletionRecord>
     */
    public function page(string $kind, User $viewer, string $search, ?array $range): LengthAwarePaginator
    {
        return DeletionRecord::query()->where('kind', $kind)->where('is_demo', DemoData::seenBy($viewer))
            ->when($range, fn (Builder $q, array $between) => $q->whereBetween('deleted_at', $between))
            ->when(trim($search) !== '', fn (Builder $q) => SearchTerm::loose($q, ['name', 'phone', 'deleted_by_name'], trim($search)))
            ->orderByDesc('deleted_at')->orderByDesc('id')->paginate(20);
    }

    /** @return array<string, mixed> */
    public function present(DeletionRecord $row): array
    {
        $was = $row->details ?? [];

        return [
            'id' => $row->id,
            'name' => $row->name,
            'deletedAt' => Jalali::dateTime($row->deleted_at),
            'deletedBy' => $row->deleted_by_name,
            'reason' => $row->reason,
            ...($row->kind === DeletionRecord::USER ? [
                'phone' => $row->phone,
                'roleLabel' => UserRole::tryFrom((string) ($was['role'] ?? ''))?->label(),
                'complexes' => $was['complexes'] ?? [],
                'since' => isset($was['registeredAt']) ? Jalali::date($was['registeredAt']) : null,
            ] : [
                'typeLabel' => ComplexType::tryFrom((string) ($was['type'] ?? ''))?->label(),
                'units' => $was['units'] ?? null,
                'members' => $was['members'] ?? null,
                'manager' => $was['manager'] ?? null,
                'managerPhone' => $was['managerPhone'] ?? null,
                'since' => isset($was['createdAt']) ? Jalali::date($was['createdAt']) : null,
            ]),
        ];
    }

    /** @param  array<string, mixed>  $extra */
    private function write(string $kind, User $by, int $id, string $name, bool $demo, array $extra): void
    {
        DeletionRecord::create([
            'kind' => $kind, 'subject_id' => $id, 'name' => $name, 'is_demo' => $demo,
            'deleted_by' => $by->id, 'deleted_by_name' => $by->name, 'deleted_at' => now(), ...$extra,
        ]);
    }
}
