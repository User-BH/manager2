<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * عملیاتِ مجتمع (۱۴/۶؛ سندِ مدیر ۱۸–۲۰، سندِ واحد ۵۹–۷۷): سرویس‌های دوره‌ای، نگهبانی و شیفت، خسارات و حوادث.
 *
 * - نمونه‌های سرویس ذخیره نمی‌شوند؛ از برنامه محاسبه می‌شوند، پس بارگذاریِ تقویم ردیفی نمی‌سازد (واحد ۶۲). `service_notices`
 *   فقط «اعلانِ این روز فرستاده شد» است و یکتایی‌اش اجرای دوباره‌ی Job را بی‌اثر می‌کند.
 * - شیفت ردیفِ واقعی است؛ `live_key` یکتا: یک شیفتِ زنده برای هر (نگهبان، لحظه‌ی شروع)، و لغو جای آن را آزاد می‌کند.
 * - حادثه هزینه نمی‌سازد؛ فقط به هزینه‌ی ثبت‌شده اشاره می‌کند (`expense_id` یکتا، واحد ۷۶). سرویس هم با
 *   `expenses.periodic_service_id` (مدیر ۱۸.۵).
 * - `operation_events` تاریخچه‌ی همه است؛ `is_public` می‌گوید ساکن هم می‌بیند یا فقط مدیر. هیچ‌کدام حذف نمی‌شوند.
 * - مجوزِ تازه‌ی `operations`: مدیرِ فرعی‌ای که همه‌ی مجوزها را داشت (مدیرِ مستقیمِ پیش از ۱۴/۱) آن را هم می‌گیرد.
 */
