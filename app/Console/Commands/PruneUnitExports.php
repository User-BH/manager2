<?php

namespace App\Console\Commands;

use App\Models\UnitExport;
use App\Support\PrivateFiles;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * پاک‌کردنِ فایلِ خروجی‌های منقضیِ واحد (۱۴/۱۱؛ سندِ واحد ۱۱۶). ردیف به‌عنوانِ سابقه می‌ماند، بی فایل.
 */
class PruneUnitExports extends Command
{
    protected $signature = 'unit-exports:prune';

    protected $description = 'پاک‌کردنِ فایلِ خروجی‌های منقضی‌شده‌ی اطلاعاتِ واحد';

    public function handle(): int
    {
        UnitExport::query()->where('status', UnitExport::COMPLETED)->where('expires_at', '<', now())->each(function (UnitExport $export): void {
            if ($export->path !== null) {
                Storage::disk(PrivateFiles::name())->delete($export->path);
            }
            $export->forceFill(['status' => UnitExport::EXPIRED, 'path' => null])->save();
        });

        return self::SUCCESS;
    }
}
