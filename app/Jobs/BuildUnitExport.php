<?php

namespace App\Jobs;

use App\Exports\ReportExport;
use App\Models\Complex;
use App\Models\UnitExport;
use App\Models\User;
use App\Services\Units\UnitExportContents;
use App\Support\Pdf;
use App\Support\PrivateFiles;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * ساختِ بسته‌ی خروجیِ واحد (۱۴/۱۱؛ سندِ واحد ۱۱۴–۱۱۶): `data.json` با همه‌ی مجموعه‌ها، CSV ِ مجموعه‌های جدولی،
 * `summary.pdf` و `manifest.json` با شمار، checksum و فهرستِ آنچه نیامده. از «در انتظار» فقط یک بار شروع می‌شود.
 */
class BuildUnitExport extends BaseJob
{
    public int $timeout = 300;

    public int $tries = 1;

    private const CSV = ['bills', 'payments', 'wallet_history', 'announcements', 'incidents', 'complaints', 'amenity_bookings', 'contracts', 'meeting_minutes'];

    public function __construct(public readonly int $exportId) {}

    public function handle(UnitExportContents $contents): void
    {
        $claimed = UnitExport::query()->whereKey($this->exportId)->where('status', UnitExport::PENDING)->update(['status' => UnitExport::RUNNING]);
        if ($claimed !== 1) {
            return;
        }

        $export = UnitExport::query()->findOrFail($this->exportId);
        $temp = tempnam(sys_get_temp_dir(), 'uexp');

        try {
            $user = User::query()->findOrFail($export->user_id);
            $complex = Complex::query()->findOrFail($export->complex_id);
            $data = $contents->collect($user, $complex);

            $zip = new ZipArchive;
            if ($temp === false || $zip->open($temp, ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('ساختِ فایلِ موقت ممکن نشد.');
            }

            $files = [];
            $add = function (string $name, string $body, ?int $rows = null) use ($zip, &$files): void {
                $zip->addFromString($name, $body);
                $files[] = ['file' => $name, 'rows' => $rows, 'sha256' => hash('sha256', $body)];
            };

            $add('data.json', (string) json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
            foreach (self::CSV as $set) {
                $add($set.'.csv', $this->csv($data[$set]), count($data[$set]));
            }
            $add('summary.pdf', Pdf::fromView('pdf.unit-export', ['complex' => $complex, 'user' => $user, 'data' => $data]));

            $manifest = [
                'kind' => 'personal-export',
                'note' => 'این بسته خروجیِ اطلاعاتِ شماست؛ Backup نیست و قابلِ بازگرداندن به سامانه نیست.',
                'generatedAt' => now()->toIso8601String(),
                'schemaVersion' => DB::table('migrations')->orderByDesc('id')->value('migration'),
                'counts' => array_map(count(...), $data),
                // مجموعه‌ای که به سقف رسیده باید در خودِ بسته معلوم باشد، نه کامل به نظر برسد (سندِ واحد ۱۱۶)
                'rowLimit' => UnitExportContents::LIMIT,
                'reachedLimit' => array_keys(array_filter($data, fn (array $rows) => count($rows) >= UnitExportContents::LIMIT)),
                'excluded' => UnitExportContents::EXCLUDED,
                'files' => $files,
            ];
            $zip->addFromString('manifest.json', (string) json_encode($manifest, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
            $zip->close();

            $path = 'unit-exports/'.$export->id.'-'.bin2hex(random_bytes(12)).'.zip';
            $stream = fopen($temp, 'rb');
            Storage::disk(PrivateFiles::name())->put($path, $stream);
            if (is_resource($stream)) {
                fclose($stream);
            }

            $export->forceFill([
                'status' => UnitExport::COMPLETED,
                'path' => $path,
                'size' => filesize($temp),
                'checksum' => hash_file('sha256', $temp),
                'manifest' => $manifest,
                'finished_at' => now(),
                'expires_at' => now()->addDays(UnitExport::KEEP_DAYS),
            ])->save();
        } catch (Throwable $e) {
            $this->fail($e);
        } finally {
            if (is_string($temp) && is_file($temp)) {
                @unlink($temp);
            }
        }
    }

    public function failed(?Throwable $exception): void
    {
        parent::failed($exception);
        UnitExport::query()->whereKey($this->exportId)->update(['status' => UnitExport::FAILED, 'finished_at' => now()]);
    }

    /** @param list<array<string, mixed>> $rows */
    private function csv(array $rows): string
    {
        $handle = fopen('php://temp', 'r+');
        if ($handle === false) {
            throw new RuntimeException('حافظه‌ی موقت در دسترس نیست.');
        }
        fwrite($handle, "\xEF\xBB\xBF");
        if ($rows !== []) {
            fputcsv($handle, array_keys($rows[0]), ',', '"', '');
            foreach ($rows as $row) {
                fputcsv($handle, array_map(fn ($value) => ReportExport::safe($value), array_values($row)), ',', '"', '');
            }
        }
        rewind($handle);
        $csv = (string) stream_get_contents($handle);
        fclose($handle);

        return $csv;
    }
}
