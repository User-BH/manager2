<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * اطلاع‌رسانی (۱۴/۸؛ سندِ مدیر ۲۴–۲۶، سندِ واحد ۹۵–۱۰۳، سندِ سوپر ادمین ۲۷–۳۷، تصمیم‌های د-۲ و د-۸).
 *
 * - اطلاعیه‌ی مجتمع: مخاطبِ واحدهای مشخص، انقضا، پیوست و نشانِ ویرایش.
 * - `hidden_at` روی اعلان و خواندنِ اطلاعیه: حذفِ نمایشی برای همان حساب؛ منبعِ اصلی دست نمی‌خورد.
 * - `sms_campaigns`: الگو، مخاطب و `client_key` که کلیکِ دوباره را بی‌اثر می‌کند و سهمیه را دو بار نمی‌سوزاند.
 * - اطلاعیه‌ی پلتفرم و کمپینِ پیامکِ پلتفرم جدا از مجتمع‌اند. ردیفِ هر گیرنده پیش از ارسال ساخته می‌شود تا تلاشِ دوباره‌ی صف پیامکِ
 *   تکراری نسازد. شماره و متنِ شخصی این‌جا نیست؛ گیرنده با شناسه‌ی حساب است.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('announcements', function (Blueprint $table) {
            $table->date('expires_on')->nullable();
            $table->string('attachment_path')->nullable();
            $table->string('attachment_name', 150)->nullable();
            $table->timestamp('edited_at')->nullable();
        });

        Schema::create('announcement_units', function (Blueprint $table) {
            $table->id();
            $table->foreignId('announcement_id')->constrained()->cascadeOnDelete();
            $table->foreignId('unit_id')->constrained()->restrictOnDelete();
            $table->unique(['announcement_id', 'unit_id']);
        });

        Schema::table('announcement_reads', function (Blueprint $table) {
            $table->timestamp('hidden_at')->nullable();
        });

        Schema::table('notifications', function (Blueprint $table) {
            $table->timestamp('hidden_at')->nullable();
        });

        Schema::table('sms_campaigns', function (Blueprint $table) {
            $table->string('template_key', 30)->nullable();
            $table->string('audience_label', 120)->nullable();
            $table->string('client_key', 64)->nullable();
            $table->unique(['complex_id', 'client_key']);
        });

        Schema::create('platform_announcements', function (Blueprint $table) {
            $table->id();
            $table->string('title', 150);
            $table->text('body');
            // `App\Models\PlatformAnnouncement::KINDS`
            $table->string('kind', 12);
            // all · managers · residents · complex
            $table->string('audience', 10);
            $table->foreignId('complex_id')->nullable()->constrained()->restrictOnDelete();
            // مسیرِ داخلیِ اختیاری؛ دسترسی را خودِ آن صفحه دوباره می‌سنجد
            $table->string('link', 200)->nullable();
            // draft · published · cancelled
            $table->string('status', 10)->default('draft');
            $table->timestamp('publish_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('edited_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['status', 'publish_at']);
        });

        Schema::create('platform_announcement_reads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('platform_announcement_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('read_at')->nullable();
            $table->timestamp('hidden_at')->nullable();
            $table->unique(['platform_announcement_id', 'user_id'], 'platform_reads_announcement_user_unique');
        });

        Schema::create('platform_sms_texts', function (Blueprint $table) {
            $table->id();
            $table->string('title', 120);
            $table->string('body', 700);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('platform_sms_campaigns', function (Blueprint $table) {
            $table->id();
            $table->string('message', 700);
            // all · managers · residents · complex
            $table->string('audience', 10);
            $table->foreignId('complex_id')->nullable()->constrained()->restrictOnDelete();
            // scheduled · sending · finished · stopped · cancelled
            $table->string('status', 10)->default('scheduled');
            $table->timestamp('scheduled_at');
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->unsignedInteger('recipients')->default(0);
            $table->unsignedInteger('attempts')->default(0);
            $table->unsignedInteger('delivered')->default(0);
            $table->unsignedInteger('failed')->default(0);
            $table->string('error_summary', 255)->nullable();
            $table->string('cancel_reason', 255)->nullable();
            $table->string('client_key', 64)->nullable()->unique();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['status', 'scheduled_at']);
        });

        Schema::create('platform_sms_recipients', function (Blueprint $table) {
            $table->id();
            $table->foreignId('platform_sms_campaign_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            // pending · sending · delivered · failed · unknown
            $table->string('status', 10)->default('pending');
            $table->timestamp('sent_at')->nullable();
            $table->unique(['platform_sms_campaign_id', 'user_id'], 'platform_sms_campaign_user_unique');
            $table->index(['platform_sms_campaign_id', 'status'], 'platform_sms_campaign_status_index');
        });
    }

    public function down(): void
    {
        foreach (['platform_sms_recipients', 'platform_sms_campaigns', 'platform_sms_texts', 'platform_announcement_reads', 'platform_announcements', 'announcement_units'] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::table('sms_campaigns', function (Blueprint $table) {
            $table->dropUnique(['complex_id', 'client_key']);
            $table->dropColumn(['template_key', 'audience_label', 'client_key']);
        });
        Schema::table('notifications', fn (Blueprint $table) => $table->dropColumn('hidden_at'));
        Schema::table('announcement_reads', fn (Blueprint $table) => $table->dropColumn('hidden_at'));
        Schema::table('announcements', fn (Blueprint $table) => $table->dropColumn(['expires_on', 'attachment_path', 'attachment_name', 'edited_at']));
    }
};
