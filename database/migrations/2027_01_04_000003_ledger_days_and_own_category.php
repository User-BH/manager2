<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * هزینه و درآمدِ چندروزه و دسته‌ی دلخواه («جزئیات ۳»، بندِ ۸). هر روز یک ردیف است تا جمعِ هر ماه درست بماند؛ `group_id` ردیف‌های
 * یک ثبت را کنارِ هم نگه می‌دارد. `type_note` نامِ دسته‌ای است که کاربر برای «سایر» نوشته.
 */
return new class extends Migration
{
    private const TABLES = ['expenses', 'incomes', 'unit_ledger_entries'];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->string('type_note', 60)->nullable();
                $table->ulid('group_id')->nullable()->index();
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropIndex(['group_id']);
                $table->dropColumn(['type_note', 'group_id']);
            });
        }
    }
};
