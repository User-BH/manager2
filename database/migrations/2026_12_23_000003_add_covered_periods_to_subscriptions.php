<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * دوره‌هایی که پرداختِ «افزایشِ واحد» مبلغشان را حساب کرده (مرحلهٔ ۱۶ · فاز ۳).
 *
 * 🔴 پیش از این پوشش از بازه‌ی زمانی حدس زده می‌شد؛ پلنی که میانِ شروع و تأییدِ پرداخت عوض می‌شد هم در همان بازه بود و
 * واحدِ افزوده را با قیمتِ پلنِ قبلی می‌گرفت. شناسه‌ی دوره‌ها در لحظه‌ی شروع ثبت می‌شود و پرداخت فقط روی همان‌ها می‌نشیند.
 * null برای همه‌ی خریدهای دیگر. بیرون از `fillable` — فقط `UnitAdjustment` می‌نویسد.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->json('covered_periods')->nullable()->after('units');
        });
    }

    public function down(): void
    {
        Schema::table('subscriptions', fn (Blueprint $table) => $table->dropColumn('covered_periods'));
    }
};
