<?php

use App\Support\Jalali;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * قبض در ۱۴/۲ (سندِ مدیر ۱۱.۸، ۱۱.۱۰ و ۱۱.۱۱).
 *
 * - مسئولِ پرداختِ **تاریخی**: `owner_payer_id` (سهمِ مالکانه) و `tenant_payer_id` (سهمِ مستأجرانه، اگر واحد هنگامِ صدور
 *   مستأجر داشت) روی خودِ قبض. تغییرِ مالک یا مستأجر بدهیِ گذشته را جابه‌جا نمی‌کند. قبض‌های موجود از دوره‌های سکونتی
 *   پر می‌شوند که دوره‌ی همان قبض را می‌پوشانند (بیشترین سهمِ مالکیت).
 * - ابطال: زمان، ابطال‌کننده، دلیل و مبلغِ پیش از ابطال (`void_total`)؛ `total_amount` صفر می‌شود تا هیچ جمعِ بدهی‌ای
 *   (SQL یا مدل) آن را نشمارد.
 * - پیوستِ خصوصی: فایل در دیسکِ خصوصی، فقط از مسیرِ مجاز.
 * - تاریخچه‌ی تغییرات (`bill_events`): صدور، تغییرِ مبلغ در صدورِ دوباره، پیوست، ابطال — نه بازنویسیِ بی‌ردپا.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->keepingChecks('bills', fn () => Schema::table('bills', function (Blueprint $table) {
            $table->foreignId('owner_payer_id')->nullable()->after('unit_id')->constrained('users')->nullOnDelete();
            $table->foreignId('tenant_payer_id')->nullable()->after('owner_payer_id')->constrained('users')->nullOnDelete();
            $table->timestamp('voided_at')->nullable()->after('paid_at');
            $table->foreignId('voided_by')->nullable()->after('voided_at')->constrained('users')->nullOnDelete();
            $table->string('void_reason', 255)->nullable()->after('voided_by');
            $table->decimal('void_total', 16, 2)->nullable()->after('void_reason');
            $table->string('attachment_path', 255)->nullable()->after('breakdown');
            $table->string('attachment_name', 150)->nullable()->after('attachment_path');
        }));

        Schema::create('bill_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('complex_id')->constrained()->restrictOnDelete();
            $table->foreignId('bill_id')->constrained()->restrictOnDelete();
            // issued · reissued · attached · voided
            $table->string('type', 12);
            $table->decimal('old_total', 16, 2)->nullable();
            $table->decimal('new_total', 16, 2)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('note', 255)->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index(['bill_id', 'id']);
        });

        $this->backfillPayers();
    }

    private function backfillPayers(): void
    {
        $tenures = DB::table('unit_user')->orderByDesc('share_percent')->orderBy('id')
            ->get(['unit_id', 'user_id', 'relation', 'start_date', 'end_date'])->groupBy('unit_id');

        DB::table('bills')->orderBy('id')->select(['id', 'unit_id', 'period'])->chunkById(500, function ($bills) use ($tenures): void {
            foreach ($bills as $bill) {
                $covering = ($tenures[$bill->unit_id] ?? collect())->filter(fn ($t) => ($t->start_date === null || Jalali::period($t->start_date) <= $bill->period)
                    && ($t->end_date === null || Jalali::period($t->end_date) >= $bill->period));

                DB::table('bills')->where('id', $bill->id)->update([
                    'owner_payer_id' => $covering->firstWhere('relation', 'owner')?->user_id,
                    'tenant_payer_id' => $covering->firstWhere('relation', 'tenant')?->user_id,
                ]);
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bill_events');

        $this->keepingChecks('bills', fn () => Schema::table('bills', function (Blueprint $table) {
            $table->dropConstrainedForeignId('owner_payer_id');
            $table->dropConstrainedForeignId('tenant_payer_id');
            $table->dropConstrainedForeignId('voided_by');
            $table->dropColumn(['voided_at', 'void_reason', 'void_total', 'attachment_path', 'attachment_name']);
        }));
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
