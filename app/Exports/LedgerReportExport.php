<?php

namespace App\Exports;

use App\Support\DonutSvg;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/** گزارشِ هزینه‌ها یا درآمدها در Excel (۱۶/۹): دسته‌ها با نمودارِ دایره‌ای، ماه‌ها با نمودارِ میله‌ای، و جزئیات. */
final class LedgerReportExport implements WithMultipleSheets
{
    /** @param  array<string, mixed>  $report  خروجیِ `Ledger::report` */
    public function __construct(private readonly array $report) {}

    /** @return list<object> */
    public function sheets(): array
    {
        $title = 'گزارش '.$this->report['title'];
        $note = $this->report['rangeLabel'].' — همه‌ی مبلغ‌ها به '.$this->report['currency'];
        $colors = array_map(fn (string $c): string => strtoupper(ltrim($c, '#')), [...DonutSvg::COLORS, DonutSvg::REST]);

        return [
            new ChartSheet('دسته‌ها', ['دسته', 'مبلغ', 'تعداد'], array_map(fn (array $t) => [$t['label'], $t['total'], (float) $t['count']], $this->report['types']), kind: ChartSheet::PIE, caption: $title.' به تفکیک دسته', note: $note, colors: $colors),
            new ChartSheet('ماه‌ها', ['ماه', 'مبلغ'], array_map(fn (array $m) => [$m['label'], $m['total']], $this->report['months']), caption: $title.' ماه به ماه', note: $note),
            new ReportExport('جزئیات', ['تاریخ', 'ماه', 'نام', 'دسته', 'مبلغ', 'توضیحات'], array_map(
                fn (array $r) => [$r['date'], $r['periodLabel'], $r['title'], $r['typeLabel'], $r['amount'], $r['description']],
                $this->report['rows'],
            ), $title, $note, [5]),
        ];
    }
}
