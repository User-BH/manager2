<?php

namespace App\Exports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;

/**
 * خروجیِ Excel ِ مرکزِ گزارش (۱۴/۳؛ سندِ مدیر ۱۷.۴) — همان ردیف‌های `ReportCenter`.
 *
 * 🔴 تزریقِ فرمول: متنی که با `=`، `+`، `-`، `@`، تب یا CR شروع شود (عنوانِ هزینه، شماره‌ی واحد، شرح — همه ورودیِ کاربر)
 * با یک «'» پیشوند می‌گیرد تا Excel آن را فرمول اجرا نکند. عدد عدد می‌ماند.
 */
class ReportExport implements FromCollection, WithEvents, WithHeadings, WithTitle
{
    /**
     * @param  list<string>  $columns
     * @param  list<list<string|float|int|null>>  $rows
     */
    public function __construct(private readonly string $title, private readonly array $columns, private readonly array $rows) {}

    public function collection(): Collection
    {
        return collect($this->rows)->map(fn (array $row) => array_map([self::class, 'safe'], $row));
    }

    public function headings(): array
    {
        return $this->columns;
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

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $event->sheet->getDelegate()->setRightToLeft(true);
            },
        ];
    }
}
