<?php

namespace App\Exports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;

/**
 * یک برگه‌ی جدولِ ساده در Excel (۱۴/۳؛ سندِ مدیر ۱۷.۴) با ظاهرِ مشترکِ `SheetStyle`.
 *
 * 🔴 تزریقِ فرمول: متنی که با `=`، `+`، `-`، `@`، تب یا CR شروع شود (عنوانِ هزینه، شماره‌ی واحد، شرح — همه ورودیِ کاربر)
 * با یک «'» پیشوند می‌گیرد تا Excel آن را فرمول اجرا نکند. عدد عدد می‌ماند و صفر صفر (`WithStrictNullComparison`).
 */
class ReportExport implements FromCollection, WithEvents, WithStrictNullComparison, WithTitle
{
    /**
     * @param  list<string>  $columns
     * @param  list<list<string|float|int|null>>  $rows
     * @param  list<int>  $sums  شماره‌ی ستون‌هایی که جمع می‌خواهند (از ۱)
     */
    public function __construct(
        private readonly string $title,
        private readonly array $columns,
        private readonly array $rows,
        private readonly string $caption = '',
        private readonly string $note = '',
        private readonly array $sums = [],
    ) {}

    public function collection(): Collection
    {
        return collect([[SheetStyle::cell($this->caption ?: $this->title)], [SheetStyle::cell($this->note)], $this->columns])
            ->concat(array_map(fn (array $row) => array_map(SheetStyle::cell(...), $row), $this->rows));
    }

    public function title(): string
    {
        return mb_substr($this->title, 0, 31);
    }

    public static function safe(mixed $cell): mixed
    {
        if (is_string($cell) && $cell !== '' && in_array($cell[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$cell;
        }

        return $cell;
    }

    /** @return array<class-string, callable> */
    public function registerEvents(): array
    {
        return [AfterSheet::class => fn (AfterSheet $event) => SheetStyle::apply($event->sheet->getDelegate(), count($this->columns), count($this->rows), $this->sums)];
    }
}
