<?php

namespace App\Exports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithCharts;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Chart\Axis;
use PhpOffice\PhpSpreadsheet\Chart\Chart;
use PhpOffice\PhpSpreadsheet\Chart\DataSeries;
use PhpOffice\PhpSpreadsheet\Chart\DataSeriesValues;
use PhpOffice\PhpSpreadsheet\Chart\GridLines;
use PhpOffice\PhpSpreadsheet\Chart\Legend;
use PhpOffice\PhpSpreadsheet\Chart\PlotArea;
use PhpOffice\PhpSpreadsheet\Chart\Title;

/**
 * یک برگه‌ی Excel با جدول و نمودارِ بومیِ خودِ Excel (۱۶/۸ و ۱۶/۹): ستونِ اول برچسب، و `series` ستونِ بعدی روی نمودار.
 * ستون‌های پس از آن فقط در جدول‌اند. متن‌ها از `SheetStyle::cell` می‌گذرند (تزریقِ فرمول).
 */
final class ChartSheet implements FromCollection, WithCharts, WithEvents, WithStrictNullComparison, WithTitle
{
    public const BARS = 'bars';

    public const PIE = 'pie';

    /**
     * @param  list<string>  $columns
     * @param  list<list<string|float>>  $rows
     */
    public function __construct(
        private readonly string $name,
        private readonly array $columns,
        private readonly array $rows,
        private readonly int $series = 1,
        private readonly string $kind = self::BARS,
        private readonly ?string $caption = null,
        private readonly string $note = '',
        /** @var list<string> رنگِ هر سری (میله‌ای) یا هر برش (دایره‌ای) */
        private readonly array $colors = ['12936F', 'CBD5E1'],
    ) {}

    public function title(): string
    {
        return $this->name;
    }

    public function collection(): Collection
    {
        return collect([[SheetStyle::cell($this->caption ?? $this->name)], [SheetStyle::cell($this->note)], $this->columns])
            ->concat(array_map(fn (array $row) => array_map(SheetStyle::cell(...), $row), $this->rows));
    }

    /** @return list<Chart> */
    public function charts(): array
    {
        $count = count($this->rows);
        if ($count === 0) {
            return [];
        }

        $sheet = "'{$this->name}'!";
        $head = SheetStyle::HEAD;
        [$first, $end] = [$head + 1, $head + $count];
        $pie = $this->kind === self::PIE;
        $letters = array_slice(['B', 'C', 'D', 'E'], 0, $this->series);
        $names = array_map(fn (string $c) => new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, "{$sheet}\${$c}\${$head}", null, 1), $letters);
        $values = array_map(fn (string $c, int $i) => new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_NUMBER, "{$sheet}\${$c}\${$first}:\${$c}\${$end}", null, $count,
            // خودِ عددها هم لازم‌اند: رنگِ هر برش به ازای هر مقدار نوشته می‌شود
            array_column($this->rows, $i + 1),
            fillColor: $pie ? array_map(fn (int $n): string => $this->colors[$n % count($this->colors)], range(0, $count - 1)) : ($this->colors[$i] ?? null)), $letters, array_keys($letters));
        $labels = [new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, "{$sheet}\$A\${$first}:\$A\${$end}", null, $count)];

        $series = new DataSeries(
            $pie ? DataSeries::TYPE_DOUGHNUTCHART : DataSeries::TYPE_BARCHART, $pie ? null : DataSeries::GROUPING_STACKED,
            array_keys($letters), $names, $labels, $values,
        );
        if (! $pie) {
            $series->setPlotDirection(DataSeries::DIRECTION_BAR);
        }

        // ردیفِ اولِ جدول بالای نمودار باشد، نه پایینش
        $categories = new Axis;
        $categories->setAxisOption('orientation', Axis::ORIENTATION_REVERSED);

        // حدودِ چهار خطِ راهنما با گامِ رُند، وگرنه مبلغ‌های ریالی روی هم می‌افتند
        $amounts = new Axis;
        $amounts->setAxisNumberProperties('#,##0', null, 0);
        $amounts->setAxisOption('major_unit', self::step($this->rows, count($this->columns) - 1));
        $lines = new GridLines;
        $lines->setLineColorProperties('E2E8F0');

        $chart = new Chart('chart', new Title($this->caption ?? $this->name), new Legend(Legend::POSITION_BOTTOM, null, false), new PlotArea(null, [$series]), xAxis: $pie ? null : $categories, yAxis: $pie ? null : $amounts, majorGridlines: $pie ? null : $lines);
        // کنارِ جدول، با یک ستون فاصله؛ بلندی با تعدادِ میله‌ها
        $column = count($this->columns) + 2;
        $chart->setTopLeftPosition(Coordinate::stringFromColumnIndex($column).$head);
        $chart->setBottomRightPosition(Coordinate::stringFromColumnIndex($column + 9).max(22, min(80, $count * 2 + 8)));

        return [$chart];
    }

    /**
     * ستونِ آخرِ جدول همیشه بلندترین میله (جمع) است.
     *
     * @param  list<list<string|float>>  $rows
     */
    private static function step(array $rows, int $column): string
    {
        $raw = max(1, (float) max(array_column($rows, $column))) / 3;
        $power = 10 ** (int) floor(log10($raw));

        return number_format(max(1, ceil($raw / $power) * $power), 0, '.', '');
    }

    /** @return array<class-string, callable> */
    public function registerEvents(): array
    {
        $sums = range(2, count($this->columns));

        return [AfterSheet::class => fn (AfterSheet $event) => SheetStyle::apply($event->sheet->getDelegate(), count($this->columns), count($this->rows), $sums)];
    }
}
