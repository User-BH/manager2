<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/** گزارشِ هزینه‌ها یا درآمدها در Excel (۱۶/۹): دسته‌ها با نمودارِ دایره‌ای، ماه‌ها با نمودارِ میله‌ای، و جزئیات. */
final class LedgerReportExport implements WithMultipleSheets
{
    /** @param  array<string, mixed>  $report  خروجیِ `Ledger::report` */
    public function __construct(private readonly array $report) {}

    /** @return list<object> */
    public function sheets(): array
    {
        return [
            new ChartSheet('دسته‌ها', ['دسته', 'مبلغ', 'تعداد'], array_map(fn (array $t) => [$t['label'], $t['total'], (float) $t['count']], $this->report['types']), kind: ChartSheet::PIE, caption: $this->report['title'].' به تفکیک دسته'),
            new ChartSheet('ماه‌ها', ['ماه', 'مبلغ'], array_map(fn (array $m) => [$m['label'], $m['total']], $this->report['months']), caption: $this->report['title'].' ماه به ماه'),
            new ReportExport('جزئیات', ['تاریخ', 'ماه', 'نام', 'دسته', 'مبلغ', 'توضیحات'], array_map(
                fn (array $r) => [$r['date'], $r['periodLabel'], $r['title'], $r['typeLabel'], $r['amount'], $r['description']],
                $this->report['rows'],
            )),
        ];
    }
}
