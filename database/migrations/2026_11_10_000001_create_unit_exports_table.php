<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * بسته‌ی خروجیِ اطلاعاتِ واحد (۱۴/۱۱؛ سندِ واحد ۱۱۴–۱۱۶). خروجیِ شخصی است، نه Backup و نه Restore؛ فایلش هفت روز
 * می‌ماند و با حساب یا مجتمع پاک می‌شود.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('unit_exports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('complex_id')->constrained()->cascadeOnDelete();
            $table->string('status', 16)->default('pending');
            $table->string('path')->nullable();
            $table->unsignedBigInteger('size')->nullable();
            $table->string('checksum', 64)->nullable();
            $table->json('manifest')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'complex_id', 'id']);
            $table->index(['status', 'expires_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('unit_exports');
    }
};
