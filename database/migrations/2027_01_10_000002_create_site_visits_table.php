<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * بازدیدِ سایت برای «گزارش بازه» («جزئیات ۷»، بندِ ۶). هر بازدیدکننده در هر روز یک ردیف با شمارِ صفحه‌هایش؛ نشانیِ IP ذخیره نمی‌شود، فقط
 * هشِ کلیددارِ آن با نامِ مرورگر (`App\Services\System\SiteVisits`).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_visits', function (Blueprint $table) {
            $table->id();
            $table->date('day');
            $table->char('visitor', 64);
            $table->unsignedInteger('views')->default(0);
            $table->unique(['day', 'visitor']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_visits');
    }
};
