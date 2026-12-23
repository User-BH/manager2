<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * مدیریت و عمومی (مرحلهٔ ۱۶ · فاز ۱۰؛ سندهای «مسکونی/تجاری - مدیر» و «- واحد»).
 *
 *   • `rule_entries`: آیین‌نامه — قانون، پست و ساعاتِ کاری (یک ردیفِ `hours` برای هر مجتمع).
 *   • `complex_files`: فایل‌های هر رکوردِ مجتمع با توضیح؛ `owner_type` می‌گوید مالِ کدام بخش است و مجوزِ دیدنش هم از همان.
 *   • شکایت همان ساختارِ حادثه است (`incidents.kind`؛ سند: «با همین منطق و تاریخچه‌ی کامل») به‌علاوه‌ی آنچه مدیر می‌فرستد
 *     (`from_manager`)، گیرنده‌ی شخصی (`incident_people`) و گفت‌وگو (`incident_messages`). `member_id` ِ پیام می‌گوید این
 *     گفت‌وگو با کدام عضو است: پاسخِ یک گیرنده را گیرنده‌ی دیگر نمی‌بیند.
 *   • `amenities` و `amenity_bookings`: `seat_key` یکتا، پس حتی بی قفل هم یک جایگاهِ یک نوبت دو بار فروخته نمی‌شود.
 *   • `guard_ratings` همتای `service_ratings`.
 *   • `operation_notices` جای `service_notices`: «این اعلان برای این روز رفت»، برای هر نوعِ هشدار.
 *
 * @destructive `service_notices` پس از رونوشتِ همه‌ی ردیف‌هایش در `operation_notices` برداشته می‌شود؛ `down()` برش می‌گرداند.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rule_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('complex_id')->constrained()->restrictOnDelete();
            // rule · post · hours
            $table->string('kind', 8);
            $table->string('title', 150);
            $table->text('body')->nullable();
            $table->json('hours')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('removed_at')->nullable();
            $table->timestamps();
            $table->index(['complex_id', 'kind', 'removed_at']);
        });

        Schema::create('complex_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('complex_id')->constrained()->restrictOnDelete();
            // rule · amenity
            $table->string('owner_type', 12);
            $table->unsignedBigInteger('owner_id');
            // image · video · file
            $table->string('kind', 8);
            $table->string('path');
            $table->string('name', 150);
            $table->unsignedBigInteger('size');
            $table->string('description', 255)->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('removed_at')->nullable();
            $table->timestamps();
            $table->index(['owner_type', 'owner_id', 'removed_at']);
        });

        // «سایر» با نوعی که مدیر می‌نویسد
        Schema::table('periodic_services', fn (Blueprint $table) => $table->string('category_other', 60)->nullable());
        Schema::table('complex_guards', function (Blueprint $table) {
            $table->string('photo_path')->nullable();
            $table->timestamp('removed_at')->nullable();
        });

        Schema::create('guard_ratings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('complex_id')->constrained()->restrictOnDelete();
            $table->foreignId('complex_guard_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('period', 7);
            $table->unsignedTinyInteger('score');
            $table->string('comment', 500)->nullable();
            $table->timestamps();
            $table->unique(['complex_guard_id', 'user_id', 'period']);
        });

        Schema::create('operation_notices', function (Blueprint $table) {
            $table->id();
            // service_today · service_upcoming · guard_today
            $table->string('kind', 20);
            // سرویس، یا مجتمع برای نگهبانی
            $table->unsignedBigInteger('subject_id');
            $table->date('occurs_on');
            $table->timestamps();
            $table->unique(['kind', 'subject_id', 'occurs_on']);
        });
        DB::table('operation_notices')->insertUsing(
            ['kind', 'subject_id', 'occurs_on', 'created_at', 'updated_at'],
            DB::table('service_notices')->selectRaw("'service_today', periodic_service_id, occurs_on, created_at, updated_at"),
        );
        Schema::drop('service_notices');

        Schema::table('incidents', function (Blueprint $table) {
            // incident · complaint
            $table->string('kind', 10)->default('incident');
            $table->boolean('from_manager')->default(false);
            $table->index(['complex_id', 'kind', 'from_manager']);
        });

        Schema::create('incident_people', function (Blueprint $table) {
            $table->id();
            $table->foreignId('incident_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->unique(['incident_id', 'user_id']);
        });

        Schema::create('incident_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('incident_id')->constrained()->restrictOnDelete();
            // عضوی که گفت‌وگو با اوست؛ نویسنده یا خودِ اوست یا یک مدیر
            $table->foreignId('member_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('by_manager');
            $table->string('body', 2000)->nullable();
            $table->json('tags')->nullable();
            $table->timestamps();
            $table->index(['incident_id', 'member_id']);
        });

        Schema::create('announcement_people', function (Blueprint $table) {
            $table->id();
            $table->foreignId('announcement_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->unique(['announcement_id', 'user_id']);
        });

        Schema::create('amenities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('complex_id')->constrained()->restrictOnDelete();
            $table->string('name', 120);
            // `App\Enums\AmenityKind` — تصویرِ پیش‌فرض
            $table->string('kind', 16);
            $table->string('description', 2000)->nullable();
            $table->string('location', 120)->nullable();
            // {"6": {"from": "08:00", "to": "22:00"}} — کلید همان `dayOfWeek` ِ Carbon
            $table->json('schedule');
            $table->unsignedSmallInteger('slot_minutes');
            $table->unsignedSmallInteger('gap_minutes')->default(0);
            $table->unsignedSmallInteger('capacity')->default(1);
            // هر نفر: چند نوبت در روز، و چند روز در هر دوره
            $table->unsignedTinyInteger('slots_per_day')->default(1);
            $table->unsignedTinyInteger('limit_days')->nullable();
            $table->unsignedTinyInteger('limit_period')->nullable();
            $table->unsignedTinyInteger('advance_days')->default(14);
            $table->unsignedSmallInteger('cancel_hours')->default(0);
            // رزروی که در سایتِ دیگری انجام می‌شود
            $table->string('external_url', 500)->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('removed_at')->nullable();
            $table->timestamps();
            $table->index(['complex_id', 'removed_at']);
        });

        Schema::create('amenity_bookings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('complex_id')->constrained()->restrictOnDelete();
            $table->foreignId('amenity_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('unit_id')->nullable()->constrained()->nullOnDelete();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            // booked · cancelled
            $table->string('status', 10)->default('booked');
            $table->string('seat_key', 40)->nullable()->unique();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('cancel_reason', 255)->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
            $table->index(['amenity_id', 'status', 'starts_at']);
            $table->index(['user_id', 'status', 'starts_at']);
        });
    }

    public function down(): void
    {
        foreach (['amenity_bookings', 'amenities', 'announcement_people', 'incident_messages', 'incident_people'] as $table) {
            Schema::dropIfExists($table);
        }

        // شکایت در مدلِ پیشین وجود ندارد؛ پیش از برداشتنِ ستون می‌رود تا حادثه‌ی جعلی نشود
        $complaints = DB::table('incidents')->where('kind', 'complaint')->pluck('id');
        foreach ($complaints->chunk(500) as $ids) {
            foreach (['incident_units', 'incident_attachments'] as $table) {
                DB::table($table)->whereIn('incident_id', $ids)->delete();
            }
            DB::table('incidents')->whereIn('id', $ids)->delete();
        }
        Schema::table('incidents', function (Blueprint $table) {
            $table->dropIndex(['complex_id', 'kind', 'from_manager']);
        });
        Schema::table('incidents', fn (Blueprint $table) => $table->dropColumn(['kind', 'from_manager']));

        Schema::create('service_notices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('periodic_service_id')->constrained()->restrictOnDelete();
            $table->date('occurs_on');
            $table->timestamps();
            $table->unique(['periodic_service_id', 'occurs_on']);
        });
        DB::table('service_notices')->insertUsing(
            ['periodic_service_id', 'occurs_on', 'created_at', 'updated_at'],
            DB::table('operation_notices')->where('kind', 'service_today')->select(['subject_id', 'occurs_on', 'created_at', 'updated_at']),
        );
        Schema::drop('operation_notices');

        Schema::drop('guard_ratings');
        Schema::table('complex_guards', fn (Blueprint $table) => $table->dropColumn(['photo_path', 'removed_at']));
        Schema::table('periodic_services', fn (Blueprint $table) => $table->dropColumn('category_other'));
        Schema::drop('complex_files');
        Schema::drop('rule_entries');
    }
};
