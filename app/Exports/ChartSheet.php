<?php

namespace App\Exports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithCharts;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Chart\Chart;
use PhpOffice\PhpSpreadsheet\Chart\DataSeries;
use PhpOffice\PhpSpreadsheet\Chart\DataSeriesValues;
use PhpOffice\PhpSpreadsheet\Chart\Legend;
use PhpOffice\PhpSpreadsheet\Chart\PlotArea;
use PhpOffice\PhpSpreadsheet\Chart\Title;

/**
 * یک برگه‌ی Excel با جدول و نمودارِ بومیِ خودِ Excel (۱۶/۸ و ۱۶/۹): ستونِ اول برچسب، و `series` ستونِ بعدی روی نمودار.
 * ستون‌های پس از آن فقط در جدول‌اند. متن‌ها از `ReportExport::safe` می‌گذرند (تزریقِ فرمول).
 */
final class ChartSheet implements FromCollection, WithCharts, WithEvents, WithTitle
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
    ) {}

    public function title(): string
    {
        return $this->name;
    }

    public function collection(): Collection
    {
        return collect([$this->columns])->concat(array_map(fn (array $row) => array_map(ReportExport::safe(...), $row), $this->rows));
    }

    /** @return list<Chart> */
    public function charts(): array
    {
        $count = count($this->rows);
        if ($count === 0) {
            return [];
        }

        $sheet = "'{$this->name}'!";
        $letters = array_slice(['B', 'C', 'D', 'E'], 0, $this->series);
        $names = array_map(fn (string $c) => new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, "{$sheet}\${$c}\$1", null, 1), $letters);
        $values = array_map(fn (string $c) => new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_NUMBER, "{$sheet}\${$c}\$2:\${$c}\$".($count + 1), null, $count), $letters);
        $labels = [new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, $sheet.'$A$2:$A$'.($count + 1), null, $count)];

        $pie = $this->kind === self::PIE;
        $series = new DataSeries(
            $pie ? DataSeries::TYPE_PIECHART : DataSeries::TYPE_BARCHART, $pie ? null : DataSeries::GROUPING_STACKED,
            array_keys($letters), $names, $labels, $values,
        );
        if (! $pie) {
            $series->setPlotDirection(DataSeries::DIRECTION_BAR);
        }

        $chart = new Chart('chart', new Title($this->caption ?? $this->name), new Legend(Legend::POSITION_BOTTOM, null, false), new PlotArea(null, [$series]));
        $chart->setTopLeftPosition('F2');
        $chart->setBottomRightPosition('P'.max(20, min(60, $count + 8)));

        return [$chart];
    }

    /** @return array<class-string, callable> */
    public function registerEvents(): array
    {
        return [AfterSheet::class => function (AfterSheet $event): void {
            $event->sheet->getDelegate()->setRightToLeft(true);
        }];
    }
}
