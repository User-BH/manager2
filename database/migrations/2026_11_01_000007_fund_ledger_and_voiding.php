<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * صندوقِ ساختمان و ابطالِ هزینه و درآمد (۱۴/۳؛ سندِ مدیر ۱۳، ۱۴ و ۱۵).
 *
 * - `fund_entries`: فقط آنچه منبعِ دیگری ندارد — مانده‌ی افتتاحیه، برداشت (با تأیید)، اصلاحِ دستی و برگشت. ورودی و
 *   خروجیِ عادی (پرداخت، درآمد، هزینه، بازپرداخت) از جدول‌های خودشان خوانده می‌شوند و این‌جا تکرار نمی‌شوند، تا هیچ مبلغی
 *   دو بار شمرده نشود (۱۵.۴). ردیف پاک یا ویرایش نمی‌شود؛ اشتباه با «برگشت» اصلاح می‌شود (۱۳.۵).
 *   `opening_key` یکتا: یک مانده‌ی افتتاحیه برای هر مجتمع. `reverses_id` یکتا: هر ردیف حداکثر یک بار برمی‌گردد.
 * - هزینه و درآمد: ابطال با دلیل، ابطال‌کننده و زمان به‌جای حذف (۱۵.۲)؛ نوعِ درآمد (۱۵.۱).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fund_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('complex_id')->constrained()->restrictOnDelete();
            // opening · withdrawal · adjustment · reversal
            $table->string('kind', 12);
            // in · out
            $table->string('direction', 3);
            $table->decimal('amount', 16, 2);
            $table->date('occurred_on');
            $table->string('reason', 255);
            $table->string('reference', 100)->nullable();
            // posted · pending · rejected
            $table->string('status', 10)->default('posted');
            $table->string('opening_key', 32)->nullable()->unique();
            $table->foreignId('reverses_id')->nullable()->unique()->constrained('fund_entries')->restrictOnDelete();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 255)->nullable();
            $table->timestamps();
            $table->index(['complex_id', 'status', 'occurred_on']);
        });

        foreach (['expenses', 'incomes'] as $name) {
            $this->keepingChecks($name, fn () => Schema::table($name, function (Blueprint $table) use ($name) {
                if ($name === 'incomes') {
                    $table->string('income_type', 20)->default('other')->after('title');
                }
                $table->timestamp('voided_at')->nullable();
                $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
                $table->string('void_reason', 255)->nullable();
            }));
        }
    }

    public function down(): void
    {
        foreach (['expenses', 'incomes'] as $name) {
            $this->keepingChecks($name, fn () => Schema::table($name, function (Blueprint $table) use ($name) {
                $table->dropConstrainedForeignId('voided_by');
                $table->dropColumn(['voided_at', 'void_reason']);
                if ($name === 'incomes') {
                    $table->dropColumn('income_type');
                }
            }));
        }

        Schema::dropIfExists('fund_entries');
    }

    /** همان نگه‌داشتِ قیدهای CHECK ِ `2026_11_01_000004` در بازسازیِ جدولِ SQLite */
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
