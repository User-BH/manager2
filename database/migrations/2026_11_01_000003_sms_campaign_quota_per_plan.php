<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * سهمیه‌ی پیامکِ یادآوری به سطحِ پلن (تصمیمِ د-۲، ۱۴/۱): پایه ۱، حرفه‌ای ۳ و پیشرفته بی‌سقفِ ماهانه.
 *
 * یکتاییِ (مجتمع، دوره) خودِ سهمیه‌ی «ماهی یک بار» بود. حالا شماره‌ی ارسال در همان دوره (`sequence`) بخشی از کلید است:
 * سهمیه‌ی n یعنی شماره‌های ۱ تا n، و دو کلیکِ هم‌زمان هر دو شماره‌ی بعدی را می‌خواهند و دیتابیس دومی را رد می‌کند —
 * همان تضمینِ پیشین، نه شمارشِ برنامه‌ای. کلیدِ تازه پیش از برداشتنِ قبلی ساخته می‌شود تا کلیدِ خارجیِ `complex_id` در
 * MySQL هیچ لحظه بی نمایه نماند.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sms_campaigns', function (Blueprint $table) {
            $table->unsignedSmallInteger('sequence')->default(1)->after('period');
        });

        Schema::table('sms_campaigns', function (Blueprint $table) {
            $table->unique(['complex_id', 'period', 'sequence']);
        });

        Schema::table('sms_campaigns', function (Blueprint $table) {
            $table->dropUnique(['complex_id', 'period']);
        });
    }

    public function down(): void
    {
        Schema::table('sms_campaigns', function (Blueprint $table) {
            $table->unique(['complex_id', 'period']);
        });

        Schema::table('sms_campaigns', function (Blueprint $table) {
            $table->dropUnique(['complex_id', 'period', 'sequence']);
            $table->dropColumn('sequence');
        });
    }
};
