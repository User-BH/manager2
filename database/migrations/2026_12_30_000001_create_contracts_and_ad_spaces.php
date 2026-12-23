<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * قراردادها و فضاهای تبلیغاتی (۱۶/۱۱؛ سندهای «تجاری - مدیر» و «تجاری - واحد»).
 *
 *   • `contract_terms`: مبالغِ قراردادِ یک نفر با مدیر، برای هر واحدش یک ردیف و همیشه به ریال. اجاره‌بهای همین‌جا جدولِ
 *     «تعیین اجاره‌بها» را پر می‌کند.
 *   • `document_folders`: پوشه‌های چندسطحی. `shelf` می‌گوید مالِ کدام قفسه است: قراردادهای یک نفر، «قراردادهای دیگر» ِ مدیر،
 *     یا پوشه‌های خصوصیِ خودِ واحد. فایل‌ها همان `complex_files` اند با `folder_id`.
 *   • `ad_spaces` و `ad_bookings`: فضا یک بار تعریف و بارها رزرو می‌شود؛ وضعیت از تاریخِ رزروها حساب می‌شود، نه ستونی که کهنه شود.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contract_terms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('complex_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('unit_id')->nullable()->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('rent_rial')->nullable();
            $table->unsignedBigInteger('increase_rial')->nullable();
            // [{label, amount}] — ودیعه، شارژِ ثابت، سرقفلی و هر مبلغِ دیگرِ قرارداد
            $table->json('extras')->nullable();
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->string('note', 1000)->nullable();
            $table->json('revisions')->nullable();
            $table->timestamps();
            $table->unique(['complex_id', 'user_id', 'unit_id']);
            $table->index('ends_on');
        });

        Schema::create('document_folders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('complex_id')->constrained()->restrictOnDelete();
            // contract · general · private
            $table->string('shelf', 12);
            // حسابِ همان نفر؛ برای «قراردادهای دیگر» شناسه‌ی مجتمع
            $table->unsignedBigInteger('owner_id');
            $table->foreignId('parent_id')->nullable()->constrained('document_folders')->restrictOnDelete();
            $table->string('name', 100);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('removed_at')->nullable();
            $table->timestamps();
            $table->index(['complex_id', 'shelf', 'owner_id', 'parent_id']);
        });

        Schema::table('complex_files', fn (Blueprint $table) => $table->foreignId('folder_id')->nullable()->constrained('document_folders')->restrictOnDelete());

        Schema::create('ad_spaces', function (Blueprint $table) {
            $table->id();
            $table->foreignId('complex_id')->constrained()->restrictOnDelete();
            $table->string('name', 120);
            $table->string('location', 150)->nullable();
            $table->text('description')->nullable();
            // تعرفه‌ی ماهانه‌ی خودِ فضا؛ مبلغِ توافق‌شده‌ی هر رزرو روی همان رزرو است
            $table->unsignedBigInteger('monthly_rial')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('removed_at')->nullable();
            $table->timestamps();
            $table->index(['complex_id', 'removed_at']);
        });

        Schema::create('ad_bookings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('complex_id')->constrained()->restrictOnDelete();
            $table->foreignId('ad_space_id')->constrained()->restrictOnDelete();
            $table->string('brand', 120);
            $table->string('contact_name', 120)->nullable();
            $table->string('contact_phone', 20);
            $table->unsignedBigInteger('amount_rial')->nullable();
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('note', 1000)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason', 255)->nullable();
            $table->timestamps();
            $table->index(['ad_space_id', 'cancelled_at', 'ends_on']);
            $table->index(['complex_id', 'ends_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ad_bookings');
        Schema::dropIfExists('ad_spaces');
        Schema::table('complex_files', fn (Blueprint $table) => $table->dropConstrainedForeignId('folder_id'));
        Schema::dropIfExists('document_folders');
        Schema::dropIfExists('contract_terms');
    }
};
