<?php

namespace Tests\Feature;

use App\Enums\ComplexType;
use App\Enums\Feature;
use App\Enums\ManagerPermission;
use App\Enums\PlanTier;
use App\Support\Dashboard\DashboardMenu;
use ReflectionClassConstant;
use Tests\TestCase;

/** «مستندات باید با کد و تستِ واقعی تطبیق داده شوند» (فایلِ اجرایی ۷۶): منو، پلن، مجوز و شاهدهای گزارشِ مرحلهٔ ۱۶. */
class DashboardsDocumentTest extends TestCase
{
    /** جدول با هر چینشِ prettier یکسان خوانده شود */
    private function document(string $name): string
    {
        return (string) preg_replace('/[ \t]+/', ' ', (string) file_get_contents(base_path('docs/'.$name)));
    }

    public function test_the_menus_plans_and_permissions_in_the_document_are_the_real_ones(): void
    {
        $doc = $this->document('DASHBOARDS.md');
        /** @var array<string, array{label: string, path: string|null}> $items */
        $items = (new ReflectionClassConstant(DashboardMenu::class, 'ITEMS'))->getValue();

        $names = [
            DashboardMenu::RESIDENTIAL_MANAGER => 'مدیرِ مسکونی', DashboardMenu::COMMERCIAL_MANAGER => 'مدیرِ تجاری',
            DashboardMenu::RESIDENTIAL_UNIT => 'واحدِ مسکونی', DashboardMenu::COMMERCIAL_UNIT => 'واحدِ تجاری', DashboardMenu::PLATFORM => 'سوپر ادمین',
        ];
        foreach ($names as $kind => $name) {
            $part = explode('**'.$name.'**', $doc)[1] ?? '';
            foreach (DashboardMenu::layout($kind) as $section) {
                $labels = array_map(fn (string $key) => $items[$key]['label'].($items[$key]['path'] === null ? ' (به‌زودی)' : ''), $section['items']);
                $row = "| {$section['title']} | ".implode('، ', $labels).' |';
                $this->assertStringContainsString($row, explode("\n**", $part)[0], $name);
            }
        }

        $tier = fn (?PlanTier $plan): string => match ($plan) {
            null => '—', PlanTier::Basic => 'پایه', PlanTier::Professional => 'حرفه‌ای', PlanTier::Advanced => 'پیشرفته',
        };
        foreach (Feature::cases() as $feature) {
            $row = "| {$feature->label()} | {$tier($feature->tierFor(ComplexType::Residential))} | {$tier($feature->tierFor(ComplexType::Commercial))} |";
            $feature->isRetired() ? $this->assertStringNotContainsString($row, $doc) : $this->assertStringContainsString($row, $doc);
        }
        foreach (ManagerPermission::cases() as $permission) {
            $this->assertStringContainsString($permission->label(), $doc);
        }
    }

    /** شاهدی که در گزارش نام برده شده باید امروز وجود داشته باشد */
    public function test_every_piece_of_evidence_in_the_stage_report_exists(): void
    {
        $report = $this->document('STAGE16_REPORT.md');

        preg_match_all('/`(\w+Test)(?:::(test_\w+))?`/', $report, $php, PREG_SET_ORDER);
        $this->assertGreaterThan(25, count($php));
        foreach ($php as $hit) {
            $file = base_path("tests/Feature/{$hit[1]}.php");
            $this->assertFileExists($file);
            if (isset($hit[2])) {
                $this->assertStringContainsString("function {$hit[2]}(", (string) file_get_contents($file), $hit[1]);
            }
        }

        preg_match_all('/`([\w-]+\.(?:spec|test))`/', $report, $js);
        $this->assertNotEmpty($js[1]);
        foreach (array_unique($js[1]) as $name) {
            $found = glob(base_path("tests/{js,e2e}/{$name}.{ts,tsx}"), GLOB_BRACE);
            $this->assertNotEmpty($found, $name);
        }

        preg_match_all('/`(2026_\d\d_\d\d_\d{6}_\w+)`/', $report, $migrations);
        $this->assertCount(15, array_unique($migrations[1]));
        foreach ($migrations[1] as $migration) {
            $this->assertFileExists(database_path("migrations/{$migration}.php"));
        }
    }
}
