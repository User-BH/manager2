<?php

namespace App\Services\Account;

use App\Exceptions\DomainException;
use App\Support\Phone;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;
use Throwable;
use ZipArchive;

/**
 * شماره‌های موبایل از فایلِ اکسلِ مدیر (مرحلهٔ ۱۶ · فاز ۶: «تمامی شماره‌های داخل سلول‌های اکسل خوانده شده»).
 *
 * جای شماره در فایل مهم نیست: همه‌ی خانه‌های همه‌ی برگه‌ها دیده می‌شوند. چیزی فرستاده نمی‌شود؛ خروجی پیش‌نمایش است و مدیر
 * تأیید می‌کند.
 *
 * ⚠️ فایل از بیرون می‌آید: فقط داده خوانده می‌شود (نه فرمول)، ردیف و ستون سقف دارد، و حجمِ بازشده‌ی `xlsx` پیش از خواندن
 * سنجیده می‌شود — یک فایلِ چندکیلوبایتی می‌تواند چند گیگابایت باز شود.
 */
final class PhoneSheet
{
    public const MAX_ROWS = 5000;

    public const MAX_COLUMNS = 60;

    public const MAX_UNPACKED = 40 * 1024 * 1024;

    /** پیش‌شماره‌ی اختیاری، ۹ و نه رقم؛ میانِ رقم‌ها فاصله، خط تیره، نقطه یا پرانتز مجاز است */
    private const MOBILE = '/(?<!\d)(?:\+98|0098|98|0)?[\s\-]?9(?:[\s\-().]?\d){9}(?!\d)/u';

    /** @return array{phones: list<string>, duplicates: int, unreadable: list<string>} */
    public function read(string $path, string $extension): array
    {
        $phones = [];
        $duplicates = 0;
        $unreadable = [];

        foreach ($this->cells($path, $extension) as $text) {
            $text = self::latin($text);
            if (preg_match_all(self::MOBILE, $text, $found) > 0) {
                foreach ($found[0] as $raw) {
                    $phone = Phone::normalize($raw);
                    if (! Phone::isValidMobile($phone)) {
                        continue;
                    }
                    isset($phones[$phone]) ? $duplicates++ : $phones[$phone] = true;
                }
            } elseif (preg_match_all('/\d/', $text) >= 7 && count($unreadable) < 20) {
                // شبیهِ شماره بود ولی موبایل نیست: مدیر باید بداند کدام خانه خوانده نشد
                $unreadable[] = mb_substr(trim($text), 0, 40);
            }
        }

        return ['phones' => array_map(strval(...), array_keys($phones)), 'duplicates' => $duplicates, 'unreadable' => $unreadable];
    }

    /** @return iterable<string> */
    private function cells(string $path, string $extension): iterable
    {
        $type = ['xlsx' => 'Xlsx', 'xls' => 'Xls', 'csv' => 'Csv'][strtolower($extension)] ?? null;
        if ($type === null || ($type === 'Xlsx' && ! $this->fits($path))) {
            throw $this->unreadableFile();
        }

        try {
            $reader = IOFactory::createReader($type);
            $reader->setReadDataOnly(true);
            $reader->setReadEmptyCells(false);
            $reader->setReadFilter(new class implements IReadFilter
            {
                public function readCell($columnAddress, $row, $worksheetName = ''): bool
                {
                    return $row <= PhoneSheet::MAX_ROWS && strlen($columnAddress) <= 2
                        && Coordinate::columnIndexFromString($columnAddress) <= PhoneSheet::MAX_COLUMNS;
                }
            });
            $book = $reader->load($path);
        } catch (Throwable) {
            throw $this->unreadableFile();
        }

        foreach ($book->getAllSheets() as $sheet) {
            foreach ($sheet->getCoordinates() as $coordinate) {
                $cell = $sheet->getCell($coordinate);
                // فرمول حساب نمی‌شود؛ مقدارِ ذخیره‌شده‌ی خودِ فایل کافی است
                $value = $cell->getDataType() === DataType::TYPE_FORMULA ? $cell->getOldCalculatedValue() : $cell->getValue();
                if (is_float($value)) {
                    $value = number_format($value, 0, '.', '');
                }
                if (is_scalar($value) || $value instanceof \Stringable) {
                    yield (string) $value;
                }
            }
        }
        $book->disconnectWorksheets();
    }

    private function fits(string $path): bool
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            return false;
        }
        $total = 0;
        for ($i = 0; $i < min($zip->numFiles, 2000); $i++) {
            $total += (int) ($zip->statIndex($i)['size'] ?? 0);
        }
        $fits = $zip->numFiles < 2000 && $total <= self::MAX_UNPACKED;
        $zip->close();

        return $fits;
    }

    private static function latin(string $text): string
    {
        return strtr($text, [
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        ]);
    }

    private function unreadableFile(): DomainException
    {
        return DomainException::invalid('این فایل خوانده نشد؛ یک فایلِ سالمِ اکسل (xlsx، xls) یا csv بفرستید.', 'invitation.sheet_unreadable', [
            'file' => ['این فایل خوانده نشد؛ یک فایلِ سالمِ اکسل (xlsx، xls) یا csv بفرستید.'],
        ]);
    }
}
