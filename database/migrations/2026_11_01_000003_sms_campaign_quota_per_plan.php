<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * سهمیه‌ی پیامکِ یادآوری به سطحِ پلن (تصمیمِ د-۲، ۱۴/۱): پایه ۱، حرفه‌ای ۳ و پیشرفته بی‌سقفِ ماهانه.
 *
 * یکتاییِ (مجتمع، دوره) خودِ سهمیه‌ی «ماهی یک بار» بود. حالا شماره‌ی ارسال در همان دوره (`sequence`) بخشی از کلید است:
 * سهمیه‌ی n یعنی شماره‌های ۱ تا n، و دو کلیکِ هم‌زمان هر دو شماره‌ی بعدی را می‌خواهند و دیتابیس دومی را رد می‌کند —
 * همان تضمینِ پیشین، نه شمارشِ برنامه‌ای. کلیدِ تازه پیش از برداشتنِ قبلی ساخته می‌شود تا کلیدِ خارجیِ `complex_id` در
 * MySQL هیچ لحظه بی نمایه نماند.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->keepingChecks('sms_campaigns', fn () => Schema::table('sms_campaigns', function (Blueprint $table) {
            $table->unsignedSmallInteger('sequence')->default(1)->after('period');
        }));

        $this->keepingChecks('sms_campaigns', fn () => Schema::table('sms_campaigns', function (Blueprint $table) {
            $table->unique(['complex_id', 'period', 'sequence']);
        }));

        $this->keepingChecks('sms_campaigns', fn () => Schema::table('sms_campaigns', function (Blueprint $table) {
            $table->dropUnique(['complex_id', 'period']);
        }));
    }

    public function down(): void
    {
        $this->keepingChecks('sms_campaigns', fn () => Schema::table('sms_campaigns', function (Blueprint $table) {
            $table->unique(['complex_id', 'period']);
        }));

        $this->keepingChecks('sms_campaigns', fn () => Schema::table('sms_campaigns', function (Blueprint $table) {
            $table->dropUnique(['complex_id', 'period', 'sequence']);
            $table->dropColumn('sequence');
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
