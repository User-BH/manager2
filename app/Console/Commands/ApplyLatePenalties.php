<?php

namespace App\Console\Commands;

use App\Services\Charge\LatePenalty;
use Illuminate\Console\Command;

/** جریمه‌ی دیرکردِ قبض‌های عقب‌افتاده (۱۶/۸)، هر روز یک بار؛ اجرای دوباره در همان روز چیزی اضافه نمی‌کند. */
class ApplyLatePenalties extends Command
{
    protected $signature = 'bills:penalize';

    protected $description = 'جریمه‌ی دیرکردِ قبض‌هایی را که مهلتشان گذشته حساب می‌کند';

    public function handle(LatePenalty $penalty): int
    {
        $this->info('جریمه روی '.$penalty->run().' قبض نشست.');

        return self::SUCCESS;
    }
}
