<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * دعوت و دفترچه تلفن (مرحلهٔ ۱۶ · فاز ۶).
 *
 * - `invite_code`: «لینک دعوت» که **مستقیم** عضو می‌کند؛ جدا از `join_code` ِ QR که فقط درخواست می‌سازد. دو ستون و نه یک
 *   ستون با نوع: عوض‌کردنِ یکی دیگری را از کار نمی‌اندازد.
 * - `*_history_cleared_at`: «پاک کردن تاریخچه» فقط نما را از این لحظه به بعد می‌گذارد؛ ردیف‌ها و لاگِ ممیزی می‌مانند.
 * - `phone_book_contacts.owner_user_id`: شماره‌ای که خودِ واحد نوشته؛ جز خودش هیچ‌کس، حتی مدیر، نمی‌بیند.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('complexes', function (Blueprint $table) {
            $table->string('invite_code', 32)->nullable()->unique();
            $table->timestamp('invite_code_created_at')->nullable();
            $table->timestamp('invites_history_cleared_at')->nullable();
            $table->timestamp('requests_history_cleared_at')->nullable();
        });

        Schema::table('phone_book_contacts', function (Blueprint $table) {
            $table->foreignId('owner_user_id')->nullable()->constrained('users')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('phone_book_contacts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('owner_user_id');
        });
        Schema::table('complexes', function (Blueprint $table) {
            $table->dropUnique(['invite_code']);
            $table->dropColumn(['invite_code', 'invite_code_created_at', 'invites_history_cleared_at', 'requests_history_cleared_at']);
        });
    }
};
