<?php

namespace Tests\Unit;

use App\Enums\SplitMethod;
use App\Models\Unit;
use App\Services\Charge\BillSplit;
use App\Services\Charge\LatePenalty;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * تقسیمِ مبلغِ کل و جریمه‌ی دیرکرد (۱۶/۸؛ سندِ «مدیر»، مالی ۱) — محاسبه‌ی خالص، بی دیتابیس.
 */
class BillSplitTest extends TestCase
{
    public function test_an_equal_split_never_makes_or_loses_a_toman(): void
    {
        $shares = $this->amounts(100_000, SplitMethod::Equal, $this->units([[], [], []]));

        $this->assertSame([1 => 33_334, 2 => 33_333, 3 => 33_333], $shares);
    }

    public function test_area_and_persons_follow_the_unit_information(): void
    {
        $units = $this->units([['area' => 100, 'residents_count' => 1], ['area' => 50, 'residents_count' => 3]]);

        $this->assertSame([1 => 200_000, 2 => 100_000], $this->amounts(300_000, SplitMethod::Area, $units));
        $this->assertSame([1 => 75_000, 2 => 225_000], $this->amounts(300_000, SplitMethod::Persons, $units));
    }

    /** @return array<string, array{0: int, 1: list<int>}> */
    public static function hardTotals(): array
    {
        return [
            'عددِ اول' => [999_983, [7551, 9123, 1, 40_017]],
            'سقفِ مبلغ و متراژِ بزرگ' => [100_000_000_000, [10_000_000, 9_999_999, 3]],
            'صدها واحد' => [1_234_567, range(1, 400)],
        ];
    }

    /** @param  list<int>  $weights */
    #[DataProvider('hardTotals')]
    public function test_the_shares_always_add_up_to_the_total(int $total, array $weights): void
    {
        $amounts = BillSplit::distribute($total, $weights);

        $this->assertSame($total, array_sum($amounts));
        foreach ($amounts as $id => $amount) {
            $this->assertLessThanOrEqual(1, abs($amount - $total * $weights[$id] / array_sum($weights)));
        }
    }

    public function test_position_and_corners_use_the_managers_coefficients(): void
    {
        $units = $this->units([
            ['details' => ['position' => 'main_entrance', 'corners_count' => '2']],
            ['details' => ['position' => 'dead_end', 'corners_count' => '1']],
        ]);

        $this->assertSame([1 => 300_000, 2 => 100_000], $this->amounts(400_000, SplitMethod::Position, $units, ['coefficients' => ['main_entrance' => 1.5, 'dead_end' => 0.5]]));
        $this->assertSame([1 => 200_000, 2 => 100_000], $this->amounts(300_000, SplitMethod::Corners, $units, ['coefficients' => ['1' => 1, '2' => 2]]));
        $this->assertRefused('coefficients.dead_end', fn () => $this->amounts(400_000, SplitMethod::Position, $units, ['coefficients' => ['main_entrance' => 1]]));
    }

    public function test_a_unit_without_the_needed_information_stops_the_issue_and_is_named(): void
    {
        $units = $this->units([['area' => 80], ['area' => 0]]);

        $error = $this->assertRefused('split_method', fn () => $this->amounts(100_000, SplitMethod::Area, $units));
        $this->assertStringContainsString('۲', $error);
    }

    public function test_custom_shares_must_cover_every_unit_and_equal_the_total(): void
    {
        $units = $this->units([[], []]);

        $this->assertSame([1 => 70_000, 2 => 30_000], $this->amounts(100_000, SplitMethod::Custom, $units, ['shares' => [1 => 70_000, 2 => 30_000]]));
        $this->assertRefused('shares.2', fn () => $this->amounts(100_000, SplitMethod::Custom, $units, ['shares' => [1 => 100_000]]));
        $this->assertRefused('shares', fn () => $this->amounts(100_000, SplitMethod::Custom, $units, ['shares' => [1 => 70_000, 2 => 40_000]]));
    }

    public function test_the_three_penalty_kinds(): void
    {
        $this->assertSame(50_000.0, LatePenalty::amount('fixed', 50_000, 300_000, 9, first: true));
        $this->assertSame(0.0, LatePenalty::amount('fixed', 50_000, 300_000, 9, first: false));
        $this->assertSame(30_000.0, LatePenalty::amount('percent', 10, 300_000, 9, first: true));
        $this->assertSame(0.0, LatePenalty::amount('percent', 10, 300_000, 9, first: false));
        $this->assertSame(27_000.0, LatePenalty::amount('percent_per_day', 1, 300_000, 9, first: false));
    }

    public function test_no_penalty_without_a_debt_a_value_or_a_late_day(): void
    {
        $this->assertSame(0.0, LatePenalty::amount('percent_per_day', 1, 0, 9, first: true));
        $this->assertSame(0.0, LatePenalty::amount('fixed', 0, 300_000, 9, first: true));
        $this->assertSame(0.0, LatePenalty::amount('fixed', 50_000, 300_000, 0, first: true));
    }

    /**
     * @param  Collection<int, Unit>  $units
     * @param  array<string, array<array-key, int|float>>  $config
     * @return array<int, int>
     */
    private function amounts(int $total, SplitMethod $method, Collection $units, array $config = []): array
    {
        return array_map(fn (array $s) => $s['amount'], (new BillSplit)->shares($total, $method, $units, $config));
    }

    /**
     * @param  list<array<string, mixed>>  $specs
     * @return Collection<int, Unit>
     */
    private function units(array $specs): Collection
    {
        return collect($specs)->map(fn (array $spec, int $i) => (new Unit)->forceFill(['id' => $i + 1, 'unit_number' => (string) ($i + 1), ...$spec]));
    }

    private function assertRefused(string $field, callable $run): string
    {
        try {
            $run();
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($field, $e->errors());

            return $e->errors()[$field][0];
        }
        $this->fail('پذیرفته شد.');
    }
}
