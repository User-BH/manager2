<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * پنلِ سوپر ادمین (۱۴/۹؛ سندِ سوپر ادمین ۴–۱۹، ۳۱–۳۳، ۳۸–۴۶، ۶۰–۶۲).
 *
 * - `audit_logs.request_id`: هر رویدادِ audit به درخواستش وصل است (سند ۴ و ۵۴).
 * - `plan_card_versions`: متنِ نمایشیِ کارت با پیش‌نویس، انتشار و نسخه. Entitlement را عوض نمی‌کند و قیمتِ سفارشِ گذشته را هم (سند ۹–۱۰).
 * - `platform_events`: مرکزِ رویدادها؛ `dedupe_key` یکتا تکرارِ یک رخداد را بی‌اثر می‌کند. خواندن و حذفِ نمایشی برای هر مدیر جداست و رویداد می‌ماند.
 * - `blog_post_views`: شمارِ روزانه، بی نشانیِ IP و بی ادعای بازدیدکننده‌ی یکتا (سند ۴۶).
 * - `platform_exports`: خروجیِ کامل به‌صورتِ Job، با manifest و checksum (سند ۶۰–۶۲). فایلش جزوِ بکاپ نیست و عمرِ محدود دارد.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->string('request_id', 64)->nullable()->index();
        });

        Schema::create('plan_card_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('number');
            // draft · published · archived
            $table->string('status', 10)->default('draft');
            $table->string('title', 100);
            $table->string('description', 500)->nullable();
            $table->string('badge', 40)->nullable();
            // فهرستِ کلیدهای کاتالوگ به ترتیبِ نمایش (`PlanCatalog::cardOptions`)
            $table->json('items');
            $table->unsignedInteger('sort_order')->default(0);
            $table->string('note', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->unique(['plan_id', 'number']);
            $table->index(['plan_id', 'status']);
        });

        Schema::create('platform_events', function (Blueprint $table) {
            $table->id();
            $table->string('type', 30);
            // info · warning · critical
            $table->string('severity', 10)->default('info');
            $table->string('title', 200);
            $table->string('summary', 255)->nullable();
            $table->string('url', 200)->nullable();
            $table->string('subject_type', 30)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('request_id', 64)->nullable();
            $table->string('dedupe_key', 120)->nullable()->unique();
            $table->timestamp('occurred_at');
            $table->index(['type', 'occurred_at']);
            $table->index(['severity', 'occurred_at']);
        });

        Schema::create('platform_event_reads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('platform_event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('read_at')->nullable();
            $table->timestamp('hidden_at')->nullable();
            $table->unique(['platform_event_id', 'user_id'], 'platform_event_reads_event_user_unique');
        });

        Schema::create('blog_post_views', function (Blueprint $table) {
            $table->id();
            $table->foreignId('blog_post_id')->constrained()->cascadeOnDelete();
            $table->date('day');
            $table->unsignedInteger('views')->default(0);
            $table->unique(['blog_post_id', 'day']);
        });

        Schema::create('platform_exports', function (Blueprint $table) {
            $table->id();
            // pending · running · completed · failed · expired
            $table->string('status', 10)->default('pending');
            $table->string('path')->nullable();
            $table->unsignedBigInteger('size')->nullable();
            $table->string('checksum', 64)->nullable();
            $table->json('manifest')->nullable();
            $table->string('error', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
            $table->index('status');
        });
    }

    public function down(): void
    {
        foreach (['platform_exports', 'blog_post_views', 'platform_event_reads', 'platform_events', 'plan_card_versions'] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::table('audit_logs', function (Blueprint $table) {
            $table->dropIndex(['request_id']);
            $table->dropColumn('request_id');
        });
    }
};
