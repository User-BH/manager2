<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * اسنادِ مجتمع (۱۴/۷؛ سندِ مدیر ۲۱ و ۲۲، سندِ واحد ۷۸–۸۸): صورت‌جلسات و قراردادها.
 *
 * - متنِ صورت‌جلسه در نسخه است، نه در ردیفِ اصلی. پس از انتشار، هر ویرایش نسخه‌ی تازه می‌سازد و تأییدِ نسخه‌ی قبلی به همان نسخه
 *   چسبیده می‌ماند (مدیر ۲۱.۳).
 * - تأیید «تأییدِ داخلی با کدِ پیامکی» است، نه امضای الکترونیکیِ قانونی (تصمیمِ د-۷). نامِ تأییدکننده در ردیف می‌ماند.
 * - طرفِ قرارداد عکسِ لحظه‌ی ثبت است؛ تغییرِ مالک یا مستأجر آن را عوض نمی‌کند (مدیر ۲۲.۴).
 * - `contracts.is_private` قراردادِ خصوصیِ مالک و مستأجر است: فقط طرفین، حتی مدیر نه (واحد ۸۶).
 * - `contract_notices` یکتاست: اجرای دوباره‌ی کارِ روزانه اعلانِ تکراری نمی‌سازد (مدیر ۲۲.۳).
 * - مجوزِ تازه‌ی `documents`: مدیرِ فرعی‌ای که همه‌ی مجوزهای قبلی را داشت آن را هم می‌گیرد.
 */
return new class extends Migration
{
    private const OLD_PERMISSIONS = ['residents_view', 'residents_manage', 'invitations', 'bills', 'payments', 'reports', 'expenses', 'sms', 'announcements', 'messenger', 'service_requests', 'operations'];

    public function up(): void
    {
        Schema::create('meeting_minutes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('complex_id')->constrained()->restrictOnDelete();
            $table->string('title', 150);
            $table->date('held_on');
            // draft · published · archived
            $table->string('status', 10)->default('draft');
            // managers · units · all — تأییدکننده همیشه می‌بیند
            $table->string('visibility', 10)->default('managers');
            $table->foreignId('message_poll_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('current_version')->default(1);
            $table->timestamp('published_at')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['complex_id', 'status']);
        });

        Schema::create('meeting_minute_units', function (Blueprint $table) {
            $table->id();
            $table->foreignId('meeting_minute_id')->constrained()->restrictOnDelete();
            $table->foreignId('unit_id')->constrained()->restrictOnDelete();
            $table->unique(['meeting_minute_id', 'unit_id']);
        });

        Schema::create('meeting_minute_signers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('meeting_minute_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 120);
            $table->timestamps();
            $table->unique(['meeting_minute_id', 'user_id']);
        });

        Schema::create('meeting_minute_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('meeting_minute_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('number');
            $table->string('title', 150);
            $table->date('held_on');
            $table->string('location', 150)->nullable();
            $table->text('attendees')->nullable();
            $table->text('agenda')->nullable();
            $table->text('summary')->nullable();
            $table->text('body');
            $table->text('decisions')->nullable();
            $table->string('change_note', 500)->nullable();
            $table->string('file_path')->nullable();
            $table->string('file_name', 150)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['meeting_minute_id', 'number']);
        });

        Schema::create('meeting_minute_confirmations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('meeting_minute_version_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 120);
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('confirmed_at');
            $table->timestamps();
            // نامِ پیش‌فرض ۶۹ نویسه است و MySQL تا ۶۴ می‌پذیرد
            $table->unique(['meeting_minute_version_id', 'user_id'], 'minute_confirmations_version_user_unique');
        });

        Schema::create('contracts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('complex_id')->constrained()->restrictOnDelete();
            $table->foreignId('unit_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title', 150);
            // `App\Enums\ContractCategory`
            $table->string('category', 20);
            $table->string('counterparty', 255)->nullable();
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->decimal('amount', 14, 2)->nullable();
            $table->string('payment_period', 120)->nullable();
            $table->string('escalation_terms', 1000)->nullable();
            $table->string('renewal_terms', 1000)->nullable();
            // هشدار این تعداد روز پیش از پایان؛ خالی یعنی فقط هشدارِ هفت‌روزه
            $table->unsignedSmallInteger('alert_days')->nullable();
            $table->string('admin_note', 1000)->nullable();
            // active · ended · cancelled
            $table->string('status', 10)->default('active');
            // restricted · summary · full
            $table->string('visibility', 10)->default('restricted');
            $table->boolean('is_private')->default(false);
            $table->unsignedInteger('current_version')->default(1);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['complex_id', 'status']);
            $table->index(['status', 'ends_on']);
        });

        Schema::create('contract_parties', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contract_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            // عکسِ لحظه‌ی ثبت
            $table->string('name', 120);
            $table->string('relation_label', 40)->nullable();
            $table->timestamps();
            $table->unique(['contract_id', 'user_id']);
        });

        Schema::create('contract_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contract_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('number');
            $table->string('file_path')->nullable();
            $table->string('file_name', 150)->nullable();
            $table->string('change_note', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['contract_id', 'number']);
        });

        Schema::create('contract_notices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contract_id')->constrained()->restrictOnDelete();
            $table->date('ends_on');
            $table->unsignedSmallInteger('days_before');
            $table->timestamps();
            $table->unique(['contract_id', 'ends_on', 'days_before']);
        });

        Schema::create('document_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('complex_id')->constrained()->restrictOnDelete();
            // minute · contract
            $table->string('subject_type', 10);
            $table->unsignedBigInteger('subject_id');
            $table->string('attachment_path');
            $table->string('attachment_name', 150);
            // پیوستِ محدود: فقط مدیر و طرفین، نه هر بیننده‌ی سند (واحد ۸۳)
            $table->boolean('is_restricted')->default(false);
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            // پنهان از نمایش؛ فایل و سابقه می‌مانند (واحد ۸۸)
            $table->timestamp('hidden_at')->nullable();
            $table->foreignId('hidden_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['subject_type', 'subject_id']);
        });

        DB::table('complex_memberships')->whereNotNull('permissions')->orderBy('id')->chunkById(500, function ($rows): void {
            foreach ($rows as $row) {
                $granted = json_decode((string) $row->permissions, true);
                if (is_array($granted) && array_diff(self::OLD_PERMISSIONS, $granted) === []) {
                    DB::table('complex_memberships')->where('id', $row->id)->update(['permissions' => json_encode([...$granted, 'documents'])]);
                }
            }
        });
    }

    public function down(): void
    {
        DB::table('complex_memberships')->whereNotNull('permissions')->orderBy('id')->chunkById(500, function ($rows): void {
            foreach ($rows as $row) {
                $granted = json_decode((string) $row->permissions, true);
                if (is_array($granted) && in_array('documents', $granted, true)) {
                    DB::table('complex_memberships')->where('id', $row->id)->update(['permissions' => json_encode(array_values(array_diff($granted, ['documents'])))]);
                }
            }
        });

        foreach (['document_attachments', 'contract_notices', 'contract_versions', 'contract_parties', 'contracts', 'meeting_minute_confirmations', 'meeting_minute_versions', 'meeting_minute_signers', 'meeting_minute_units', 'meeting_minutes'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
