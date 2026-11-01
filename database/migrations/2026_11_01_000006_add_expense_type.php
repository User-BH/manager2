<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * نوعِ هزینه (۱۴/۲؛ سندِ مدیر ۱۱.۱) — `App\Enums\ExpenseType`. هزینه‌های موجود «سایر» شمرده می‌شوند (شرح‌شان همان عنوان).
 * افزودنِ ستونِ ساده جدول را در SQLite بازسازی نمی‌کند، پس قیدهای CHECK سرِ جایشان می‌مانند.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('expenses', function (Blueprint $table) {
            $table->string('expense_type', 20)->default('other')->after('category');
        });
    }

    public function down(): void
    {
        Schema::table('expenses', function (Blueprint $table) {
            $table->dropColumn('expense_type');
        });
    }
};
