<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * «جزئیات ۷»، بندهای ۴، ۵ و ۸: اعلانِ هر داشبورد فقط مالِ همان داشبورد.
 *
 * - اعلانِ شخصی: دعوت، درخواستِ رسیده با شماره‌ی خودِ شخص و حذفِ مجتمع مالِ «داشبورد اولیه» است (`complexId` صفر) و پاسخِ تیکت مالِ
 *   داشبوردی که تیکت از آن ثبت شده.
 * - اطلاعیه‌ی پلتفرم: خواندن و حذفِ نمایشی برای هر داشبورد جداست؛ مدیرِ دو مجتمع آن را در هر دو داشبورد می‌گیرد.
 * - مرکزِ اعلانِ سوپر ادمین: رویدادِ آزمایشی از واقعی جدا می‌شود و اعلانِ شخصیِ یک مدیر (پاسخِ تیکت، سلامتِ سامانه) هم همان‌جا می‌آید.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('platform_events', function (Blueprint $table) {
            $table->boolean('is_demo')->default(false);
            // خالی یعنی برای همه‌ی مدیرانِ سامانه
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->index(['is_demo', 'occurred_at']);
        });

        Schema::table('platform_announcements', function (Blueprint $table) {
            $table->boolean('is_demo')->default(false);
            // نوعِ دلخواه وقتی `kind` «سایر» است
            $table->string('kind_label', 60)->nullable();
        });

        Schema::table('platform_announcement_reads', function (Blueprint $table) {
            // صفر یعنی داشبوردِ اولیه
            $table->unsignedBigInteger('complex_id')->default(0);
            $table->unique(['platform_announcement_id', 'user_id', 'complex_id'], 'platform_reads_announcement_user_complex_unique');
        });
        // پس از یکتای تازه: کلیدِ خارجیِ MySQL بی ایندکس نمی‌ماند
        Schema::table('platform_announcement_reads', fn (Blueprint $table) => $table->dropUnique('platform_reads_announcement_user_unique'));

        // آنچه پیش‌تر خوانده شده در داشبوردهای امروزِ همان حساب هم خوانده می‌ماند
        DB::table('platform_announcement_reads')->insertUsing(
            ['platform_announcement_id', 'user_id', 'complex_id', 'read_at', 'hidden_at'],
            DB::table('platform_announcement_reads as r')->join('complex_memberships as cm', 'cm.user_id', '=', 'r.user_id')
                ->where('r.complex_id', 0)->where('cm.status', 'active')
                ->select(['r.platform_announcement_id', 'r.user_id', 'cm.complex_id', 'r.read_at', 'r.hidden_at'])->distinct(),
        );

        $this->markDemoEvents();
        $this->scopePersonalNotifications();
    }

    public function down(): void
    {
        DB::table('platform_announcement_reads')->where('complex_id', '!=', 0)->delete();
        Schema::table('platform_announcement_reads', fn (Blueprint $table) => $table->unique(['platform_announcement_id', 'user_id'], 'platform_reads_announcement_user_unique'));
        Schema::table('platform_announcement_reads', function (Blueprint $table) {
            $table->dropUnique('platform_reads_announcement_user_complex_unique');
            $table->dropColumn('complex_id');
        });
        Schema::table('platform_announcements', fn (Blueprint $table) => $table->dropColumn(['is_demo', 'kind_label']));
        Schema::table('platform_events', function (Blueprint $table) {
            $table->dropIndex(['is_demo', 'occurred_at']);
            $table->dropConstrainedForeignId('user_id');
            $table->dropColumn('is_demo');
        });
    }

    private function markDemoEvents(): void
    {
        $users = DB::table('users')->where('is_demo', true)->select('id');
        $complexes = DB::table('complexes')->where('is_demo', true)->select('id');
        foreach ([
            'ticket' => DB::table('support_tickets')->whereIn('user_id', $users)->select('id'),
            'feedback' => DB::table('feedback')->whereIn('user_id', $users)->select('id'),
            'subscription' => DB::table('subscriptions')->whereIn('complex_id', $complexes)->select('id'),
        ] as $type => $ids) {
            DB::table('platform_events')->where('subject_type', $type)->whereIn('subject_id', $ids)->update(['is_demo' => true]);
        }

        // مجتمع و کاربرِ آزمایشیِ Preview پیش‌تر رویداد نمی‌ساختند؛ روی Production چیزی نیست
        foreach (DB::table('complexes')->where('is_demo', true)->get(['id', 'name', 'created_at']) as $complex) {
            $this->demoEvent('complex.created', 'مجتمع جدید: '.$complex->name, '/system/complexes/', 'complex', $complex);
        }
        foreach (DB::table('users')->where('is_demo', true)->where('role', '!=', 'super_admin')->get(['id', 'name', 'created_at']) as $user) {
            $this->demoEvent('user.registered', 'ثبت‌نام کاربر جدید: '.$user->name, '/system/members/', 'user', $user);
        }
    }

    private function demoEvent(string $type, string $title, string $url, string $subject, stdClass $row): void
    {
        DB::table('platform_events')->insertOrIgnore([
            'type' => $type, 'severity' => 'info', 'title' => mb_substr($title, 0, 200), 'url' => $url.$row->id, 'subject_type' => $subject, 'subject_id' => $row->id,
            'dedupe_key' => $type.':'.$row->id, 'occurred_at' => $row->created_at ?? now(), 'is_demo' => true,
        ]);
    }

    private function scopePersonalNotifications(): void
    {
        DB::table('notifications')->orderBy('id')->chunkById(500, function ($rows): void {
            $tickets = [];
            foreach ($rows as $row) {
                $data = json_decode((string) $row->data, true);
                if (is_array($data) && isset($data['ticketId'])) {
                    $tickets[] = (int) $data['ticketId'];
                }
            }
            $complexes = DB::table('support_tickets')->whereIn('id', array_unique($tickets))->pluck('complex_id', 'id');

            foreach ($rows as $row) {
                $data = json_decode((string) $row->data, true);
                if (! is_array($data) || isset($data['complexId'])) {
                    continue;
                }
                $complex = match (true) {
                    isset($data['ticketId']) => (int) ($complexes[(int) $data['ticketId']] ?? 0),
                    isset($data['receivedRequestId']), isset($data['invitationId']), ($data['type'] ?? null) === 'complex.closed' => 0,
                    default => null,
                };
                if ($complex !== null) {
                    DB::table('notifications')->where('id', $row->id)->update(['data' => json_encode([...$data, 'complexId' => $complex], JSON_UNESCAPED_UNICODE)]);
                }
            }
        }, 'id');
    }
};
