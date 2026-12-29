<?php

use Illuminate\Database\Migrations\Migration;

/** داشبوردِ مستأجرِ مسکونیِ حرفه‌ای («جزئیات ۵»، بندِ ۱۳) به Preview ِ از پیش ساخته‌شده؛ همان راه و همان شرط‌های مهاجرتِ پیشین. */
return new class extends Migration
{
    public function up(): void
    {
        (require __DIR__.'/2027_01_08_000004_refresh_preview_accounts.php')->up();
    }

    public function down(): void
    {
        // داده‌ی نمونه برگشت ندارد
    }
};
