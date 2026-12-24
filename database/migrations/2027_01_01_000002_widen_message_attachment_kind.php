<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * «پیام ویدیویی» روی MySQL ثبت نمی‌شد (۲۰۲۶-۱۲-۲۴): `video_message` سیزده حرف است و ستون کوتاه‌تر بود، پس هر ارسال خطای ۵۰۰
 * می‌داد. SQLite طول ستون را نمی‌سنجد و آزمون‌ها سبز بودند؛ در اجرای آزمون‌ها روی MySQL واقعی پیدا شد.
 *
 * @destructive ستون فقط بلندتر می‌شود و چیزی از دست نمی‌رود؛ برگشت، «پیام ویدیویی» را «ویدیو» می‌کند تا در ستون کوتاه جا شود.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->string('attachment_kind', 20)->nullable()->change();
        });
    }

    public function down(): void
    {
        DB::table('messages')->where('attachment_kind', 'video_message')->update(['attachment_kind' => 'video']);

        Schema::table('messages', function (Blueprint $table) {
            $table->string('attachment_kind', 10)->nullable()->change();
        });
    }
};
