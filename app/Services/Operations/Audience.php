<?php

namespace App\Services\Operations;

use App\Enums\UserRole;
use App\Models\Complex;
use App\Models\ComplexMembership;
use App\Models\Unit;
use App\Services\Account\ComplexMembers;
use Illuminate\Validation\ValidationException;

/**
 * گیرندگانِ آنچه مدیر می‌فرستد (۱۶/۱۰): «برای یک نفر یا چند یا همه» — اطلاعیه، خسارت و شکایت. شناسه‌های درخواست فقط اگر مالِ
 * همین مجتمع باشند پذیرفته‌اند؛ شناسه‌ی بیگانه بی‌صدا نمی‌افتد، کلِ درخواست رد می‌شود.
 */
final class Audience
{
    /**
     * گزینه‌های فرم: واحدها و افراد، به ترتیبِ شماره‌ی واحد. شماره‌ی تلفن این‌جا نیست؛ مدیرِ فرعی فقط نام و واحد می‌بیند.
     *
     * @return array{units: list<array{value: int, label: string}>, people: list<array{value: int, label: string}>}
     */
    public static function options(Complex $complex): array
    {
        $units = Unit::query()->where('complex_id', $complex->id)->orderByRaw('unit_number + 0, length(unit_number), unit_number')->limit(500)->get(['id', 'unit_number']);
        $people = ComplexMembers::query($complex->id, [UserRole::Owner, UserRole::Tenant])
            ->selectRaw(ComplexMembers::unitNumberSql('users.id', 'cm.complex_id').' as unit_no')
            ->where('users.is_active', true)->orderByRaw('length(unit_no), unit_no')->orderBy('users.name')->limit(1000)->get();

        return [
            'units' => array_values($units->map(fn (Unit $u) => ['value' => $u->id, 'label' => 'واحد '.$u->unit_number])->all()),
            'people' => array_values($people->map(fn ($p) => [
                'value' => $p->id,
                'label' => implode('، ', array_filter([
                    $p->name,
                    $p->getAttribute('membership_role') === UserRole::Owner->value ? 'مالک' : 'مستأجر',
                    $p->getAttribute('unit_no') !== null ? 'واحد '.$p->getAttribute('unit_no') : null,
                ])),
            ])->all()),
        ];
    }

    /**
     * «انتخاب مسئولین» («جزئیات ۵»، بندِ ۱۰): همه‌ی کاربرانِ مجتمع، مدیران هم؛ اول مدیران.
     *
     * @return list<array{value: int, label: string}>
     */
    public static function everyone(Complex $complex): array
    {
        $managers = ComplexMembers::query($complex->id, [UserRole::ComplexAdmin])->where('users.is_active', true)->orderBy('users.name')->get();

        return [
            ...array_values($managers->map(fn ($p) => ['value' => $p->id, 'label' => $p->name.'، مدیر'])->all()),
            ...self::options($complex)['people'],
        ];
    }

    /**
     * @param  array<int, mixed>  $ids
     * @return list<int>
     */
    public static function units(Complex $complex, array $ids, string $field = 'unit_ids'): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        $found = array_map('intval', Unit::query()->where('complex_id', $complex->id)->whereIn('id', $ids)->pluck('id')->all());
        self::check($ids, $found, $field, 'حداقل یک واحد انتخاب کنید.');

        return $found;
    }

    /**
     * @param  array<int, mixed>  $ids
     * @return list<int>
     */
    public static function people(Complex $complex, array $ids, string $field = 'user_ids'): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        $found = array_map('intval', ComplexMembers::query($complex->id, ComplexMembership::ROLES)->whereIn('users.id', $ids)->pluck('users.id')->all());
        self::check($ids, $found, $field, 'حداقل یک نفر انتخاب کنید.');

        return $found;
    }

    /**
     * @param  list<int>  $asked
     * @param  list<int>  $found
     */
    private static function check(array $asked, array $found, string $field, string $empty): void
    {
        if ($asked === []) {
            throw ValidationException::withMessages([$field => $empty]);
        }
        if (count($asked) !== count($found)) {
            throw ValidationException::withMessages([$field => 'یکی از انتخاب‌ها در این مجتمع نیست؛ فهرست را دوباره باز کنید.']);
        }
    }
}
