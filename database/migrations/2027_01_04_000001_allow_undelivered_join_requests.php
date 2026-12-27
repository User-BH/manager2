<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * درخواستِ عضویتی که به کسی نرسیده («جزئیات ۳»، بندِ ۳): شماره‌ی واردشده مدیرِ هیچ مجتمعی نیست، ولی فرستنده همان «ارسال شد»
 * را می‌بیند. ردیفش مجتمع ندارد و فقط در تاریخچه‌ی خودِ فرستنده است تا محدودیتِ ۷۲ ساعته هم برای هر دو یکی باشد.
 *
 * @destructive ستون فقط `null` می‌پذیرد و چیزی از دست نمی‌رود؛ برگشت، درخواست‌های بی‌مجتمع (نرسیده) را پاک می‌کند.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('complex_invitations', function (Blueprint $table) {
            $table->unsignedBigInteger('complex_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        DB::table('complex_invitations')->whereNull('complex_id')->delete();
        Schema::table('complex_invitations', function (Blueprint $table) {
            $table->unsignedBigInteger('complex_id')->nullable(false)->change();
        });
    }
};
