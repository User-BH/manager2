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
        $note = $this->report['rangeLabel'].' — همه‌ی مبلغ‌ها به '.$this->report['currency'];
        $title = 'گزارش '.$this->report['title'];

        return [
            ...($this->report['units'] === [] ? [] : [$this->chart('سهم واحدها', 'واحد', $this->report['units'], $title.' به تفکیک واحد', $note)]),
            ...($this->report['bills'] === [] ? [] : [$this->chart('جمع قبض‌ها', 'قبض', $this->report['bills'], $title.' به تفکیک قبض', $note)]),
            ...(count($this->report['months']) < 2 ? [] : [$this->chart('ماه به ماه', 'ماه', $this->report['months'], $title.' ماه به ماه', $note)]),
            new ReportExport('جزئیات', BillReport::COLUMNS, BillReport::table($this->report), $title, $note, [5, 6, 7, 8, 9]),
        ];
    }

    /** @param  list<array{label: string, total: float, paid: float}>  $bars */
    private function chart(string $name, string $label, array $bars, string $caption, string $note): ChartSheet
    {
        return new ChartSheet($name, [$label, 'پرداخت‌شده', 'مانده', 'جمع'], array_map(
            fn (array $b) => [$b['label'], $b['paid'], round($b['total'] - $b['paid'], 2), $b['total']],
            $bars,
        ), series: 2, caption: $caption, note: $note);
    }
}
