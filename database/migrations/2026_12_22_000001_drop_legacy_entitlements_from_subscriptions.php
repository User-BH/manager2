<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * پایانِ دسترسیِ «پیشینه» ِ ۱۴/۱ (تصمیمِ د-۱) — تصمیمِ ت-۳ ِ مرحلهٔ ۱۶: ساکنا هنوز عرضه نشده و همه‌ی کاربران آزمایشی‌اند،
 * پس همه‌ی داشبوردها فوراً به ماتریسِ قابلیتِ تازه درمی‌آیند و هیچ اشتراکی دسترسیِ دیروزش را نگه نمی‌دارد.
 *
 * @destructive ستونِ `subscriptions.legacy_entitlements` حذف می‌شود. فقط پرچمِ دسترسیِ پیشینه بود و از این مرحله هیچ کدی
 * نمی‌خواندش (ت-۳)؛ هیچ خرید، مبلغ یا تاریخی پاک نمی‌شود و `down()` ستون را (با مقدارِ پیش‌فرضِ false) برمی‌گرداند.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('subscriptions', 'legacy_entitlements')) {
            Schema::table('subscriptions', function (Blueprint $table) {
                $table->dropColumn('legacy_entitlements');
            });
        }
    }

    public function down(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->boolean('legacy_entitlements')->default(false)->after('status');
        });
    }
};
