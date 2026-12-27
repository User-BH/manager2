<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * فضای تبلیغاتیِ کامل («جزئیات ۳»، بندِ ۱۹): نوع، جا، ابعاد و ظرفیتِ هر فضا، روز و ساعتِ نمایشِ هر قرارداد، و دریافتی‌های آن.
 * فضاهای قبلی ظرفیتِ یک تبلیغِ همزمان دارند و قراردادهایشان تمام‌وقت‌اند؛ یعنی همان رفتارِ پیش از این.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ad_spaces', function (Blueprint $table) {
            $table->string('kind', 20)->default('other')->after('name');
            $table->string('code', 20)->nullable()->after('kind');
            $table->string('floor', 60)->nullable()->after('location');
            $table->unsignedInteger('width_cm')->nullable()->after('floor');
            $table->unsignedInteger('height_cm')->nullable()->after('width_cm');
            $table->boolean('is_lit')->default(false)->after('height_cm');
            $table->unsignedSmallInteger('capacity')->default(1)->after('is_lit');
            $table->unsignedBigInteger('daily_rial')->nullable()->after('capacity');
        });

        Schema::table('ad_bookings', function (Blueprint $table) {
            $table->string('contract_no', 40)->nullable()->after('brand');
            $table->json('show_weekdays')->nullable()->after('ends_on');
            $table->string('show_from', 5)->nullable()->after('show_weekdays');
            $table->string('show_to', 5)->nullable()->after('show_from');
        });

        Schema::create('ad_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('complex_id')->constrained()->restrictOnDelete();
            $table->foreignId('ad_booking_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('amount_rial');
            $table->date('paid_on');
            $table->string('note', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('voided_at')->nullable();
            $table->string('void_reason', 500)->nullable();
            $table->timestamps();
            $table->index(['complex_id', 'paid_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ad_payments');
        Schema::table('ad_bookings', fn (Blueprint $table) => $table->dropColumn(['contract_no', 'show_weekdays', 'show_from', 'show_to']));
        Schema::table('ad_spaces', fn (Blueprint $table) => $table->dropColumn(['kind', 'code', 'floor', 'width_cm', 'height_cm', 'is_lit', 'capacity', 'daily_rial']));
    }
};
