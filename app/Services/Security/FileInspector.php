<?php

namespace App\Services\Security;

use App\Services\Messenger\AttachmentPolicy;
use Illuminate\Http\UploadedFile;
use Throwable;
use ZipArchive;

/**
 * بازرسیِ محتوای فایلی که از کاربر به دستِ تیمِ پشتیبانی می‌رسد (و برعکس) — «جزئیات ۳»، بندِ ۵.
 *
 * نوع و پسوند را `AttachmentPolicy` با هم می‌سنجد؛ این‌جا **درونِ** فایل نگاه می‌شود:
 *
 * - تصویر: از نو ساخته می‌شود (`clean`)؛ فقط پیکسل‌ها می‌مانند. کدِ چسبیده به تصویر، EXIF و مکانِ عکس از بین می‌رود. پیش از
 *   بازکردن ابعادش خوانده می‌شود تا تصویرِ کوچکی که به چند گیگابایت باز می‌شود حافظه را پر نکند.
 * - PDF: رمزدار، اسکریپت‌دار، اجراکننده‌ی برنامه و دارای فایلِ جاسازی‌شده رد می‌شود — درونِ جریان‌های فشرده هم.
 * - ورد، اکسل، پاورپوینت: فقط قالبِ تازه (OOXML). ماکرو، ActiveX، شیءِ جاسازی‌شده و الگوی بیرونی رد می‌شود؛ شمار و حجمِ
 *   بازشده سقف دارد (بمبِ زیپ).
 * - ضدبدافزارِ ClamAV اگر روی سرور تنظیم شده باشد (`services.clamav.socket`)؛ اگر تنظیم شده ولی جواب ندهد فایل رد می‌شود.
 *
 * دفاع‌های بیرون از این کلاس: نامِ تصادفی بیرون از پوشه‌ی وب، نوعِ پاسخ از فهرستِ سرور، `nosniff` و دانلودِ هر چیزی جز تصویر.
 */
final class FileInspector
{
    /** همان `TICKET_EXTENSIONS` ِ `shared/lib/upload.ts` */
    public const EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp', 'pdf', 'docx', 'xlsx', 'pptx'];

    private const MAX_PIXELS = 40_000_000;

    private const MAX_ZIP_ENTRIES = 3_000;

    private const MAX_UNPACKED = 80 * 1024 * 1024;

    /** پوشه‌ها و نام‌هایی که در سندِ بی‌ماکرو جایی ندارند */
    private const OFFICE_ACTIVE = '~(^|/)(vbaProject|vbaData|activeX|embeddings|externalLinks/_rels|customUI|ctrlProps)|\.(bin|exe|dll|js|vbs|bat|cmd|ps1|hta|scr|jar)$~i';

    /** کلیدهایی که در PDF کد یا فایلِ دیگری را اجرا می‌کنند */
    private const PDF_ACTIVE = '~/(JavaScript|JS|Launch|EmbeddedFiles?|RichMedia|XFA|ImportData|SubmitForm|GoToE|Encrypt)(?![A-Za-z])~';

    /** دلیلِ رد به زبانِ کاربر، یا null اگر فایل سالم است */
    public static function problem(UploadedFile $file): ?string
    {
        $extension = strtolower($file->getClientOriginalExtension());
        if (! in_array($extension, self::EXTENSIONS, true) || AttachmentPolicy::kindOf($file) === null) {
            return 'فقط عکس، PDF، ورد، اکسل و پاورپوینت پذیرفته می‌شود و محتوای فایل باید با پسوندش یکی باشد.';
        }

        $path = (string) $file->getRealPath();
        $problem = match ($extension) {
            'pdf' => self::pdfProblem((string) file_get_contents($path)),
            'docx', 'xlsx', 'pptx' => self::officeProblem($path, $extension),
            default => self::imageProblem($path),
        };

        return $problem ?? self::virusProblem($path);
    }

