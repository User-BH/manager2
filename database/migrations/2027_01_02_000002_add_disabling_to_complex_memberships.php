<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * «غیرفعال کردن کاربر» و «کاربران حذف شده» (سند «جزئیات ۱»، بند ۱۲).
 *
 * `disabled_at`: عضویت فعال می‌ماند و داشبوردش هم؛ فقط همه‌ی بخش‌ها جز پشتیبانی بسته‌اند. با `suspended_at` فرق دارد که
 * کل دسترسی به مجتمع را می‌بندد.
 *
 * `ended_unit_number`: شماره‌ی واحدِ عضو در لحظه‌ی حذف. واحد و نوشته‌ی عضو بعد از حذف عوض یا پاک می‌شوند، پس بعداً از آن‌ها
 * خوانده نمی‌شود.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('complex_memberships', function (Blueprint $table) {
            $table->timestamp('disabled_at')->nullable()->after('suspended_at');
            $table->string('ended_unit_number', 30)->nullable()->after('end_reason');
        });
    }

    public function down(): void
    {
        Schema::table('complex_memberships', function (Blueprint $table) {
            $table->dropColumn(['disabled_at', 'ended_unit_number']);
        });
    }
};
