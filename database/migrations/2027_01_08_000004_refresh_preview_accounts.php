<?php

use App\Support\Preview;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Artisan;
use Symfony\Component\Console\Output\ConsoleOutput;

/**
 * حساب‌ها و مجتمع‌های آزمایشی روی Preview ِ از پیش ساخته‌شده همین‌جا به ساختارِ تازه می‌رسند.
 *
 * `deploy.sh` وسطِ کارِ خودش `git pull` می‌کند ولی تا آخر با متنِ قدیمی‌اش اجرا می‌شود؛ گامِ تازه‌ی `preview:seed` برای همین در اولین
 * استقرار جا می‌ماند و داشبوردهای آزمایشی عوض نمی‌شدند. مهاجرت را نسخه‌ی قدیمیِ اسکریپت هم اجرا می‌کند.
 *
 * فقط روی Preview ِ برچسب‌دار؛ روی محصول، توسعه، آزمون و پایگاه‌داده‌ی خالی کاری نمی‌کند. چیزی پاک و رمزی عوض نمی‌شود. شکستش
 * استقرار را نمی‌خواباند: `deploy.sh` ِ تازه همان فرمان را دوباره اجرا می‌کند.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Preview::active() || Preview::databaseRole() !== Preview::ENVIRONMENT) {
            return;
        }

        $output = new ConsoleOutput;
        try {
            // رمزِ حسابی که همین اجرا بسازد فقط همین یک بار چاپ می‌شود
            Artisan::call('preview:seed', [], $output);
        } catch (Throwable $e) {
            report($e);
            $output->writeln('<comment>حساب‌های آزمایشی به‌روز نشدند؛ دستی اجرا کنید: php artisan preview:seed</comment>');
        }
    }

    public function down(): void
    {
        // داده‌ی نمونه برگشت ندارد
    }
};
