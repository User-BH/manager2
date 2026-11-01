<?php

namespace App\Services\Finance;

use App\Enums\UserRole;
use App\Models\Complex;

/**
 * سیاستِ نمایشِ مالیِ مجتمع به ساکنان (۱۴/۳؛ سندِ مدیر ۱۴.۴، ۱۴.۵ و ۱۵.۳؛ سندِ واحد ۳۶–۵۳).
 *
 * سه بخش — هزینه‌ها، درآمدها، صندوق — هر کدام: «همه»، «فقط مالکان»، «فقط مستأجران» یا «نمایش داده نشود» (پیش‌فرض).
 * فقط در سرور اعمال می‌شود: بخشِ پنهان اصلاً در پاسخ نیست، نه این‌که رابط پنهانش کند. ساکن هرگز نامِ ثبت‌کننده، فروشنده،
 * اطلاعاتِ بانکی یا جزئیاتِ واحدِ دیگری را نمی‌بیند (۱۴.۵) — فقط عنوان، نوع، مبلغ و تاریخ.
 */
final class FinanceVisibility
{
    public const SECTIONS = ['expenses', 'incomes', 'fund'];

    public const NONE = 'none';

    public const ALL = 'all';

    public const OWNERS = 'owners';

    public const TENANTS = 'tenants';

    public const LEVELS = [self::NONE, self::ALL, self::OWNERS, self::TENANTS];

    /** @return array<string, string> بخش ← سطح */
    public function of(Complex $complex): array
    {
        $stored = (array) (($complex->settings ?? [])['finance_visibility'] ?? []);

        return collect(self::SECTIONS)->mapWithKeys(fn (string $s) => [
            $s => in_array($stored[$s] ?? null, self::LEVELS, true) ? $stored[$s] : self::NONE,
        ])->all();
    }

    public function allows(Complex $complex, string $section, UserRole $role): bool
    {
        return match ($this->of($complex)[$section] ?? self::NONE) {
            self::ALL => in_array($role, [UserRole::Owner, UserRole::Tenant], true),
            self::OWNERS => $role === UserRole::Owner,
            self::TENANTS => $role === UserRole::Tenant,
            default => false,
        };
    }

    /** @param  array<string, string>  $levels */
    public function set(Complex $complex, array $levels): void
    {
        $settings = $complex->settings ?? [];
        $settings['finance_visibility'] = collect(self::SECTIONS)
            ->mapWithKeys(fn (string $s) => [$s => in_array($levels[$s] ?? null, self::LEVELS, true) ? $levels[$s] : self::NONE])->all();
        $complex->forceFill(['settings' => $settings])->save();
    }

    public static function label(string $level): string
    {
        return match ($level) {
            self::ALL => 'همه‌ی ساکنان',
            self::OWNERS => 'فقط مالکان',
            self::TENANTS => 'فقط مستأجران',
            default => 'نمایش داده نشود',
        };
    }
}
