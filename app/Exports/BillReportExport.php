<?php

namespace App\Exports;

use App\Services\Finance\BillReport;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithCharts;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Chart\Chart;
use PhpOffice\PhpSpreadsheet\Chart\DataSeries;
use PhpOffice\PhpSpreadsheet\Chart\DataSeriesValues;
use PhpOffice\PhpSpreadsheet\Chart\Legend;
use PhpOffice\PhpSpreadsheet\Chart\PlotArea;
use PhpOffice\PhpSpreadsheet\Chart\Title;

/**
 * گزارشِ قبوض در Excel (۱۶/۸؛ سند: «فایل‌ها باید دارای نمودار و جزئیاتِ کامل باشند»): برگه‌ی خلاصه با نمودارِ بومیِ Excel
 * (سهم و پرداختِ هر واحد و هر قبض) و برگه‌ی جزئیات. متن‌ها از `ReportExport::safe` می‌گذرند (تزریقِ فرمول).
 */
final class BillReportExport implements WithMultipleSheets
{
    /** @param  array<string, mixed>  $report  خروجیِ `BillReport::build` */
    public function __construct(private readonly array $report) {}

    /** @return list<object> */
    public function sheets(): array
    {
        return [
            $this->chartSheet('سهم واحدها', 'واحد', $this->report['units']),
            $this->chartSheet('جمع قبض‌ها', 'قبض', $this->report['bills']),
            new ReportExport('جزئیات', BillReport::COLUMNS, BillReport::table($this->report)),
        ];
    }

    /** @param  list<array{label: string, total: float, paid: float}>  $bars */
    private function chartSheet(string $title, string $label, array $bars): object
    {
        return new class($title, $label, $bars) implements FromCollection, WithCharts, WithEvents, WithTitle
        {
            /** @param  list<array{label: string, total: float, paid: float}>  $bars */
            public function __construct(private readonly string $name, private readonly string $label, private readonly array $bars) {}

            public function title(): string
            {
                return $this->name;
            }

            public function collection(): Collection
            {
                return collect([[$this->label, 'پرداخت‌شده', 'مانده', 'جمع']])->concat(array_map(
                    fn (array $b) => [ReportExport::safe($b['label']), $b['paid'], round($b['total'] - $b['paid'], 2), $b['total']],
                    $this->bars,
                ));
            }

            /** @return list<Chart> */
            public function charts(): array
            {
                $count = count($this->bars);
                if ($count === 0) {
                    return [];
                }

                $sheet = "'{$this->name}'!";
                $values = fn (string $column) => new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_NUMBER, $sheet.'$'.$column.'$2:$'.$column.'$'.($count + 1), null, $count);
                $names = fn (string $column) => new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, $sheet.'$'.$column.'$1', null, 1);
                $series = new DataSeries(
                    DataSeries::TYPE_BARCHART, DataSeries::GROUPING_STACKED, [0, 1], [$names('B'), $names('C')],
                    [new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, $sheet.'$A$2:$A$'.($count + 1), null, $count)],
                    [$values('B'), $values('C')],
                );
                $series->setPlotDirection(DataSeries::DIRECTION_BAR);

                $chart = new Chart('chart', new Title($this->name.' — پرداخت‌شده و مانده'), new Legend(Legend::POSITION_BOTTOM, null, false), new PlotArea(null, [$series]));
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
        };
    }
}
