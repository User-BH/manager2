<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * درصدِ تخفیفِ هر مدتِ اشتراک (۱۶/۱۲؛ سندِ «ادمین»، «تنظیمات حساب»): تا این‌جا ثابتِ کد بود و سوپر ادمین نمی‌توانست عوضش کند.
 *
 * شش مدت ثابت‌اند و فقط درصدشان ویرایش می‌شود. مقدارِ آغازین همان درصدهای سندِ «اولیه». خریدِ ثبت‌شده درصدِ خودش را روی
 * ردیفِ خودش دارد (`subscriptions.discount_percent`) و با تغییرِ این جدول عوض نمی‌شود.
 */
return new class extends Migration
{
    private const INITIAL = [1 => 0, 2 => 10, 3 => 20, 6 => 30, 9 => 40, 12 => 50];

    public function up(): void
    {
        Schema::create('term_discounts', function (Blueprint $table) {
            $table->id();
            $table->unsignedTinyInteger('months')->unique();
            $table->unsignedTinyInteger('percent');
            $table->timestamps();
        });

        foreach (self::INITIAL as $months => $percent) {
            DB::table('term_discounts')->insert(['months' => $months, 'percent' => $percent, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('term_discounts');
    }
};
