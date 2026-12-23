<?php

namespace App\Exports;

use App\Services\Finance\BillReport;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/**
 * گزارشِ قبوض و اجاره‌بها در Excel (۱۶/۸؛ سند: «فایل‌ها باید دارای نمودار و جزئیاتِ کامل باشند»): سهم و پرداختِ هر واحد و هر
 * قبض با نمودار، و برگه‌ی جزئیات.
 */
final class BillReportExport implements WithMultipleSheets
{
    /** @param  array<string, mixed>  $report  خروجیِ `BillReport::build` */
    public function __construct(private readonly array $report) {}

    /** @return list<object> */
    public function sheets(): array
    {
        return [
            $this->chart('سهم واحدها', 'واحد', $this->report['units']),
            $this->chart('جمع قبض‌ها', 'قبض', $this->report['bills']),
            new ReportExport('جزئیات', BillReport::COLUMNS, BillReport::table($this->report)),
        ];
    }

    /** @param  list<array{label: string, total: float, paid: float}>  $bars */
    private function chart(string $title, string $label, array $bars): ChartSheet
    {
        return new ChartSheet($title, [$label, 'پرداخت‌شده', 'مانده', 'جمع'], array_map(
            fn (array $b) => [$b['label'], $b['paid'], round($b['total'] - $b['paid'], 2), $b['total']],
            $bars,
        ), series: 2, caption: $title.' — پرداخت‌شده و مانده');
    }
}
