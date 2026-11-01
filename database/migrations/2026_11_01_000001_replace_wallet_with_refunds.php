<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * کیف پول برداشته شد؛ پولی که به پرداخت‌کننده بدهکاریم «بازپرداختِ معوق» است (تصمیمِ کارفرما ۲۰۲۶-۱۰-۳۱).
 *
 * پولِ قبض نزدِ مدیرِ مجتمع است (تسهیم یا کارت‌به‌کارت)، نه ساکنا. پس مازادِ یک پرداخت یا بازگشتِ کاهشِ قبض موجودیِ
 * خرج‌کردنی نیست: مدیر آن را به کارتِ پرداخت‌کننده برمی‌گرداند و «بازپرداخت شد» را با مرجعش ثبت می‌کند.
 *
 * ─── موجودیِ کیف‌های فعلی ─────────────────────────────────────────────────
 * مانده‌ی هر حساب (جمعِ دفتر) به بازپرداختِ معوقِ همان مجتمع‌هایی تبدیل می‌شود که اعتبارش از آن‌ها آمده: خالصِ مثبتِ
 * هر (حساب، مجتمع)، به ترتیب و حداکثر تا مانده‌ی کلِ حساب (اعتبارِ مجتمعِ الف که در مجتمعِ ب خرج شده دوباره بدهی نمی‌شود).
 * دفترِ `wallet_transactions` تاریخچه‌ی مالی است و دست نمی‌خورد.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('refunds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('complex_id')->constrained()->cascadeOnDelete();
            $table->foreignId('unit_id')->nullable()->constrained()->nullOnDelete();
            // طلبکار: پرداخت‌کننده، نه ساکنِ امروزِ واحد
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('bill_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('payment_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('amount', 16, 2);
            $table->string('reason', 20);
            $table->string('status', 10)->default('pending');
            $table->string('note', 255)->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->foreignId('paid_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('paid_reference', 100)->nullable();
            $table->timestamps();

            $table->index(['complex_id', 'status']);
            $table->index(['user_id', 'status']);
            $table->index('bill_id');
        });

        $this->convertWalletBalances();
    }

    public function down(): void
    {
        Schema::dropIfExists('refunds');
    }

    private function convertWalletBalances(): void
    {
        $rows = DB::table('wallet_transactions')
            ->groupBy('user_id', 'complex_id')
            ->select('user_id', 'complex_id')
            ->selectRaw("SUM(CASE WHEN direction = 'credit' THEN amount ELSE -amount END) as net")
            ->selectRaw('MAX(unit_id) as unit_id')
            ->get()
            ->groupBy('user_id');

        $now = now();

        foreach ($rows as $userId => $pockets) {
            $left = round((float) $pockets->sum('net'), 2);

            foreach ($pockets->sortByDesc('net') as $pocket) {
                $owed = round(min($left, (float) $pocket->net), 2);
                if ($owed <= 0) {
                    break;
                }

                DB::table('refunds')->insert([
                    'complex_id' => $pocket->complex_id,
                    'unit_id' => $pocket->unit_id,
                    'user_id' => $userId,
                    'amount' => $owed,
                    'reason' => 'wallet',
                    'status' => 'pending',
                    'note' => 'مانده‌ی کیفِ پول هنگامِ برداشتنِ کیف',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $left = round($left - $owed, 2);
            }
        }
    }
};
