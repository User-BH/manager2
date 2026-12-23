<?php

use App\Support\Jalali;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * قبضِ صادرشده (مرحلهٔ ۱۶ · فاز ۸؛ سندِ «مدیر»، مالی ۱).
 *
 * تا امروز هر واحد در هر ماه **یک** قبض داشت که از «قوانینِ شارژ» و هزینه‌ها ساخته می‌شد. سند چیزِ دیگری می‌خواهد:
 * مدیر خودش قبض صادر می‌کند (آب، برق، شارژ، …) با مبلغِ کل، روشِ تقسیم، مهلت و جریمه، و در یک ماه چند قبض هست.
 *
 *   • `bill_batches` همان قبضی است که مدیر صادر کرد؛ هر ردیفِ `bills` سهمِ یک واحد از آن است.
 *   • یکتاییِ «یک قبض در ماه برای هر واحد» برداشته می‌شود.
 *   • `payments.target_bill_ids`: یک پرداختِ اینترنتی برای چند قبض.
 *   • قبض‌های موجود زیرِ یک قبضِ «شارژ» ِ همان ماه می‌روند و سندشان به `bill_files` منتقل می‌شود.
 *
 * @destructive ستون‌های `bills.attachment_path/name` پس از انتقالِ مقدارشان به `bill_files` حذف می‌شوند
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bill_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('complex_id')->constrained()->restrictOnDelete();
            // bill · rent
            $table->string('kind', 8)->default('bill');
            $table->string('type', 24);
            // نامِ «سایر» و شرحِ آزاد
            $table->string('title', 100)->nullable();
            $table->text('description')->nullable();
            $table->string('period', 7);
            $table->decimal('total_amount', 16, 2);
            $table->string('split_method', 12);
            // ضریب‌ها یا سهم‌های دلخواه — برای بازبینیِ محاسبه و پرکردنِ فرمِ ویرایش
            $table->json('split_config')->nullable();
            $table->boolean('all_units')->default(true);
            $table->string('payer', 8);
            $table->date('due_date');
            $table->string('penalty_type', 16)->nullable();
            $table->decimal('penalty_value', 16, 2)->default(0);
            $table->timestamp('issued_at');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('void_reason', 255)->nullable();
            $table->timestamps();
            $table->index(['complex_id', 'kind', 'period']);
        });

        Schema::create('bill_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('complex_id')->constrained()->restrictOnDelete();
            $table->foreignId('batch_id')->constrained('bill_batches')->restrictOnDelete();
            $table->string('path', 255);
            $table->string('name', 150);
            $table->timestamp('created_at')->nullable();
        });

        $this->keepingChecks('bills', fn () => Schema::table('bills', function (Blueprint $table) {
            $table->foreignId('batch_id')->nullable()->after('unit_id')->constrained('bill_batches')->restrictOnDelete();
            $table->string('payer', 8)->nullable()->after('tenant_payer_id');
            $table->date('penalty_applied_on')->nullable()->after('due_date');
        }));

        // ⚠️ اول نمایه‌ی تازه، بعد برداشتنِ یکتایی: MySQL کلیدِ خارجیِ `unit_id` را با همین نمایه نگه می‌دارد
        Schema::table('bills', fn (Blueprint $table) => $table->index(['unit_id', 'period'], 'bills_unit_period_index'));
        Schema::table('bills', fn (Blueprint $table) => $table->dropUnique(['unit_id', 'period']));

        Schema::table('payments', function (Blueprint $table) {
            $table->json('target_bill_ids')->nullable()->after('bill_id');
        });

        $this->groupExistingBills();

        $this->keepingChecks('bills', fn () => Schema::table('bills', function (Blueprint $table) {
            $table->dropColumn(['attachment_path', 'attachment_name']);
        }));
    }

    /** قبض‌های یک ماهِ هر مجتمع زیرِ یک قبضِ «شارژ» */
    private function groupExistingBills(): void
    {
        $groups = DB::table('bills')->groupBy('complex_id', 'period')
            ->selectRaw('complex_id, period, SUM(total_amount) as total, MIN(due_date) as due, MIN(issued_at) as issued')->get();

        foreach ($groups as $group) {
            $now = now();
            $batchId = DB::table('bill_batches')->insertGetId([
                'complex_id' => $group->complex_id, 'kind' => 'bill', 'type' => 'charge', 'period' => $group->period,
                'total_amount' => $group->total, 'split_method' => 'custom', 'all_units' => true, 'payer' => 'tenant',
                'due_date' => $group->due ?? Jalali::dueDate($group->period, 10)->toDateString(),
                'issued_at' => $group->issued ?? $now, 'created_at' => $now, 'updated_at' => $now,
            ]);

            $bills = fn () => DB::table('bills')->where('complex_id', $group->complex_id)->where('period', $group->period);
            $bills()->update(['batch_id' => $batchId]);
            foreach ($bills()->whereNotNull('attachment_path')->get(['attachment_path', 'attachment_name']) as $file) {
                DB::table('bill_files')->insert([
                    'complex_id' => $group->complex_id, 'batch_id' => $batchId, 'path' => $file->attachment_path,
                    'name' => $file->attachment_name ?? 'سندِ قبض', 'created_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('payments', fn (Blueprint $table) => $table->dropColumn('target_bill_ids'));

        Schema::table('bills', fn (Blueprint $table) => $table->unique(['unit_id', 'period']));
        Schema::table('bills', fn (Blueprint $table) => $table->dropIndex('bills_unit_period_index'));

        $this->keepingChecks('bills', fn () => Schema::table('bills', function (Blueprint $table) {
            $table->dropConstrainedForeignId('batch_id');
            $table->dropColumn(['payer', 'penalty_applied_on']);
        }));
        Schema::table('bills', function (Blueprint $table) {
            $table->string('attachment_path', 255)->nullable()->after('breakdown');
            $table->string('attachment_name', 150)->nullable()->after('attachment_path');
        });

        Schema::dropIfExists('bill_files');
        Schema::dropIfExists('bill_batches');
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
