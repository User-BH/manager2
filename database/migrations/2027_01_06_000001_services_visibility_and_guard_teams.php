<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * «جزئیات ۳»، بندهای ۱۵ و ۱۸: سرویسِ دوره‌ای با پیوندِ اینترنتی و انتخابِ آنچه واحدها می‌بینند؛ نگهبانی با چند نفر در یک کارت و
 * برنامه‌ی شیفتی که از تاریخِ استخدام و الگوی روزها محاسبه می‌شود، نه با ردیف‌های دستی.
 *
 * نگهبانِ موجود یک نفر در کارتِ خودش می‌شود. شیفت‌های دستیِ پیشین می‌مانند و تا وقتی کارت برنامه‌ی تازه ندارد همان‌ها نشان داده
 * می‌شوند.
 *
 * @destructive فقط جای نامِ کارت از ۱۲۰ به ۵۰۰ نویسه بزرگ می‌شود (`->change()`؛ در SQLite یعنی بازسازیِ جدول با همان ردیف‌ها). چیزی
 * کوتاه یا حذف نمی‌شود؛ برگشت نامِ بلندتر از ۱۲۰ نویسه را کوتاه می‌کند.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('periodic_services', function (Blueprint $table) {
            $table->string('link', 500)->nullable();
            $table->boolean('visible_to_units')->default(true);
            $table->boolean('show_phone')->default(true);
            $table->boolean('show_link')->default(true);
            $table->boolean('show_company')->default(true);
            $table->boolean('show_cost')->default(true);
        });
        // هزینه‌ی برآوردیِ سرویس‌های موجود تا امروز فقط برای مدیر بود؛ بی خواستِ او باز نمی‌شود
        DB::table('periodic_services')->update(['show_cost' => false]);

        Schema::table('complex_guards', function (Blueprint $table) {
            // نامِ کارت: نامِ همه‌ی نگهبان‌هایش
            $table->string('name', 500)->change();
            $table->date('employed_from')->nullable();
            $table->date('employed_to')->nullable();
            // odd · even · weekdays · interval (`App\Services\Operations\GuardRoster`)
            $table->string('shift_pattern', 10)->nullable();
            $table->json('shift_weekdays')->nullable();
            $table->date('shift_start')->nullable();
            $table->unsignedSmallInteger('shift_gap')->nullable();
            $table->string('shift_from', 5)->nullable();
            $table->string('shift_to', 5)->nullable();
        });

        Schema::create('guard_people', function (Blueprint $table) {
            $table->id();
            $table->foreignId('complex_id')->constrained()->restrictOnDelete();
            $table->foreignId('complex_guard_id')->constrained()->restrictOnDelete();
            $table->string('name', 120);
            $table->string('phone', 20)->nullable();
            $table->boolean('show_phone')->default(true);
            $table->string('photo_path')->nullable();
            $table->timestamp('removed_at')->nullable();
            $table->timestamps();
            $table->index(['complex_guard_id', 'removed_at']);
        });
        DB::table('complex_guards')->orderBy('id')->each(function (stdClass $guard): void {
            DB::table('guard_people')->insert([
                'complex_id' => $guard->complex_id, 'complex_guard_id' => $guard->id, 'name' => $guard->name, 'phone' => $guard->phone,
                'show_phone' => $guard->show_phone, 'photo_path' => $guard->photo_path, 'created_at' => now(), 'updated_at' => now(),
            ]);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('guard_people');
        DB::table('complex_guards')->whereRaw('length(name) > 120')->update(['name' => DB::raw('substr(name, 1, 120)')]);
        Schema::table('complex_guards', function (Blueprint $table) {
            $table->string('name', 120)->change();
            $table->dropColumn(['employed_from', 'employed_to', 'shift_pattern', 'shift_weekdays', 'shift_start', 'shift_gap', 'shift_from', 'shift_to']);
        });
        Schema::table('periodic_services', function (Blueprint $table) {
            $table->dropColumn(['link', 'visible_to_units', 'show_phone', 'show_link', 'show_company', 'show_cost']);
        });
    }
};