return new class extends Migration
{
    private const OLD_PERMISSIONS = ['residents_view', 'residents_manage', 'invitations', 'bills', 'payments', 'reports', 'expenses', 'sms', 'announcements', 'messenger', 'service_requests'];

    public function up(): void
    {
        Schema::create('periodic_services', function (Blueprint $table) {
            $table->id();
            $table->foreignId('complex_id')->constrained()->restrictOnDelete();
            $table->string('title', 120);
            // `App\Enums\ServiceCategory`
            $table->string('category', 20);
            $table->string('description', 1000)->nullable();
            $table->string('provider_company', 120)->nullable();
            $table->string('contact_name', 120)->nullable();
            $table->string('contact_phone', 20)->nullable();
            $table->string('location', 120)->nullable();
            // once · weekly · every_days · monthly
            $table->string('repeat', 12);
            $table->json('weekdays')->nullable();
            $table->unsignedSmallInteger('every_days')->nullable();
            $table->date('start_date');
            $table->date('end_date')->nullable();
            $table->string('start_time', 5);
            $table->unsignedSmallInteger('duration_minutes')->nullable();
            // active · paused · ended
            $table->string('status', 10)->default('active');
            $table->timestamp('ended_at')->nullable();
            // فقط برای مدیر
            $table->string('admin_note', 500)->nullable();
            $table->decimal('estimated_cost', 14, 2)->nullable();
            $table->date('contract_ends_on')->nullable();
            $table->string('attachment_path')->nullable();
            $table->string('attachment_name', 150)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['complex_id', 'status']);
        });

        Schema::create('service_ratings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('complex_id')->constrained()->restrictOnDelete();
            $table->foreignId('periodic_service_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            // هر حساب برای هر سرویس، یک امتیاز در هر دوره‌ی شمسی (ویرایش همان ردیف)
            $table->string('period', 7);
            $table->unsignedTinyInteger('score');
            $table->string('comment', 500)->nullable();
            $table->timestamps();
            $table->unique(['periodic_service_id', 'user_id', 'period']);
        });

        Schema::create('service_notices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('periodic_service_id')->constrained()->restrictOnDelete();
            $table->date('occurs_on');
            $table->timestamps();
            $table->unique(['periodic_service_id', 'occurs_on']);
        });

        Schema::create('complex_guards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('complex_id')->constrained()->restrictOnDelete();
            $table->string('name', 120);
            $table->string('phone', 20)->nullable();
            // شماره‌ی کاری برای ساکنان؛ خاموش که باشد فقط مدیر می‌بیند
            $table->boolean('show_phone')->default(true);
            $table->string('company', 120)->nullable();
            $table->string('title', 120)->nullable();
            $table->string('note', 255)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamp('deactivated_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['complex_id', 'is_active']);
        });

        Schema::create('guard_shifts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('complex_id')->constrained()->restrictOnDelete();
            $table->foreignId('complex_guard_id')->constrained()->restrictOnDelete();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->string('post', 120)->nullable();
            $table->string('note', 255)->nullable();
            // scheduled · cancelled
            $table->string('status', 10)->default('scheduled');
            $table->string('cancel_reason', 255)->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('live_key', 40)->nullable()->unique();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['complex_id', 'status', 'starts_at']);
            $table->index(['complex_guard_id', 'starts_at']);
        });

        Schema::create('operation_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('complex_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('unit_id')->nullable()->constrained()->nullOnDelete();
            // service · guard
            $table->string('subject_type', 10);
            $table->foreignId('periodic_service_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('complex_guard_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('topic', 150);
            $table->text('body');
            $table->date('occurred_on');
            $table->string('attachment_path')->nullable();
            $table->string('attachment_name', 150)->nullable();
            // new · in_review · resolved
            $table->string('status', 10)->default('new');
            $table->string('response', 1000)->nullable();
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('handled_at')->nullable();
            $table->timestamps();
            $table->index(['complex_id', 'status']);
        });

        Schema::create('incidents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('complex_id')->constrained()->restrictOnDelete();
            $table->foreignId('reporter_id')->nullable()->constrained('users')->nullOnDelete();
            // خالی یعنی فضای مشترک
            $table->foreignId('unit_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title', 150);
            // `App\Enums\IncidentCategory`
            $table->string('category', 20);
            $table->text('description');
            $table->date('occurred_on');
            $table->string('location', 120)->nullable();
            // low · normal · high
            $table->string('severity', 10)->default('normal');
            // registered · under_review · resolved
            $table->string('status', 15)->default('registered');
            // all · units · managers — ثبت‌کننده همیشه می‌بیند
            $table->string('visibility', 10)->default('managers');
            $table->foreignId('assignee_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('admin_note', 1000)->nullable();
            $table->foreignId('expense_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
            $table->index(['complex_id', 'status']);
        });

        Schema::create('incident_units', function (Blueprint $table) {
            $table->id();
            $table->foreignId('incident_id')->constrained()->restrictOnDelete();
            $table->foreignId('unit_id')->constrained()->restrictOnDelete();
            $table->unique(['incident_id', 'unit_id']);
        });

        Schema::create('incident_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('incident_id')->constrained()->restrictOnDelete();
            $table->string('attachment_path');
            $table->string('attachment_name', 150);
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            // پنهان از نمایش؛ فایل و سابقه می‌مانند (مدیر ۲۰.۵)
            $table->timestamp('hidden_at')->nullable();
            $table->foreignId('hidden_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('operation_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('complex_id')->constrained()->restrictOnDelete();
            // service · guard · shift · incident · report
            $table->string('subject_type', 10);
            $table->unsignedBigInteger('subject_id');
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('summary', 255);
            $table->string('note', 1000)->nullable();
            $table->boolean('is_public')->default(false);
            $table->timestamps();
            $table->index(['subject_type', 'subject_id']);
        });

        $this->keepingChecks('expenses', fn () => Schema::table('expenses', function (Blueprint $table) {
            $table->foreignId('periodic_service_id')->nullable()->constrained()->nullOnDelete();
        }));

        DB::table('complex_memberships')->whereNotNull('permissions')->orderBy('id')->chunkById(500, function ($rows): void {
            foreach ($rows as $row) {
                $granted = json_decode((string) $row->permissions, true);
                if (is_array($granted) && array_diff(self::OLD_PERMISSIONS, $granted) === []) {
                    DB::table('complex_memberships')->where('id', $row->id)->update(['permissions' => json_encode([...$granted, 'operations'])]);
                }
            }
        });
    }

    public function down(): void
    {
        DB::table('complex_memberships')->whereNotNull('permissions')->orderBy('id')->chunkById(500, function ($rows): void {
            foreach ($rows as $row) {
                $granted = json_decode((string) $row->permissions, true);
                if (is_array($granted) && in_array('operations', $granted, true)) {
                    DB::table('complex_memberships')->where('id', $row->id)->update(['permissions' => json_encode(array_values(array_diff($granted, ['operations'])))]);
                }
            }
        });

        $this->keepingChecks('expenses', fn () => Schema::table('expenses', function (Blueprint $table) {
            $table->dropConstrainedForeignId('periodic_service_id');
        }));

        foreach (['operation_events', 'incident_attachments', 'incident_units', 'incidents', 'operation_reports', 'guard_shifts', 'complex_guards', 'service_notices', 'service_ratings', 'periodic_services'] as $table) {
            Schema::dropIfExists($table);
        }
    }

    /** همان نگه‌داشتِ قیدهای CHECK در بازسازیِ جدولِ SQLite (`2026_11_01_000007`) */
    private function keepingChecks(string $table, callable $change): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            $change();

            return;
        }

        $checks = $this->sqliteChecks($table);
        $change();

        foreach ($checks as $name => $condition) {
            if (! array_key_exists($name, $this->sqliteChecks($table))) {
                DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$name} CHECK ({$condition})");
            }
        }
    }

    /** @return array<string, string> */
    private function sqliteChecks(string $table): array
    {
        $sql = (string) DB::table('sqlite_master')->where('type', 'table')->where('name', $table)->value('sql');
        $checks = [];
        $offset = 0;

        while (preg_match('/CONSTRAINT\s+"?(chk_\w+)"?\s+CHECK\s*\(/i', $sql, $match, PREG_OFFSET_CAPTURE, $offset) === 1) {
            $start = $match[0][1] + strlen($match[0][0]);
            $depth = 1;
            $i = $start;
            while ($i < strlen($sql) && $depth > 0) {
                $depth += match ($sql[$i]) {
                    '(' => 1,
                    ')' => -1,
                    default => 0,
                };
                $i++;
            }
            $checks[$match[1][0]] = substr($sql, $start, $i - $start - 1);
            $offset = $i;
        }

        return $checks;
    }
};
