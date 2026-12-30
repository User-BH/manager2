<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * فضاهای تبلیغاتی، «جزئیات ۶»، بندِ ۱.
 *
 *   • یک قیمت: تعرفه‌ی روزانه و ماهانه دیگر جدا نوشته نمی‌شود و از «قیمت هر جا برای چند روز» می‌آید (`AdTariff`). فضایی که فقط
 *     تعرفه‌ی بیرونی داشت همان را به عنوانِ قیمت می‌گیرد. مبلغِ قراردادهای ثبت‌شده دست نمی‌خورد.
 *   • `card_removed_at`: مدیر کارتِ تمام‌شده را از صفحه برمی‌دارد؛ ردیف و پرداخت‌هایش در تاریخچه می‌ماند.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['ad_bookings', 'ad_reservations'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->timestamp('card_removed_at')->nullable());
        }

        DB::table('ad_spaces')->whereNull('price_rial')->whereNotNull('monthly_rial')->update(['price_rial' => DB::raw('monthly_rial'), 'period_days' => 30]);
        DB::table('ad_spaces')->whereNull('price_rial')->whereNotNull('daily_rial')->update(['price_rial' => DB::raw('daily_rial'), 'period_days' => 1]);
        DB::table('ad_spaces')->whereNotNull('price_rial')->whereNull('period_days')->update(['period_days' => 30]);
        DB::table('ad_spaces')->whereNotNull('price_rial')->where('period_days', '>', 0)->orderBy('id')->each(function (object $space): void {
            $for = fn (int $days): int => (int) round($space->price_rial * $days / $space->period_days / 10) * 10;
            DB::table('ad_spaces')->where('id', $space->id)->update(['daily_rial' => $for(1), 'monthly_rial' => $for(30)]);
        });
    }

    public function down(): void
    {
        foreach (['ad_bookings', 'ad_reservations'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn('card_removed_at'));
        }
    }
};
