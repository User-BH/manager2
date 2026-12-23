<?php

namespace App\Console\Commands;

use App\Services\Charge\RentScheduler;
use Illuminate\Console\Command;

/** صدورِ خودکارِ اجاره‌بهای مجتمع‌های تجاری (۱۶/۹)، هر روز یک بار؛ اجرای دوباره چیزی اضافه نمی‌کند. */
class IssueScheduledRents extends Command
{
    protected $signature = 'rents:issue';

    protected $description = 'اجاره‌بهای مجتمع‌هایی را که روزِ صدورشان رسیده صادر می‌کند';

    public function handle(RentScheduler $scheduler): int
    {
        $this->info('اجاره‌ی '.$scheduler->run().' مجتمع صادر شد.');

        return self::SUCCESS;
    }
}
