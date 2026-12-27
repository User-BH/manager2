<?php

use App\Services\Finance\RialConversion;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * همه‌ی مبلغ‌ها ریال («جزئیات ۳»، بندِ ۹). پس از مهاجرتی می‌آید که آخرین ستون‌های همین جدول‌ها را ساخته؛ خودِ تبدیل تکرارپذیر است.
 *
 * @destructive فقط پیش‌فرضِ ستون عوض می‌شود؛ مبلغ‌ها ضرب در ده می‌شوند و چیزی پاک نمی‌شود.
 *
 * برگشت ندارد: نسخه‌ی قبلیِ برنامه هم مجتمعِ ریالی را درست می‌خواند، پس برگرداندنِ کد به برگرداندنِ داده نیاز ندارد.
 */
return new class extends Migration
{
    /** در MySQL تغییرِ ستون تراکنشِ باز را می‌بندد؛ خودِ تبدیل برای هر مجتمع تراکنشِ خودش را دارد */
    public $withinTransaction = false;

    public function up(): void
    {
        Schema::table('complexes', fn (Blueprint $table) => $table->string('currency', 10)->default('rial')->change());

        app(RialConversion::class)->run();
    }

    public function down(): void
    {
        Schema::table('complexes', fn (Blueprint $table) => $table->string('currency', 10)->default('toman')->change());
    }
};
