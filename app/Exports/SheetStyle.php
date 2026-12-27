<?php

namespace App\Exports;

use App\Support\Jalali;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * ظاهرِ یکدستِ همه‌ی برگه‌های Excel («جزئیات ۳»، بندِ ۱۰): عنوانِ گزارش بالای برگه، سرستونِ ثابت با فیلتر، ردیف‌های یکی‌درمیان،
 * مبلغ با جداکننده‌ی هزارگان، ردیفِ جمع و آماده‌ی چاپ.
 *
 * هر برگه از بالا: ۱ عنوان، ۲ توضیح، ۳ سرستون، سپس داده.
 */
final class SheetStyle
{
    /** ردیفِ سرستون‌ها */
    public const HEAD = 3;

    /** روی هر ویندوز و مکی هست و فارسی را درست نشان می‌دهد؛ وزیرمتن بیرون از سایت نصب نیست */
    private const FONT = 'Tahoma';

    /** تزریقِ فرمول و رقمِ لاتین در متن: عدد عدد می‌ماند، متن فارسی‌رقم و بی‌فرمول (`ReportExport::safe`) */
    public static function cell(mixed $cell): mixed
    {
        return is_string($cell) ? ReportExport::safe(Jalali::digits($cell)) : $cell;
    }

    /**
     * @param  list<int>  $sums  شماره‌ی ستون‌های پولی (از ۱) که پایینشان جمع می‌آید
     */
    public static function apply(Worksheet $sheet, int $columns, int $rows, array $sums = []): void
    {
        $last = Coordinate::stringFromColumnIndex($columns);
        $end = self::HEAD + $rows;
        $sheet->setRightToLeft(true);
        $sheet->setShowGridlines(false);
        $sheet->getParent()?->getDefaultStyle()->getFont()->setName(self::FONT)->setSize(10);

        foreach ([1 => [14, '0F6E56', 30], 2 => [10, '0F6E56', 20]] as $row => [$size, $fill, $height]) {
            $sheet->mergeCells("A{$row}:{$last}{$row}");
            $sheet->getStyle("A{$row}:{$last}{$row}")->applyFromArray([
                'font' => ['name' => self::FONT, 'bold' => $row === 1, 'size' => $size, 'color' => ['rgb' => 'FFFFFF']],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $fill]],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_RIGHT, 'vertical' => Alignment::VERTICAL_CENTER, 'indent' => 1, 'readOrder' => Alignment::READORDER_RTL],
            ]);
            $sheet->getRowDimension($row)->setRowHeight($height);
        }

        $sheet->getStyle('A'.self::HEAD.":{$last}".self::HEAD)->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => '085041']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'D9EBE5']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getRowDimension(self::HEAD)->setRowHeight(24);

        $sheet->getDefaultRowDimension()->setRowHeight(19);
        if ($rows > 0) {
            $body = 'A'.(self::HEAD + 1).":{$last}{$end}";
            $sheet->getStyle($body)->applyFromArray([
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_RIGHT, 'vertical' => Alignment::VERTICAL_CENTER, 'readOrder' => Alignment::READORDER_RTL],
                'borders' => ['bottom' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'E2E8F0']], 'horizontal' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'E2E8F0']]],
            ]);
            $sheet->getStyle($body)->getNumberFormat()->setFormatCode('#,##0');
            $sheet->setAutoFilter('A'.self::HEAD.":{$last}{$end}");
        }

        if ($rows > 0 && $sums !== []) {
            $total = $end + 1;
            $sheet->setCellValue("A{$total}", 'جمع');
            foreach ($sums as $column) {
                $letter = Coordinate::stringFromColumnIndex($column);
                // ۱۰۹: با فیلترکردنِ جدول، جمع هم فقط ردیف‌های دیده‌شده را می‌شمارد
                $sheet->setCellValue($letter.$total, '=SUBTOTAL(109,'.$letter.(self::HEAD + 1).":{$letter}{$end})");
            }
            $sheet->getStyle("A{$total}:{$last}{$total}")->applyFromArray([
                'font' => ['bold' => true, 'color' => ['rgb' => '085041']],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'E3F0EC']],
                'borders' => ['top' => ['borderStyle' => Border::BORDER_MEDIUM, 'color' => ['rgb' => '0F6E56']]],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_RIGHT],
            ]);
            $sheet->getStyle("A{$total}:{$last}{$total}")->getNumberFormat()->setFormatCode('#,##0');
        }

        self::widths($sheet, $columns, $end);
        $sheet->freezePane('A'.(self::HEAD + 1));

        $page = $sheet->getPageSetup();
        $page->setPaperSize(PageSetup::PAPERSIZE_A4)->setOrientation($columns > 6 ? PageSetup::ORIENTATION_LANDSCAPE : PageSetup::ORIENTATION_PORTRAIT);
        $page->setFitToWidth(1)->setFitToHeight(0);
        $page->setRowsToRepeatAtTopByStartAndEnd(self::HEAD, self::HEAD);
        $sheet->getHeaderFooter()->setOddFooter('&Cصفحه‌ی &P از &N');
    }

    /** پهنا از بلندترین متنِ خودِ ستون؛ `ShouldAutoSize` عنوانِ ادغام‌شده را هم در ستونِ اول حساب می‌کرد */
    private static function widths(Worksheet $sheet, int $columns, int $end): void
    {
        $sample = $sheet->rangeToArray('A'.self::HEAD.':'.Coordinate::stringFromColumnIndex($columns).min($end, self::HEAD + 500), null, false, false);
        $widths = [];
        for ($i = 0; $i < $columns; $i++) {
            $longest = max(array_map(fn (array $row): int => mb_strlen(is_float($row[$i]) || is_int($row[$i]) ? number_format($row[$i]) : (string) $row[$i]), $sample));
            $widths[] = min(48, max(10, $longest * 1.15 + 4));
        }

        // عنوانِ بالای برگه در جدولِ دو سه ستونی هم کامل جا شود
        $grow = max(1, 62 / array_sum($widths));
        foreach ($widths as $i => $width) {
            $sheet->getColumnDimensionByColumn($i + 1)->setWidth($width * $grow);
        }
    }
}
