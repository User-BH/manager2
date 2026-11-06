<?php

namespace App\Console\Commands;

use App\Models\PlatformExport;
use App\Support\PrivateFiles;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * پاک‌کردنِ فایلِ خروجی‌های منقضی (۱۴/۹؛ سند ۶۲). ردیف و manifest برای سابقه می‌مانند.
 */
class PrunePlatformExports extends Command
{
    protected $signature = 'platform-exports:prune';

    protected $description = 'پاک‌کردنِ فایلِ خروجی‌های منقضی‌شده‌ی پلتفرم';

    public function handle(): int
    {
        PlatformExport::query()->where('status', PlatformExport::COMPLETED)->where('expires_at', '<', now())->each(function (PlatformExport $export): void {
            if ($export->path !== null) {
                Storage::disk(PrivateFiles::name())->delete($export->path);
            }
            $export->forceFill(['status' => PlatformExport::EXPIRED, 'path' => null])->save();
        });

        return self::SUCCESS;
    }
}
