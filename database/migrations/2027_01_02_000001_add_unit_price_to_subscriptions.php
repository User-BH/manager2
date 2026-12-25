<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * قیمت هر واحد در لحظه‌ی خرید (سند «جزئیات ۱»، بند ۴): افزایش واحد با همان مبلغی حساب می‌شود که هر واحد هنگام خرید داشت.
 *
 * برای خریدهای قبلی فقط وقتی پر می‌شود که از خودِ ردیف بی‌ابهام به دست بیاید: مجتمع افزایش واحد نداشته (`units` همان تعداد
 * خرید است) و تقسیم باقی‌مانده ندارد. بقیه خالی می‌مانند و قیمت امروز پلن مبنایشان است.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->unsignedBigInteger('unit_price')->nullable()->after('units');
        });

        $edited = DB::table('subscriptions')->where('purchase_kind', 'units')->where('status', 'applied')->distinct()->pluck('complex_id')->all();

        DB::table('subscriptions')->where('status', 'active')->where('units', '>', 0)->where('months', '>', 0)->where('list_amount', '>', 0)
            ->whereNotIn('complex_id', $edited)->orderBy('id')
            ->each(function (object $row) {
                $list = (int) $row->list_amount;
                $divisor = (int) $row->units * (int) $row->months;
                if ($list % $divisor === 0) {
                    DB::table('subscriptions')->where('id', $row->id)->update(['unit_price' => intdiv($list, $divisor)]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->dropColumn('unit_price');
        });
    }
};
