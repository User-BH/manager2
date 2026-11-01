<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * تیکتِ پشتیبانی (۱۴/۴؛ سندِ اولیه ۱۱، سندِ سوپر ادمین ۶۴–۶۹، تصمیمِ د-۴).
 *
 * - مالکیت با **حساب** (`user_id`)، نه مجتمع: تیکتِ شخصی به اعضای دیگرِ مجتمع نمی‌رسد (اولیه ۱۱.۷). `complex_id` فقط
 *   زمینه‌ای است که کاربر هنگامِ ثبت در آن بود — برای سوپر ادمین، نه برای دسترسی.
 * - گفت‌وگو در `support_ticket_messages`: پاسخ (`reply`)، یادداشتِ داخلی (`note`) و رویداد (`event`، تغییرِ وضعیت،
 *   اولویت یا مسئول). `visibility` ستونِ جدا است تا مرزِ «کاربر نمی‌بیند» در خودِ کوئری بنشیند، نه در رابط (۶۶).
 * - هیچ ردیفی حذف نمی‌شود؛ «بستن» وضعیت است (۱۱.۸: حذف، بستن و آرشیو جدا).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('support_tickets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('complex_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title', 150);
            // `App\Enums\TicketTopic`
            $table->string('topic', 20);
            // `App\Enums\TicketStatus`
            $table->string('status', 15)->default('new');
            // `App\Enums\TicketPriority`
            $table->string('priority', 10)->default('normal');
            $table->foreignId('assignee_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('last_activity_at')->nullable();
            $table->timestamp('last_staff_reply_at')->nullable();
            // آخرین باری که مالک تیکت را دید — نشانِ «پاسخِ تازه» (۱۱.۷)
            $table->timestamp('owner_read_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'last_activity_at']);
            $table->index(['status', 'last_activity_at']);
        });

        Schema::create('support_ticket_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('support_ticket_id')->constrained()->restrictOnDelete();
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            // reply · note · event
            $table->string('kind', 6);
            // public · internal
            $table->string('visibility', 8);
            // پیامِ کاربر یا تیمِ پشتیبانی — برای نمایش، مستقل از نقشِ امروزِ نویسنده
            $table->boolean('from_staff')->default(false);
            $table->text('body')->nullable();
            // رویداد: {field, from, to}
            $table->json('meta')->nullable();
            $table->string('attachment_path')->nullable();
            $table->string('attachment_name', 150)->nullable();
            $table->timestamps();
            $table->index(['support_ticket_id', 'visibility', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('support_ticket_messages');
        Schema::dropIfExists('support_tickets');
    }
};
