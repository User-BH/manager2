<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * مالیِ تجاری (مرحلهٔ ۱۶ · فاز ۹؛ سندهای «تجاری - مدیر» و «تجاری - واحد»).
 *
 *   • `unit_rents`: «تعیین اجاره‌بها» — مبلغ (ریال) و مدتِ اجاره‌ی هر واحد.
 *   • `rent_schedules`: «صدورِ خودکار» — روزِ هر ماه، واحدها، مهلت، جریمه و پرداخت‌کننده؛ یکی برای هر مجتمع.
 *   • `unit_ledger_entries`: هزینه و درآمدِ خودِ واحد. جدولِ جدا، تا هیچ جمعِ مدیر به آن نرسد و برعکس.
 *   • `revisions`: تاریخچه‌ی ویرایشِ هر ردیفِ مالی، روی خودِ ردیف («نباید به‌صورت غیرقابل‌ردیابی تغییر کنند»).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('unit_rents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('complex_id')->constrained()->restrictOnDelete();
            $table->foreignId('unit_id')->unique()->constrained()->restrictOnDelete();
            // همیشه ریال، مستقل از واحدِ پولِ مجتمع (سند)
            $table->unsignedBigInteger('amount_rial')->nullable();
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->string('note', 255)->nullable();
            $table->json('revisions')->nullable();
            $table->timestamps();
        });

        Schema::create('rent_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('complex_id')->unique()->constrained()->restrictOnDelete();
            $table->boolean('is_active')->default(false);
            $table->unsignedTinyInteger('day');
            $table->unsignedSmallInteger('due_days');
            $table->string('payer', 8);
            $table->boolean('all_units')->default(true);
            $table->json('unit_ids')->nullable();
            $table->string('penalty_type', 16)->nullable();
            $table->decimal('penalty_value', 16, 2)->default(0);
            // آخرین ماهی که صادر شد؛ همین ستون اجرای دوباره را می‌گیرد
            $table->string('last_period', 7)->nullable();
            $table->json('last_result')->nullable();
            $table->timestamps();
        });

        Schema::create('unit_ledger_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('complex_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            // expenses · incomes
            $table->string('kind', 8);
            $table->string('title', 150);
            $table->decimal('amount', 16, 2);
            $table->string('category', 24);
            $table->date('entry_date');
            $table->string('period', 7);
            $table->string('description', 255)->nullable();
            $table->json('revisions')->nullable();
            $table->timestamp('voided_at')->nullable();
            $table->string('void_reason', 255)->nullable();
            $table->timestamps();
            $table->index(['complex_id', 'user_id', 'kind', 'period'], 'unit_ledger_owner_period_index');
        });

        foreach (['expenses', 'incomes'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->json('revisions')->nullable());
        }
    }

    public function down(): void
    {
        foreach (['expenses', 'incomes'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn('revisions'));
        }

        Schema::dropIfExists('unit_ledger_entries');
        Schema::dropIfExists('rent_schedules');
        Schema::dropIfExists('unit_rents');
    }
};