    /**
     * نسخه‌ی پاکِ تصویر، در همان مسیرِ موقت: پیکسل‌ها از نو نوشته می‌شوند. فایل‌های دیگر دست نمی‌خورند (بازرسی شده‌اند).
     * اگر بازنویسی ممکن نشد فایلِ خام نگه داشته نمی‌شود.
     */
    public static function clean(UploadedFile $file): bool
    {
        $extension = strtolower($file->getClientOriginalExtension());
        $path = (string) $file->getRealPath();
        if (! in_array($extension, ['jpg', 'jpeg', 'png', 'webp'], true)) {
            return true;
        }

        $image = @imagecreatefromstring((string) file_get_contents($path));
        if ($image === false) {
            return false;
        }
        // چرخشِ عکسِ گوشی فقط در EXIF است و با پاک‌شدنش عکس کج می‌ماند
        $turn = match ((int) (function_exists('exif_read_data') && in_array($extension, ['jpg', 'jpeg'], true) ? (@exif_read_data($path)['Orientation'] ?? 1) : 1)) {
            3 => 180, 6 => 270, 8 => 90, default => 0,
        };
        if ($turn !== 0) {
            $image = imagerotate($image, $turn, 0) ?: $image;
        }
        imagepalettetotruecolor($image);
        imagealphablending($image, false);
        imagesavealpha($image, true);

        return match ($extension) {
            'png' => imagepng($image, $path, 6),
            'webp' => imagewebp($image, $path, 85),
            default => imagejpeg($image, $path, 88),
        };
    }

    private static function imageProblem(string $path): ?string
    {
        $size = @getimagesize($path);

        return match (true) {
            $size === false => 'این تصویر باز نمی‌شود؛ فایل خراب است.',
            $size[0] * $size[1] > self::MAX_PIXELS => 'ابعاد این تصویر بیش از حد بزرگ است.',
            @imagecreatefromstring((string) file_get_contents($path)) === false => 'این تصویر باز نمی‌شود؛ فایل خراب است.',
            default => null,
        };
    }

    private static function pdfProblem(string $raw): ?string
    {
        if (! str_starts_with($raw, '%PDF-') || ! str_contains(substr($raw, -2048), '%%EOF')) {
            return 'این PDF ناقص یا خراب است.';
        }

        $texts = [$raw];
        // کلیدها می‌توانند درونِ جریانِ فشرده پنهان باشند
        if (preg_match_all('~stream\r?\n(.*?)endstream~s', $raw, $streams) > 0) {
            $budget = self::MAX_UNPACKED;
            foreach ($streams[1] as $stream) {
                $plain = @gzuncompress($stream, min($budget, 16 * 1024 * 1024)) ?: @gzuncompress(rtrim($stream), min($budget, 16 * 1024 * 1024));
                if ($plain === false) {
                    continue;
                }
                $budget -= strlen($plain);
                if ($budget <= 0) {
                    return 'این PDF بیش از حد سنگین است.';
                }
                // فقط جریانِ اشیا کلیدِ PDF دارد؛ متن و تصویرِ صفحه می‌تواند هر رشته‌ای داشته باشد
                if (preg_match('~^\s*\d+\s+\d+\s~', $plain) === 1) {
                    $texts[] = $plain;
                }
            }
            $texts[0] = (string) preg_replace('~stream\r?\n.*?endstream~s', '', $raw);
        }

        foreach ($texts as $text) {
            // `/J#61vaScript` همان `/JavaScript` است
            $text = (string) preg_replace_callback('/#([0-9A-Fa-f]{2})/', fn (array $m): string => chr((int) hexdec($m[1])), $text);
            if (preg_match(self::PDF_ACTIVE, $text) === 1) {
                return 'این PDF رمز، اسکریپت یا فایل جاسازی‌شده دارد و پذیرفته نمی‌شود. نسخه‌ی ساده‌اش را بفرستید.';
            }
        }

        return null;
    }

    private static function officeProblem(string $path, string $extension): ?string
    {
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            return 'این فایل باز نمی‌شود؛ خراب است.';
        }

