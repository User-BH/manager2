<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * تا پنج فایل برای هر پیامِ تیکت، و «دیده شد» ِ دو طرف («جزئیات ۳»، بندِ ۵). تصویرِ تک‌فایلیِ پیام‌های قبلی سرِ جایش
 * (`attachment_path`) می‌ماند و در همان فهرست نشان داده می‌شود.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('support_ticket_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('support_ticket_message_id')->constrained()->restrictOnDelete();
            $table->string('path');
            $table->string('name', 150);
            $table->unsignedInteger('size');
            $table->timestamp('created_at')->nullable();
        });

        Schema::table('support_tickets', function (Blueprint $table) {
            $table->timestamp('staff_read_at')->nullable()->after('owner_read_at');
        });
    }

    public function down(): void
    {
        Schema::table('support_tickets', fn (Blueprint $table) => $table->dropColumn('staff_read_at'));
        Schema::dropIfExists('support_ticket_files');
    }
};
