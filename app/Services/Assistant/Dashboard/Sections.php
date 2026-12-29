<?php

namespace App\Services\Assistant\Dashboard;

use App\Enums\Feature;
use App\Services\Assistant\AssistantContext;
use App\Services\Assistant\Tools\Tool;
use App\Services\Subscription\Entitlements;
use App\Support\Dashboard\DashboardMenu;

/**
 * بخش‌هایی که همین حساب در همین زمینه دارد — از همان `DashboardMenu` ِ منوی کناری، با همان پلن و همان نوعِ مجتمع. دستیار به بخشی
 * که در منوی کاربر نیست راه نمی‌دهد و نامِ دکمه‌ی صفحه‌ای را که برایش باز نمی‌شود نمی‌گوید.
 */
final class Sections
{
    public function __construct(private readonly Entitlements $entitlements) {}

    /** @return array<string, Section> */
    public function for(AssistantContext $context): array
    {
        $dashboard = Tool::dashboardOf($context);
        $complex = $context->complex;
        $menu = [];

        if ($context->isSuperAdmin()) {
            $menu = DashboardMenu::for(DashboardMenu::PLATFORM, fn (): bool => true, fn (): ?string => null);
            if ($complex !== null) {
                $menu[] = DashboardMenu::selectedComplex($complex->type);
            }
        } elseif ($complex !== null) {
            $allowed = $this->entitlements->allowedKeys($complex);
            $menu = DashboardMenu::for(
                (string) DashboardMenu::kindFor($complex->type, $dashboard),
                fn (Feature $f): bool => in_array($f->value, $allowed, true),
                fn (Feature $f): ?string => $f->tierFor($complex->type)?->label(),
            );
        }

        $items = array_column(array_merge(...array_column($menu, 'items')), 'state', 'key');
        $sections = [];
        foreach (array_merge(...array_column($menu, 'items')) as $item) {
            $sections[$item['key']] = $this->section($item['key'], $item['label'], $item['state'], $item['requiredTier'], $item['path'], $dashboard, $context, $items);
        }
        foreach (Catalog::sections() as $key => $spec) {
            if ($spec['top'] ?? false) {
                $sections[$key] = $this->section($key, reset($spec['pages'])[0], 'open', null, array_key_first($spec['pages']), $dashboard, $context, $items);
            }
        }

        return $sections;
    }

    /**
     * بخش‌هایی که هستند ولی نه در داشبوردِ این حساب — تا «ساکنین» از داشبوردِ واحد پاسخِ «اجازه ندارید» بگیرد، نه «نفهمیدم».
     *
     * @param  array<string, Section>  $own
     * @return array<string, Section>
     */
    public function elsewhere(AssistantContext $context, array $own): array
    {
        $rest = [];
        $titles = array_map(fn (Section $s): string => $s->title, $own);
        foreach (array_diff_key(Catalog::sections(), $own) as $key => $spec) {
            // «اطلاعیه‌ها» ِ سوپر ادمین همان «اطلاعیه‌ها» ِ مجتمع نیست، ولی نامش را خودش دارد
            if (in_array(DashboardMenu::label($key), $titles, true)) {
                continue;
            }
            // آیتمِ سوپر ادمین برای عضوِ مجتمع اصلاً «بخشِ دیگری از داشبورد» نیست
            if (str_starts_with($key, 'platform-') && ! $context->isSuperAdmin()) {
                continue;
            }
            $rest[$key] = new Section($key, DashboardMenu::label($key), 'absent', null, $spec['words'], $spec['about'], $spec['pages'], [], [], null, false);
        }

        return $rest;
    }

    /** @param  array<string, string>  $items  آیتم‌های همین منو ← وضعیت */
    private function section(string $key, string $title, string $state, ?string $tier, ?string $home, string $dashboard, AssistantContext $context, array $items): Section
    {
        $spec = Catalog::sections()[$key];
        // آیتم‌های خودِ سکو با سوپر ادمینی که مجتمعی را برگزیده هم داده‌ی سکو می‌خوانند
        $audience = str_starts_with($key, 'platform-') ? 'platform' : $dashboard;

        return new Section(
            $key,
            $title,
            $state,
            $tier,
            $spec['words'],
            $spec['about'],
            array_filter($spec['pages'], fn (array $page, string $path): bool => $this->visible($path, $context), ARRAY_FILTER_USE_BOTH),
            array_values(array_filter($spec['reads'] ?? [], fn (array $read): bool => (! isset($read['for']) || in_array($audience, $read['for'], true))
                // گزارشِ هزینه‌ها در مجتمعی که آیتمِ «هزینه‌ها» ندارد وجود ندارد
                && (! isset($read['needs']) || ($items[$read['needs']] ?? null) === 'open'))),
            array_values(array_filter($spec['ask'] ?? [], fn (array $ask): bool => $this->visible($ask[2], $context))),
            $home ?? $spec['related'] ?? null,
            (bool) ($spec['sensitive'] ?? false),
            $spec['how'] ?? [],
        );
    }

    /** این صفحه در روترِ داشبوردِ این حساب هست؟ صفحه‌های «مدیریت» ِ مشترک فقط برای مدیر */
    public function visible(string $path, AssistantContext $context): bool
    {
        return match (Catalog::area($path)) {
            'platform' => $context->isSuperAdmin(),
            'manager' => $context->isManager(),
            'shared' => $context->isManager() || ! preg_match('#/(manage|received)(/|$)|^/units/#', $path),
            default => false,
        };
    }
}
