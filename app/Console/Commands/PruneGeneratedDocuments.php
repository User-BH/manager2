<?php

namespace App\Console\Commands;

use App\Models\GeneratedDocument;
use Illuminate\Console\Command;

/**
 * پاک‌کردنِ درخواست‌هایی که هرگز فایل نشدند (R28؛ «جزئیات ۳»، بندِ ۱۰).
 *
 * فایلِ ساخته‌شده **هیچ‌وقت** خودکار پاک نمی‌شود: مدیر تاریخچه‌ی گزارش‌ها را بی‌حذف می‌خواهد. فقط ردیفِ `failed` و ردیفِ
 * `pending` ی که کارگر هرگز برنداشته می‌رود، وگرنه کاربر تا ابد منتظرِ سندی می‌نشیند که نمی‌آید.
 */
class PruneGeneratedDocuments extends Command
{
    protected $signature = 'documents:prune {--days=14 : درخواست‌های ناتمام قدیمی‌تر از این تعداد روز}';

    protected $description = 'حذف درخواست‌های ناتمام ساخت PDF؛ فایل‌های ساخته‌شده می‌مانند';

    public function handle(): int
    {
        $days = max(1, (int) $this->option('days'));
        $cutoff = now()->subDays($days);

        $documents = GeneratedDocument::withoutGlobalScopes()
            ->where('status', '!=', GeneratedDocument::READY)
            ->where('created_at', '<', $cutoff)
            ->delete();

        $this->info($documents.' درخواستِ بی‌فایل پاک شد.');

        return self::SUCCESS;
    }
}
