<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * «جزئیات ۸»، بندهای ۵ و ۶.
 *
 * - `users.notification_sound`: صدای اعلان؛ برای همه روشن شروع می‌شود و در «تنظیمات داشبورد» خاموش می‌شود.
 * - ورود با ایمیل رفت و «نام کاربری + رمز» جایش نشست (`users.username` از پیش هست). دو جدولِ کدِ ایمیلی فقط ردیفِ چنددقیقه‌ای
 *   داشتند و می‌روند. ستونِ `users.email` دست نمی‌خورد: دیگر نوشته و نشان داده نمی‌شود، ولی پاک کردنِ نوشته‌ی کاربران تصمیمِ
 *   جداست.
 *
 * @destructive فقط دو جدولِ موقتِ کدِ ایمیلی (عمرِ ردیف‌ها ۵ و ۱۵ دقیقه) حذف می‌شوند؛ هیچ داده‌ی ماندگاری در آن‌ها نیست.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->boolean('notification_sound')->default(true));
        Schema::dropIfExists('email_login_requests');
        Schema::dropIfExists('email_codes');
    }

    public function down(): void
    {
        (require database_path('migrations/2026_12_24_000001_create_email_login_tables.php'))->up();
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('notification_sound'));
    }
};
