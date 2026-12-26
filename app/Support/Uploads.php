<?php

namespace App\Support;

use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * ذخیره و سروِ امنِ فایل‌های آپلودی (R19).
 *
 * سه قاعده اینجا جمع شده‌اند چون هر سه‌شان از آن دسته‌اند که در یک مسیر
 * رعایت می‌شوند و در مسیر بعدی یادِ کسی نمی‌ماند.
 */
class Uploads
{
    /**
     * نوع‌هایی که حاضریم برگردانیم — و بس.
     *
     * نگاشت از پسوندِ ذخیره‌شده به نوعِ محتوا. هر چیزی بیرون از این فهرست
     * به `application/octet-stream` می‌افتد، یعنی مرورگر دانلودش می‌کند و
     * هرگز اجرا/رندرش نمی‌کند.
     */
    /** ویدیو جدا: WebM و MP4 ِ پیامِ صوتی صوت‌اند، همان پسوندها در پیوستِ ویدیویی ویدیو (۱۰/۱۲) */
    private const VIDEO = [
        'mp4' => 'video/mp4',
        'webm' => 'video/webm',
        'mov' => 'video/quicktime',
    ];

    private const SERVABLE = [
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'webp' => 'image/webp',
        'pdf' => 'application/pdf',
        // پیامِ صوتی (فاز ۱۴) — پسوند را `store()` از محتوای فایل حدس می‌زند
        'weba' => 'audio/webm',
        'webm' => 'audio/webm',
        'oga' => 'audio/ogg',
        'ogg' => 'audio/ogg',
        'opus' => 'audio/ogg',
        'm4a' => 'audio/mp4',
        'mp4' => 'audio/mp4',
        // پیوست‌های ۱۰/۱۲: تصویر، صدا و سند
        'gif' => 'image/gif',
        'mp3' => 'audio/mpeg',
        'wav' => 'audio/wav',
        'aac' => 'audio/aac',
        'txt' => 'text/plain; charset=utf-8',
        'csv' => 'text/csv; charset=utf-8',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
        'doc' => 'application/msword',
        'xls' => 'application/vnd.ms-excel',
        'ppt' => 'application/vnd.ms-powerpoint',
    ];

    /**
     * فایل را ذخیره می‌کند و اگر کارِ پس از آن شکست بخورد، پاکش می‌کند.
     *
     * ─── مشکلی که حل می‌کند ────────────────────────────────────────────────
     * نوشتنِ فایل تراکنشی نیست. اگر فایل پیش از `INSERT` روی دیسک برود و بعد
     * تراکنش شکست بخورد (یا اعتبارسنجیِ داخلِ تراکنش رد کند)، فایل می‌ماند و
     * **هیچ ردیفی در دیتابیس به آن اشاره نمی‌کند** — یعنی هیچ‌وقت هم پاک
     * نمی‌شود.
     *
     * سنجیده شد نه فرض: ارسالِ دوباره‌ی رسید برای یک قبض، ۴۲۲ می‌گرفت ولی
     * فایلِ ۴ مگابایتی‌اش روی دیسک می‌ماند. با سقفِ ۲۰ آپلود در ساعت، هر
     * ساکن می‌توانست ساعتی ۸۰ مگابایت زباله بسازد.
     *
     * @template T
     *
     * @param  Closure(string): T  $then  کاری که باید موفق شود تا فایل بماند
     * @return T
     */
    public static function keepIf(UploadedFile $file, string $directory, Closure $then, ?string $disk = null, ?string $extension = null): mixed
    {
        $disk ??= PrivateFiles::name();

        /*
         * `$extension`: پسوندی که از پیش با فهرست و محتوا سنجیده شده (`AttachmentPolicy`، ۱۰/۱۲) — نه حدسِ دوباره که
         * docx را zip می‌خواند. نام همیشه تصادفی است؛ نامِ کاربر هرگز به مسیر نمی‌رسد.
         */
        $path = $extension !== null
            ? $file->storeAs($directory, Str::random(40).'.'.$extension, $disk)
            : $file->store($directory, $disk);

        try {
            return $then($path);
        } catch (Throwable $e) {
            /*
             * پاک‌کردن نباید خطای اصلی را بپوشاند. اگر خودِ حذف هم شکست بخورد،
             * بدترین حالت یک فایلِ یتیم است — نه گم‌شدنِ دلیلِ واقعیِ خطا.
             */
            try {
                Storage::disk($disk)->delete($path);
            } catch (Throwable) {
                // عمداً بلعیده می‌شود؛ استثنای اصلی مهم‌تر است
            }

            throw $e;
        }
    }

    /**
     * چند فایلِ یک رکورد: همه می‌مانند یا هیچ‌کدام (`keepIf`، یکی درونِ دیگری). پسوند از نامی است که `DocumentFile` با محتوا سنجیده.
     *
     * @template T
     *
     * @param  list<UploadedFile>  $files
     * @param  Closure(list<array{path: string, name: string}>): T  $then
     * @param  list<array{path: string, name: string}>  $kept
     * @return T
     */
    public static function keepAll(array $files, string $directory, Closure $then, array $kept = []): mixed
    {
        $next = array_shift($files);

        return $next === null
            ? $then($kept)
            : self::keepIf($next, $directory, fn (string $path) => self::keepAll($files, $directory, $then, [...$kept, ['path' => $path, 'name' => self::safeOriginalName($next)]]),
                extension: strtolower($next->getClientOriginalExtension()));
    }

