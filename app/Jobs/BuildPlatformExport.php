<?php

namespace App\Jobs;

use App\Exports\ReportExport;
use App\Models\PlatformExport;
use App\Services\System\PlatformEvents;
use App\Support\PrivateFiles;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * خروجیِ کاملِ پلتفرم (۱۴/۹؛ سند ۶۰–۶۲): CSV ِ هر مجموعه، با manifest، شمارِ ردیف و checksum. فهرستِ ستون‌ها سفید است، پس رمز، توکن، کلید و ستونِ تازه‌ی حساس خودکار وارد
 * نمی‌شود. Job فقط یک بار از «در انتظار» شروع می‌شود، پس تلاشِ دوباره خروجیِ دوم نمی‌سازد.
 */
class BuildPlatformExport extends BaseJob
{
    public int $timeout = 900;

    public int $tries = 1;

    /** @var array<string, list<string>> */
    public const DATASETS = [
        'complexes' => ['id', 'name', 'brand_name', 'type', 'address', 'province', 'city', 'postal_code', 'is_active', 'suspended_at', 'created_at'],
        'buildings' => ['id', 'complex_id', 'name', 'created_at'],
        'units' => ['id', 'complex_id', 'building_id', 'unit_number', 'block', 'floor', 'area', 'unit_type', 'occupancy_status', 'created_at'],
        'users' => ['id', 'name', 'phone', 'role', 'is_active', 'last_seen_at', 'created_at'],
        'complex_memberships' => ['id', 'user_id', 'complex_id', 'role', 'status', 'started_at', 'ended_at', 'end_reason'],
        'unit_user' => ['id', 'complex_id', 'unit_id', 'user_id', 'relation', 'is_current', 'start_date', 'end_date'],
        'plans' => ['id', 'name', 'slug', 'tier', 'complex_type', 'unit_price', 'is_active', 'sort_order'],
        'term_discounts' => ['id', 'months', 'percent'],
        'subscriptions' => ['id', 'complex_id', 'plan_id', 'purchase_kind', 'status', 'method', 'units', 'list_amount', 'discount_percent', 'amount', 'months', 'starts_at', 'ends_at', 'paid_at', 'created_at'],
        'support_tickets' => ['id', 'user_id', 'complex_id', 'title', 'topic', 'status', 'priority', 'created_at', 'closed_at'],
        'blog_posts' => ['id', 'title', 'slug', 'status', 'published_at', 'created_at'],
        'platform_announcements' => ['id', 'title', 'kind', 'audience', 'complex_id', 'status', 'publish_at', 'expires_at', 'created_at'],
    ];

    public function __construct(public readonly int $exportId) {}

    public function handle(): void
    {
        $claimed = PlatformExport::query()->whereKey($this->exportId)->where('status', PlatformExport::PENDING)
            ->update(['status' => PlatformExport::RUNNING, 'started_at' => now()]);
        if ($claimed !== 1) {
            return;
        }

        $export = PlatformExport::query()->findOrFail($this->exportId);
        $temp = tempnam(sys_get_temp_dir(), 'pexp');

        try {
            $zip = new ZipArchive;
            if ($temp === false || $zip->open($temp, ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('ساختِ فایلِ موقت ممکن نشد.');
            }

            $files = [];
            foreach (self::DATASETS as $table => $columns) {
                [$csv, $rows] = $this->csv($table, $columns);
                $zip->addFromString($table.'.csv', $csv);
                $files[] = ['file' => $table.'.csv', 'rows' => $rows, 'sha256' => hash('sha256', $csv)];
            }

            $manifest = [
                'generatedAt' => now()->toIso8601String(),
                'schemaVersion' => DB::table('migrations')->orderByDesc('id')->value('migration'),
                'kind' => 'export',
                'note' => 'این خروجی برای گزارش و انتقالِ داده است و Backup ِ قابلِ بازیابی نیست.',
                'excluded' => ['رمز و هشِ رمز', 'کدِ یک‌بارمصرف و توکن', 'کلید و اسرارِ پیکربندی', 'شبا', 'پیام‌های خصوصی', 'فایل‌های پیوست'],
                'files' => $files,
            ];
            $zip->addFromString('manifest.json', (string) json_encode($manifest, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
            $zip->close();

            $path = 'platform-exports/'.$export->id.'-'.bin2hex(random_bytes(12)).'.zip';
            $stream = fopen($temp, 'rb');
            Storage::disk(PrivateFiles::name())->put($path, $stream);
            if (is_resource($stream)) {
                fclose($stream);
            }

            $export->forceFill([
                'status' => PlatformExport::COMPLETED,
                'path' => $path,
                'size' => filesize($temp),
                'checksum' => hash_file('sha256', $temp),
                'manifest' => $manifest,
                'finished_at' => now(),
                'expires_at' => now()->addDays(PlatformExport::KEEP_DAYS),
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
        PlatformExport::query()->whereKey($this->exportId)->update(['status' => PlatformExport::FAILED, 'finished_at' => now(), 'error' => 'ساختِ خروجی شکست خورد؛ جزئیات در لاگِ سامانه است.']);
        PlatformEvents::record('export.failed', 'critical', 'شکستِ خروجیِ کاملِ پلتفرم', null, '/system/backup', 'export', $this->exportId, 'export.failed:'.$this->exportId);
    }

    /**
     * @param  list<string>  $columns
     * @return array{0: string, 1: int}
     */
    private function csv(string $table, array $columns): array
    {
        $handle = fopen('php://temp', 'r+');
        if ($handle === false) {
            throw new RuntimeException('حافظه‌ی موقت در دسترس نیست.');
        }
        fwrite($handle, "\xEF\xBB\xBF");
        fputcsv($handle, $columns, ',', '"', '');

        $rows = 0;
        DB::table($table)->select($columns)->orderBy('id')->chunk(1000, function ($chunk) use ($handle, $columns, &$rows): void {
            foreach ($chunk as $row) {
                fputcsv($handle, array_map(fn (string $c) => ReportExport::safe($row->{$c}), $columns), ',', '"', '');
                $rows++;
            }
        });

        rewind($handle);
        $csv = (string) stream_get_contents($handle);
        fclose($handle);

        return [$csv, $rows];
    }
}
