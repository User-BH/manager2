<?php

namespace App\Support;

/**
 * نمودارِ دایره‌ایِ PDF (۱۶/۹). mPDF کمانِ SVG را نادقیق می‌کشد، پس لبه با نقطه‌های نزدیک ساخته می‌شود.
 *
 * رنگ‌ها همان شش رنگِ `--chart-1..6` ِ رابط در تمِ روشن‌اند و ترتیبشان برای کوررنگی سنجیده شده؛ بقیه‌ی دسته‌ها با هم خاکستری.
 */
final class DonutSvg
{
    public const COLORS = ['#257de0', '#f47230', '#00b894', '#f2a600', '#ee7fac', '#008a17'];

    public const REST = '#9aa39d';

    /**
     * @param  list<array{label: string, total: float, count?: int}>  $rows  بیشترین اول
     * @return list<array{label: string, total: float, color: string, percent: int, count: int|null}>
     */
    public static function slices(array $rows): array
    {
        $sum = max(1, array_sum(array_column($rows, 'total')));
        $top = array_slice($rows, 0, count(self::COLORS));
        $rest = array_sum(array_column(array_slice($rows, count(self::COLORS)), 'total'));

        $slices = array_map(fn (array $row, int $i) => ['label' => $row['label'], 'total' => $row['total'], 'color' => self::COLORS[$i], 'percent' => (int) round($row['total'] / $sum * 100), 'count' => $row['count'] ?? null], $top, array_keys($top));
        if ($rest > 0) {
            $slices[] = ['label' => 'بقیه‌ی دسته‌ها', 'total' => $rest, 'color' => self::REST, 'percent' => (int) round($rest / $sum * 100), 'count' => array_sum(array_column(array_slice($rows, count(self::COLORS)), 'count')) ?: null];
        }

        return $slices;
    }

    /** @param  list<array{total: float, color: string}>  $slices */
    public static function render(array $slices, int $size = 150): string
    {
        $sum = max(1, array_sum(array_column($slices, 'total')));
        $c = $size / 2;
        $at = fn (float $turn, float $r): string => round($c + $r * sin($turn * 2 * M_PI), 2).','.round($c - $r * cos($turn * 2 * M_PI), 2);
        $start = 0.0;
        $shapes = '';

        foreach ($slices as $slice) {
            $end = $start + $slice['total'] / $sum;
            $steps = max(2, (int) ceil(($end - $start) * 120));
            $outer = $inner = [];
            for ($i = 0; $i <= $steps; $i++) {
                $turn = $start + ($end - $start) * $i / $steps;
                $outer[] = $at($turn, $c - 1);
                $inner[] = $at($turn, $c * 0.58);
            }
            $shapes .= '<polygon points="'.implode(' ', [...$outer, ...array_reverse($inner)]).'" fill="'.$slice['color'].'" stroke="#ffffff" stroke-width="1.5" />';
            $start = $end;
        }

        return '<svg width="'.$size.'" height="'.$size.'" viewBox="0 0 '.$size.' '.$size.'">'.$shapes.'</svg>';
    }
}
