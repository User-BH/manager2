<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * فضای تبلیغاتی برای واحدها («جزئیات ۴»، بندِ ۱۰).
 *
 * از جاهای یک فضا (`capacity`) شماری مالِ واحدهای خودِ مجتمع است (`unit_places`) و بقیه مالِ شرکت‌ها و افرادِ بیرون. فضاهای
 * موجود صفر می‌گیرند، پس تا مدیر نخواهد هیچ واحدی چیزی نمی‌بیند.
 *
 *   • `ad_reservations`: یک جا برای یک واحد؛ از «انتخاب» تا «پایانِ نمایش». `slot` یکتاست («فضا:جا») و فقط تا وقتی جا گرفته است
 *     مقدار دارد، پس دو واحد حتی با خطای برنامه هم یک جا را نمی‌گیرند.
 *   • `ad_orders`: هر تلاشِ پرداخت (درگاه یا رسید). جدا از `payments` است، چون آن جدول پول را روی بدهیِ شارژِ واحد می‌نشاند.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ad_spaces', function (Blueprint $table) {
            $table->unsignedSmallInteger('unit_places')->default(0);
            $table->unsignedBigInteger('price_rial')->nullable();
            $table->unsignedSmallInteger('period_days')->nullable();
            $table->unsignedSmallInteger('unit_limit')->default(1);
        });

        Schema::create('ad_reservations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('complex_id')->constrained()->restrictOnDelete();
            $table->foreignId('ad_space_id')->constrained()->restrictOnDelete();
            $table->foreignId('unit_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedSmallInteger('place_no');
            // held · checking · review · confirmed · released · rejected · cancelled (`App\Models\AdReservation`)
            $table->string('status', 12);
            $table->string('slot', 40)->nullable()->unique();
            // بها و مدتِ لحظه‌ی انتخاب؛ ویرایشِ بعدیِ فضا رزروِ گرفته‌شده را عوض نمی‌کند
            $table->unsignedBigInteger('amount_rial');
            $table->unsignedSmallInteger('days');
            $table->string('title', 120)->nullable();
            $table->string('note', 500)->nullable();
            $table->timestamp('held_until')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->string('close_reason', 500)->nullable();
            $table->timestamps();
            $table->index(['ad_space_id', 'status']);
            $table->index(['complex_id', 'created_at']);
            $table->index(['user_id', 'status']);
        });

        Schema::create('ad_orders', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->foreignId('complex_id')->constrained()->restrictOnDelete();
            $table->foreignId('ad_reservation_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            // online · receipt
            $table->string('method', 10);
            // pending · success · failed · rejected
            $table->string('status', 10);
            $table->unsignedBigInteger('amount_rial');
            $table->string('gateway', 20)->nullable();
            $table->string('ref_id')->nullable();
            $table->string('gateway_receipt')->nullable();
            $table->string('settlement_iban', 34)->nullable();
            $table->string('tracking_code')->nullable()->index();
            $table->date('paid_on')->nullable();
            $table->string('description', 500)->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('review_note', 500)->nullable();
            // due · done — پولی که رسیده ولی جایی پشتش نیست
            $table->string('refund_state', 5)->nullable();
            $table->timestamp('refunded_at')->nullable();
            $table->string('refund_note', 255)->nullable();
            $table->timestamps();
            $table->index(['method', 'status', 'created_at']);
        });

        // قراردادی که از رزروِ تأییدشده‌ی یک واحد ساخته شده؛ زمان‌بندی و گزارشِ درآمد همان جدول را می‌خوانند
        Schema::table('ad_bookings', fn (Blueprint $table) => $table->foreignId('ad_reservation_id')->nullable()->unique()->constrained()->restrictOnDelete());
    }

    public function down(): void
    {
        Schema::table('ad_bookings', function (Blueprint $table): void {
            // کلیدِ خارجی پیش از ایندکس (MySQL) و ایندکس پیش از ستون (SQLite)
            $table->dropForeign(['ad_reservation_id']);
            $table->dropUnique(['ad_reservation_id']);
            $table->dropColumn('ad_reservation_id');
        });
        Schema::dropIfExists('ad_orders');
        Schema::dropIfExists('ad_reservations');
        Schema::table('ad_spaces', fn (Blueprint $table) => $table->dropColumn(['unit_places', 'price_rial', 'period_days', 'unit_limit']));
    }
};