        try {
            if ($zip->numFiles > self::MAX_ZIP_ENTRIES) {
                return 'این فایل بیش از حد سنگین است.';
            }

            $unpacked = 0;
            $names = [];
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entry = $zip->statIndex($i);
                if ($entry === false) {
                    return 'این فایل باز نمی‌شود؛ خراب است.';
                }
                $names[] = $name = str_replace('\\', '/', $entry['name']);
                $unpacked += $entry['size'];
                if ($unpacked > self::MAX_UNPACKED) {
                    return 'این فایل بیش از حد سنگین است.';
                }
                // تنظیمِ چاپگر را خودِ اکسل در بیشترِ فایل‌ها می‌گذارد و اجرا نمی‌شود
                $harmless = preg_match('~/printerSettings/printerSettings\d*\.bin$~', $name) === 1;
                if (str_contains($name, '../') || str_starts_with($name, '/') || (! $harmless && preg_match(self::OFFICE_ACTIVE, $name) === 1)) {
                    return 'این فایل ماکرو یا فایل جاسازی‌شده دارد و پذیرفته نمی‌شود. نسخه‌ی ساده‌اش را بفرستید.';
                }
            }

            $main = ['docx' => 'word/document.xml', 'xlsx' => 'xl/workbook.xml', 'pptx' => 'ppt/presentation.xml'][$extension];
            if (! in_array('[Content_Types].xml', $names, true) || ! in_array($main, $names, true)) {
                return 'محتوای این فایل با پسوندش یکی نیست.';
            }

            $types = (string) $zip->getFromName('[Content_Types].xml', 1024 * 1024);
            if (stripos($types, 'macroEnabled') !== false || stripos($types, 'vbaProject') !== false) {
                return 'این فایل ماکرو دارد و پذیرفته نمی‌شود.';
            }
            // پیوندِ عادی به سایت مجاز است؛ الگو، تصویر یا شیئی که هنگامِ بازکردن از بیرون بارگذاری شود نه
            foreach (array_filter($names, fn (string $n): bool => str_ends_with($n, '.rels')) as $name) {
                preg_match_all('~<Relationship\b[^>]*>~i', (string) $zip->getFromName($name, 2 * 1024 * 1024), $links);
                foreach ($links[0] as $link) {
                    if (stripos($link, 'TargetMode="External"') !== false && preg_match('~/hyperlink"~i', $link) !== 1) {
                        return 'این فایل محتوایی را از بیرون بارگذاری می‌کند و پذیرفته نمی‌شود.';
                    }
                }
            }

            return null;
        } finally {
            $zip->close();
        }
    }

    /** پرسش از ClamAV با دستورِ INSTREAM؛ بی تنظیم هیچ کاری نمی‌کند */
    private static function virusProblem(string $path): ?string
    {
        $socket = config('services.clamav.socket');
        if (! is_string($socket) || $socket === '') {
            return null;
        }

        try {
            $clam = stream_socket_client($socket, $code, $error, 3);
            if ($clam === false) {
                throw new \RuntimeException('ClamAV: '.$error);
            }
            stream_set_timeout($clam, 20);
            $file = fopen($path, 'rb');
            fwrite($clam, "zINSTREAM\0");
            while ($file !== false && ! feof($file)) {
                $chunk = (string) fread($file, 65536);
                if ($chunk !== '') {
                    fwrite($clam, pack('N', strlen($chunk)).$chunk);
                }
            }
            fwrite($clam, pack('N', 0));
            $answer = trim((string) stream_get_contents($clam), "\0\n ");
            fclose($clam);
        } catch (Throwable $e) {
            report($e);

            return 'بررسی امنیتی فایل ممکن نشد. چند دقیقه‌ی دیگر دوباره بفرستید.';
        }

        return str_ends_with($answer, 'OK') ? null : 'این فایل آلوده تشخیص داده شد و پذیرفته نمی‌شود.';
    }
}
