<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * محدودیتِ ۷۲ ساعته‌ی درخواستِ عضویت به ازای هر شماره‌ی مقصد (۱۵/۵؛ سندِ داشبوردِ اولیه ۱۰).
 *
 * `requested_phone` شماره‌ی نرمال‌شده‌ی مدیر است که درخواست با آن فرستاده شد؛ فقط برای ردیفِ درخواست با شماره‌ی مدیر
 * پر می‌شود (QR شماره ندارد). مبنای محدودیت همین ستون و `created_at` ِ همان ردیف است، و چون ردیفِ تاریخچه حذف نمی‌شود،
 * محدودیت با پاک‌شدنِ چیزی دور زده نمی‌شود.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('complex_invitations', function (Blueprint $table) {
            $table->string('requested_phone', 11)->nullable()->after('phone');
            $table->index(['user_id', 'requested_phone', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::table('complex_invitations', function (Blueprint $table) {
            $table->dropIndex(['user_id', 'requested_phone', 'created_at']);
            $table->dropColumn('requested_phone');
        });
    }
};
