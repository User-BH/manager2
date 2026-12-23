<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * «ورود با ایمیل» (مرحلهٔ ۱۶ · فاز ۴).
 *
 * `email_codes`: کدِ یک‌بارمصرفِ هش‌شده، با مقصودش (ورود یا تأییدِ ایمیل). `email_login_requests`: ایمیل و رمزِ هش‌شده‌ای
 * که هنوز با کد تأیید نشده؛ برای هر حساب یکی. ایمیل و رمزِ canonical همان `users.email`، `users.email_verified_at` و
 * `users.password` است و فقط پس از تأیید نوشته می‌شود.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('email_codes', function (Blueprint $table) {
            $table->id();
            $table->string('email', 190);
            $table->string('purpose', 16);
            $table->string('code_hash');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->timestamps();

            $table->index(['email', 'purpose', 'created_at']);
            $table->index('created_at');
        });

        Schema::create('email_login_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->string('email', 190);
            $table->string('password_hash');
            $table->timestamp('expires_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_login_requests');
        Schema::dropIfExists('email_codes');
    }
};