    /**
     * نامِ اصلیِ فایل، تمیزشده برای ذخیره.
     *
     * نامِ کلاینت کاملاً در اختیارِ فرستنده است و می‌تواند خطِ جدید، نقل‌قول یا
     * مسیر داشته باشد. امروز فقط ذخیره می‌شود، ولی روزی که کسی آن را در هدرِ
     * `Content-Disposition` بگذارد، `\r\n` داخلش یعنی تزریقِ هدر. تمیزکردن در
     * لحظه‌ی نوشتن ارزان‌تر از یادآوری در همه‌ی مصرف‌کننده‌هاست.
     */
    public static function safeOriginalName(UploadedFile $file): string
    {
        $name = basename($file->getClientOriginalName());
        $name = preg_replace('/[\x00-\x1F\x7F"\\\\]+/u', '', $name) ?? '';

        return Str::limit(trim($name), 120, '') ?: 'receipt';
    }

    /**
     * سروِ فایلِ ذخیره‌شده با نوعِ محتوای **صریح**.
     *
     * `Storage::response()` نوع را در لحظه‌ی سرو از روی محتوا حدس می‌زند. آن
     * حدس معمولاً درست است، ولی تضمینی که به کاربر می‌دهیم نباید به حدس وابسته
     * باشد: اینجا فقط نوع‌های فهرستِ بالا فرستاده می‌شوند و هر چیز دیگری
     * `octet-stream` می‌شود.
     *
     * همراه با `X-Content-Type-Options: nosniff` (R16) این یعنی فایلی که
     * کاربر آپلود کرده، هر چه باشد، در مرورگر به‌عنوان HTML اجرا نمی‌شود.
     */
    /**
     * پیوستِ پیام (مرحلهٔ ۱۰ · فاز ۱۲؛ بندهای ۴۸ و ۴۹).
     *
     * - نوعِ پاسخ از فهرستِ سرور و نوعِ پیوست، نه از حدسِ مرورگر (`nosniff` سراسری است).
     * - تصویر، صدا، ویدیو و PDF درون‌خطی؛ **بقیه دانلود** با نامِ تمیزشده — سندی که HTML یا اسکریپت هم باشد (polyglot)
     *   در صفحه اجرا نمی‌شود.
     * - دیسکِ محلی: `BinaryFileResponse` — از روی دیسک جریان می‌یابد (فایل به حافظه نمی‌آید) و درخواستِ `Range` را
     *   می‌پذیرد، که پخش و جلوزدنِ ویدیوی بزرگ (و Safari) به آن نیاز دارند. دیسکِ دیگر (S3): جریانِ `Storage`.
     */
    public static function serveAttachment(string $path, string $kind, ?string $name = null, ?string $disk = null, bool $download = false): Response
    {
        $disk ??= PrivateFiles::name();
        $extension = Str::lower(pathinfo($path, PATHINFO_EXTENSION));
        $video = in_array($kind, ['video', 'video_message'], true);
        $type = ($video ? self::VIDEO[$extension] ?? null : null) ?? self::SERVABLE[$extension] ?? 'application/octet-stream';
        $inline = ! $download && (in_array($kind, ['image', 'audio', 'video', 'video_message'], true) || $type === 'application/pdf');

        $fallback = preg_replace('/[^A-Za-z0-9._-]+/', '_', (string) $name) ?: 'file';
        $disposition = $inline ? 'inline' : HeaderUtils::makeDisposition('attachment', str_replace(['/', '\\', '%'], '-', $name ?: 'file'), $fallback);
        $headers = ['Content-Type' => $type, 'Content-Disposition' => $disposition, 'X-Content-Type-Options' => 'nosniff'];

        if (config('filesystems.disks.'.$disk.'.driver') === 'local') {
            $response = new BinaryFileResponse(Storage::disk($disk)->path($path), 200, $headers, true, null, false, false);
            $response->headers->set('Content-Type', $type);

            return $response;
        }

        return Storage::disk($disk)->response($path, null, $headers);
    }

    /** سندِ مالی: تصویر و PDF در مرورگر باز می‌شود، ورد و اکسل و پاورپوینت دانلود */
    public static function serveDocument(string $path, ?string $name): Response
    {
        return self::serveAttachment($path, self::isImage($path) ? 'image' : 'file', $name);
    }

    public static function isImage(string $path): bool
    {
        return in_array(Str::lower(pathinfo($path, PATHINFO_EXTENSION)), ['jpg', 'jpeg', 'png', 'webp', 'gif'], true);
    }

    public static function serve(string $path, array $headers = [], ?string $disk = null): StreamedResponse
    {
        $extension = Str::lower(pathinfo($path, PATHINFO_EXTENSION));
        $contentType = self::SERVABLE[$extension] ?? 'application/octet-stream';

        $disk ??= PrivateFiles::name();

        return Storage::disk($disk)->response($path, null, array_merge([
            'Content-Type' => $contentType,
            /*
             * PDF درون‌خطی می‌ماند و به `attachment` تبدیل نشد: مدیر باید رسید
             * را با یک کلیک ببیند، و نمایشگرِ PDFِ مرورگرها جداسازی‌شده است —
             * جاوااسکریپتِ داخلِ PDF به کوکی و DOMِ سایت نمی‌رسد. هزینه‌ی
             * تبدیلش (دانلودِ اجباریِ هر رسید) از فایده‌اش بیشتر بود.
             */
            'Content-Disposition' => 'inline',
        ], $headers));
    }
}
