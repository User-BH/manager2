<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * فرم‌های جدای مسکونی و تجاری و شخصی‌سازیِ داشبورد (مرحلهٔ ۱۶ · فاز ۵).
 *
 *   - `complexes.details`، `units.details`: فیلدهایی که ستونِ خودشان را ندارند (`InformationForms`).
 *   - `units.registered_at`: لحظه‌ای که مدیر اطلاعاتِ واحد را «ثبت» کرد؛ از آن پس اعلامِ عضو ردیفِ واحد را عوض نمی‌کند.
 *   - `unit_declarations`: آن‌چه مالک یا مستأجر خودش درباره‌ی واحدش نوشته. یکی برای هر عضو در هر مجتمع؛ `unit_id` خالی
 *     یعنی هنوز به واحدی وصل نشده (واحد پر است یا ظرفیت تمام شده) — مدیر می‌بیند، عضو نه.
 *   - `dashboard_preferences`: چینشِ ویجت‌ها و تم‌های هر حساب برای هر نوع داشبورد.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('complexes', function (Blueprint $table) {
            $table->json('details')->nullable();
        });

        Schema::table('units', function (Blueprint $table) {
            $table->json('details')->nullable();
            $table->timestamp('registered_at')->nullable();
        });

        Schema::create('unit_declarations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('complex_id')->constrained('complexes')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('unit_id')->nullable()->constrained('units')->nullOnDelete();
            $table->string('relation', 10);
            $table->string('unit_number', 20);
            $table->json('details');
            $table->timestamps();

            $table->unique(['complex_id', 'user_id']);
            $table->index(['complex_id', 'unit_id']);
        });

        Schema::create('dashboard_preferences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('dashboard', 32);
            $table->json('widgets')->nullable();
            $table->json('themes')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'dashboard']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dashboard_preferences');
        Schema::dropIfExists('unit_declarations');

        Schema::table('units', function (Blueprint $table) {
            $table->dropColumn(['details', 'registered_at']);
        });
        Schema::table('complexes', function (Blueprint $table) {
            $table->dropColumn('details');
        });
    }
};
