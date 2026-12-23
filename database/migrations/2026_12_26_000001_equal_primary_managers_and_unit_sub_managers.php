<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * چند مدیرِ اصلیِ هم‌رده، و مدیرِ فرعی روی داشبوردِ واحد (مرحلهٔ ۱۶ · فاز ۷؛ سندِ مدیر، «مدیران مجتمع»).
 *
 * - `complex_admin` از این پس یعنی مدیرِ اصلی؛ نشانِ جدا (`is_primary`) و کلیدِ «فقط یک اصلی» (`primary_key`) معنایی
 *   ندارند و می‌روند.
 * - مدیرِ فرعی مالک یا مستأجری است که `permissions` دارد. مدیرِ فرعیِ قدیمی (نقشِ مدیر، غیرِ اصلی) به نسبتِ واحدش — یا
 *   مالک — برمی‌گردد و مجوزهایش می‌ماند.
 * - «واگذاریِ مدیریتِ اصلی» با «هم‌رده کردن» و «خارج کردن» جایگزین شد؛ جدولش می‌رود (ت-۳: همه‌ی داده‌ها آزمایشی‌اند).
 *
 * @destructive ستون‌های `is_primary` و `primary_key` و جدولِ `manager_transfers` حذف می‌شوند. نقشِ `complex_admin` جای
 *              نشان را می‌گیرد، درخواستِ واگذاری فقط سی دقیقه زنده بود و نتیجه‌ی واگذاری‌های انجام‌شده در `audit_logs` می‌ماند؛
 *              `down()` هر دو را با یک مدیرِ اصلی برای هر مجتمع بازمی‌سازد.
 */
return new class extends Migration
{
    public function up(): void
    {
        $subs = DB::table('complex_memberships')->where('role', 'complex_admin')->where('is_primary', false)
            ->whereIn('status', ['active', 'suspended'])->get(['id', 'user_id', 'complex_id']);

        foreach ($subs as $sub) {
            // مجتمعی که هیچ اصلی ندارد بی مدیر نمی‌ماند
            if (! DB::table('complex_memberships')->where('complex_id', $sub->complex_id)->where('is_primary', true)->exists()) {
                DB::table('complex_memberships')->where('id', $sub->id)->update(['is_primary' => true, 'permissions' => null]);

                continue;
            }

            $role = DB::table('unit_user')->where('complex_id', $sub->complex_id)->where('user_id', $sub->user_id)
                ->where('is_current', true)->orderByRaw("relation = 'owner' desc")->value('relation') === 'tenant' ? 'tenant' : 'owner';
            DB::table('complex_memberships')->where('id', $sub->id)->update(['role' => $role]);
            DB::table('users')->where('id', $sub->user_id)->where('complex_id', $sub->complex_id)
                ->where('role', 'complex_admin')->update(['role' => $role]);
        }

        // «مجوز ندارد» یک شکل دارد: null — نه فهرستِ خالی
        DB::table('complex_memberships')->where('permissions', '[]')->update(['permissions' => null]);

        $this->keepingChecks('complex_memberships', function (): void {
            Schema::table('complex_memberships', fn (Blueprint $table) => $table->dropUnique(['primary_key']));
            Schema::table('complex_memberships', fn (Blueprint $table) => $table->dropColumn(['is_primary', 'primary_key']));
            // «مدیر می‌تواند برای هر مدیر یک توضیح و شرح وظایف دیگری بنویسد»
            Schema::table('complex_memberships', fn (Blueprint $table) => $table->text('manager_duties')->nullable()->after('permissions'));
        });

        Schema::dropIfExists('manager_transfers');
    }

    public function down(): void
    {
        $this->keepingChecks('complex_memberships', fn () => Schema::table('complex_memberships', function (Blueprint $table) {
            $table->dropColumn('manager_duties');
            $table->boolean('is_primary')->default(false)->after('role');
            $table->string('primary_key', 32)->nullable()->unique()->after('is_primary');
        }));
        // SQLite `after` ندارد: ستون‌های پس از آن دو، با داده‌شان، به جای پیشین برمی‌گردند تا جدول دقیقاً همان شود
        if (DB::getDriverName() === 'sqlite') {
            foreach (['permissions' => 'text', 'ended_name' => 'string', 'ended_phone' => 'string'] as $column => $type) {
                $this->keepingChecks('complex_memberships', function () use ($column, $type): void {
                    Schema::table('complex_memberships', fn (Blueprint $table) => $table->renameColumn($column, $column.'_old'));
                    Schema::table('complex_memberships', fn (Blueprint $table) => $table->{$type}($column)->nullable());
                    DB::table('complex_memberships')->update([$column => DB::raw($column.'_old')]);
                    Schema::table('complex_memberships', fn (Blueprint $table) => $table->dropColumn($column.'_old'));
                });
            }
        }

        $primaries = DB::table('complex_memberships')->where('role', 'complex_admin')->whereIn('status', ['active', 'suspended'])
            ->groupBy('complex_id')->selectRaw('min(id) as id, complex_id')->get();
        foreach ($primaries as $primary) {
            DB::table('complex_memberships')->where('id', $primary->id)
                ->update(['is_primary' => true, 'primary_key' => (string) $primary->complex_id]);
        }

        Schema::create('manager_transfers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('complex_id')->constrained()->restrictOnDelete();
            $table->foreignId('from_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('to_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 12)->default('pending');
            $table->string('pending_key', 32)->nullable()->unique();
            $table->timestamp('from_confirmed_at')->nullable();
            $table->timestamp('to_confirmed_at')->nullable();
            $table->string('previous_role', 12)->nullable();
            $table->timestamp('expires_at');
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->index(['complex_id', 'status']);
        });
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
