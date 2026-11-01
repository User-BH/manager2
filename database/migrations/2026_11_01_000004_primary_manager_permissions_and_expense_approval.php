<?php

use App\Enums\ManagerPermission;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * مدیرِ اصلی، مجوزِ مدیرِ فرعی، صفِ تأییدِ هزینه و انتقالِ مدیریتِ اصلی (مرحلهٔ ۱۴/۱؛ تصمیم‌های پ۴، پ۵، پ۱۱ و د-۳).
 *
 * - `primary_key` همان الگوی `active_key`: فقط روی عضویتِ مدیرِ اصلی برابرِ شناسه‌ی مجتمع است و یکتاست — دیتابیس دو
 *   مدیرِ اصلی برای یک مجتمع نمی‌پذیرد، حتی با دو درخواستِ هم‌زمان (MySQL نمایه‌ی شرطی ندارد).
 * - مجتمع‌های موجود (پ۱۱): خریدارِ تازه‌ترین اشتراک اگر هنوز مدیرِ همان مجتمع است، وگرنه قدیمی‌ترین مدیر، اصلی می‌شود؛
 *   بقیه مدیرِ فرعی با **همه‌ی** مجوزها — هیچ‌کس دسترسیِ امروزش را از دست نمی‌دهد.
 * - هزینه‌ی موجود «تأییدشده» است؛ فقط هزینه‌ی تازه‌ی مدیرِ فرعی در صف می‌رود.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->keepingChecks('complex_memberships', fn () => Schema::table('complex_memberships', function (Blueprint $table) {
            $table->boolean('is_primary')->default(false)->after('role');
            $table->string('primary_key', 32)->nullable()->unique()->after('is_primary');
            $table->json('permissions')->nullable()->after('primary_key');
        }));

        $this->keepingChecks('expenses', fn () => Schema::table('expenses', function (Blueprint $table) {
            $table->string('approval_status', 10)->default('approved')->after('amount');
            $table->foreignId('requested_by')->nullable()->after('approval_status')->constrained('users')->nullOnDelete();
            $table->foreignId('decided_by')->nullable()->after('requested_by')->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable()->after('decided_by');
            $table->string('decision_note', 255)->nullable()->after('decided_at');
            $table->index(['complex_id', 'approval_status']);
        }));

        Schema::create('manager_transfers', function (Blueprint $table) {
            $table->id();
            // سابقه است: حذفِ خامِ مجتمع ردش نمی‌کند (همان قاعده‌ی `2026_10_18_000001`)
            $table->foreignId('complex_id')->constrained()->restrictOnDelete();
            $table->foreignId('from_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('to_user_id')->nullable()->constrained('users')->nullOnDelete();
            // pending · completed · canceled · expired
            $table->string('status', 12)->default('pending');
            // یک انتقالِ باز برای هر مجتمع — همان الگوی کلیدِ یکتای تهی‌پذیر
            $table->string('pending_key', 32)->nullable()->unique();
            $table->timestamp('from_confirmed_at')->nullable();
            $table->timestamp('to_confirmed_at')->nullable();
            // سرنوشتِ مدیرِ اصلیِ قبلی، به انتخابِ اصلیِ تازه: sub_manager · resident
            $table->string('previous_role', 12)->nullable();
            $table->timestamp('expires_at');
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->index(['complex_id', 'status']);
        });

        $this->backfillPrimaries();
    }

    private function backfillPrimaries(): void
    {
        $all = json_encode(ManagerPermission::values());

        $complexIds = DB::table('complex_memberships')->where('role', 'complex_admin')
            ->whereIn('status', ['active', 'suspended'])->distinct()->pluck('complex_id');

        foreach ($complexIds as $complexId) {
            $managers = DB::table('complex_memberships')->where('complex_id', $complexId)->where('role', 'complex_admin')
                ->whereIn('status', ['active', 'suspended'])->orderBy('started_at')->orderBy('id')->get(['id', 'user_id', 'status']);

            $buyer = DB::table('subscriptions')->where('complex_id', $complexId)->whereNotNull('user_id')
                ->orderByDesc('id')->value('user_id');

            $primary = $managers->firstWhere('user_id', $buyer)
                ?? $managers->firstWhere('status', 'active')
                ?? $managers->first();

            DB::table('complex_memberships')->where('id', $primary->id)
                ->update(['is_primary' => true, 'primary_key' => (string) $complexId, 'permissions' => null]);
            DB::table('complex_memberships')->whereIn('id', $managers->pluck('id')->reject(fn ($id) => $id === $primary->id)->all())
                ->update(['permissions' => $all]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('manager_transfers');

        $this->keepingChecks('expenses', fn () => Schema::table('expenses', function (Blueprint $table) {
            $table->dropIndex(['complex_id', 'approval_status']);
            $table->dropConstrainedForeignId('requested_by');
            $table->dropConstrainedForeignId('decided_by');
            $table->dropColumn(['approval_status', 'decided_at', 'decision_note']);
        }));

        $this->keepingChecks('complex_memberships', fn () => Schema::table('complex_memberships', function (Blueprint $table) {
            $table->dropUnique(['primary_key']);
            $table->dropColumn(['is_primary', 'primary_key', 'permissions']);
        }));
    }

    /**
     * SQLite هر تغییرِ کلیدِ خارجی یا نمایه را با بازسازیِ جدول انجام می‌دهد و قیدهای CHECK ِ نام‌دار (`chk_*` ِ
     * `2026_08_26_000002`) در آن بازسازی گم می‌شوند — همان دامِ `2026_10_18_000001`. قیدها پیش از تغییر خوانده و پس از آن،
     * اگر نیستند، دوباره گذاشته می‌شوند. MySQL جدول را بازنمی‌سازد و این‌جا کاری نمی‌کند.
     */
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
