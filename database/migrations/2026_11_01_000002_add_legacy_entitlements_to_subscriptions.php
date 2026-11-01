<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * کاتالوگِ قابلیت (۱۴/۱) و تصمیمِ د-۱: اشتراک‌های فعالِ همین لحظه تا پایانِ دوره‌ی خریده‌شده دسترسیِ امروزشان را نگه
 * می‌دارند. پرچم فقط روی ردیف‌های فعال و منقضی‌نشده می‌نشیند؛ تمدید ردیفِ تازه می‌سازد و پرچم ندارد، پس پس از پایانِ
 * همین دوره قاعده‌ی پلن اعمال می‌شود.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->boolean('legacy_entitlements')->default(false)->after('status');
        });

        DB::table('subscriptions')
            ->where('status', 'active')
            ->where('ends_at', '>', now())
            ->update(['legacy_entitlements' => true]);
    }

    public function down(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->dropColumn('legacy_entitlements');
        });
    }
};
