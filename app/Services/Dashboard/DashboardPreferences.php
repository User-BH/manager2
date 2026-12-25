<?php

namespace App\Services\Dashboard;

use App\Models\Complex;
use App\Models\DashboardPreference;
use App\Models\User;
use App\Support\Dashboard\DashboardMenu;
use App\Support\Dashboard\DashboardWidgets;

/**
 * خواندن و نوشتنِ «تنظیمات داشبورد» ِ یک حساب (مرحلهٔ ۱۶ · فاز ۵).
 *
 * برای هر **نوعِ** داشبورد جدا: کسی که مدیرِ یک مجتمع و مستأجرِ دیگری است دو داشبوردِ متفاوت می‌بیند و چینشِ یکی به
 * دیگری نمی‌خورد. داشبوردِ اولیه نوع ندارد و تمش همان پیش‌فرض است.
 */
final class DashboardPreferences
{
    public static function kind(User $user, ?Complex $complex): ?string
    {
        return $user->isSuperAdmin()
            ? DashboardMenu::PLATFORM
            : DashboardMenu::kindFor($complex?->type, $user->isAdmin() ? 'manager' : 'unit');
    }

    public function find(User $user, ?string $kind): ?DashboardPreference
    {
        return $kind === null ? null : DashboardPreference::where('user_id', $user->id)->where('dashboard', $kind)->first();
    }

    /**
     * نماهای صفحه‌ی «داشبورد» ِ همین زمینه. سوپر ادمینی که مجتمعی را برگزیده داشبوردِ همان مجتمع را می‌بیند، با چینشِ
     * پیش‌فرضِ مدیر — تنظیماتِ خودش مالِ داشبوردِ سکو است.
     *
     * @return list<string>
     */
    public function visibleHere(User $user, ?Complex $complex): array
    {
        if ($user->isSuperAdmin() && $complex !== null) {
            $defaults = DashboardWidgets::for((string) DashboardMenu::kindFor($complex->type, 'manager'));

            return array_keys(array_filter($defaults, fn (array $w): bool => $w['visible']));
        }

        $kind = self::kind($user, $complex);

        return $kind === null ? [] : $this->visible($user, $kind);
    }

    /** @return list<string> کلیدِ نماهای دیده‌شده به ترتیبِ کاربر */
    public function visible(User $user, string $kind): array
    {
        return array_column(
            array_filter(DashboardWidgets::resolve($kind, $this->find($user, $kind)?->widgets), fn (array $w): bool => $w['visible']),
            'key',
        );
    }

    /**
     * چینشِ تازه‌ی کارت‌هایی که کاربر روی صفحه جابه‌جا کرد («جزئیات ۱»، بندِ ۱): همان کلیدها در همان جاهای خودشان به ترتیبِ تازه
     * می‌نشینند؛ نمای پنهان یا بی‌داده سرِ جایش می‌ماند و پنهان‌بودنش عوض نمی‌شود.
     *
     * @param  list<string>  $keys
     */
    public function reorder(User $user, string $kind, array $keys): void
    {
        $rows = array_column(DashboardWidgets::resolve($kind, $this->find($user, $kind)?->widgets), null, 'key');
        $queue = array_values(array_filter($keys, fn (string $key): bool => isset($rows[$key])));
        $moving = array_flip($queue);

        $ordered = [];
        foreach ($rows as $key => $row) {
            $ordered[] = isset($moving[$key]) ? $rows[(string) array_shift($queue)] : $row;
        }

        $this->save($user, $kind, array_map(fn (array $w): array => ['key' => $w['key'], 'visible' => $w['visible']], $ordered), null);
    }

    /**
     * @param  list<array{key: string, visible: bool}>|null  $widgets  null یعنی دست نخورد
     * @param  array<string, array{accent: string, background: string}>|null  $themes
     */
    public function save(User $user, string $kind, ?array $widgets, ?array $themes): DashboardPreference
    {
        return DashboardPreference::updateOrCreate(['user_id' => $user->id, 'dashboard' => $kind], array_filter([
            'widgets' => $widgets,
            'themes' => $themes,
        ], fn (?array $v): bool => $v !== null));
    }
}
