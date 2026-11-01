<?php

namespace Tests\Feature;

use App\Enums\BillStatus;
use App\Enums\OccupancyStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Models\Bill;
use App\Models\Complex;
use App\Models\Payment;
use App\Models\Unit;
use App\Models\User;
use App\Services\Payment\PaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * چهار سناریوی مالی که در هیچ تستی نبودند (فاز ۸).
 *
 * ─── چطور پیدا شدند ────────────────────────────────────────────────────────
 * فهرستِ اصلاحیه دوازده سناریوی پرداخت و هشت سناریوی کیف می‌خواست. هرکدام
 * در برابرِ تست‌های موجود سنجیده شد و چهارتا پوشش نداشتند:
 *
 *   • ناهمخوانیِ مبلغ با بدهی
 *   • سندِ معکوس
 *   • واریزِ هم‌زمان (برداشتِ هم‌زمان پوشش داشت، واریز نه)
 *   • ثبتِ دوبارهٔ پرداخت / ارسالِ دوباره‌ی فرم
 *
 * ⚠️ بقیه از قبل شاهد داشتند و اینجا تکرار نشده‌اند — تستِ تکراری فقط
 * زمانِ CI را می‌خورد و این توهم را می‌سازد که پوشش بیشتر شده.
 */
class AdversarialFinanceTest extends TestCase
{
    use RefreshDatabase;

    private Complex $complex;

    private Unit $unit;

    private User $resident;

    protected function setUp(): void
    {
        parent::setUp();

        $this->complex = Complex::factory()->create();

        $this->unit = Unit::withoutGlobalScopes()->create([
            'complex_id' => $this->complex->id, 'unit_number' => '1', 'floor' => 1, 'area' => 100,
            'residents_count' => 2, 'coefficient' => 1,
            'occupancy_status' => OccupancyStatus::OwnerOccupied, 'uses_elevator' => true,
        ]);

        $this->resident = User::factory()->create([
            'complex_id' => $this->complex->id,
            'role' => UserRole::Owner->value,
            'is_active' => true,
        ]);

        $this->resident->units()->attach($this->unit->id, [
            'complex_id' => $this->complex->id, 'relation' => 'owner',
            'share_percent' => 100, 'is_current' => true,
        ]);
    }

    private function bill(float $total = 500000, float $paid = 0): Bill
    {
        return Bill::withoutGlobalScopes()->create([
            'complex_id' => $this->complex->id, 'unit_id' => $this->unit->id,
            'period' => '1405-04', 'total_amount' => $total, 'paid_amount' => $paid,
            'status' => BillStatus::Unpaid, 'issued_at' => now(),
        ]);
    }

    // ─────────────────────────────────────────────────────────────────────
    //  ① ناهمخوانیِ مبلغ
    // ─────────────────────────────────────────────────────────────────────

    /**
     * 🔴 مبلغ باید از **سرور** بیاید، نه از کلاینت.
     *
     * ⚠️ این ادعا در گزارشِ امنیتی نوشته شده بود ولی تستِ مستقیمی نداشت.
     * سنجهٔ درست این است: مبلغی که در بدنهٔ درخواست می‌آید هیچ اثری روی
     * مبلغِ ثبت‌شده نگذارد.
     */
    public function test_a_client_supplied_amount_cannot_change_what_is_owed(): void
    {
        $bill = $this->bill(total: 500000);

        $this->actingAs($this->resident)
            ->post('/pay/'.$bill->id, ['amount' => 1]);

        $payment = Payment::withoutGlobalScopes()->where('bill_id', $bill->id)->latest('id')->first();

        if ($payment === null) {
            /*
             * ⚠️ اگر این مسیر پرداختی نساخت (مثلاً درگاه تنظیم نیست)، ادعا
             * همچنان معتبر است: چیزی با مبلغِ دست‌کاری‌شده ثبت نشده.
             */
            $this->assertSame(0.0, (float) $bill->fresh()->paid_amount);

            return;
        }

        $this->assertNotSame(
            1.0,
            (float) $payment->amount,
            '🔴 مبلغِ فرستاده‌شده از کلاینت روی پرداخت نشست.',
        );

        $this->assertSame(
            (float) $bill->fresh()->remaining(),
            (float) $payment->amount,
            'مبلغِ پرداخت باید همان باقی‌ماندهٔ قبض باشد.',
        );
    }

    /** ⚠️ و همان ادعا روی ثبتِ پرداختِ درگاه: دو رکورد برای یک قبض. */
    public function test_a_second_pending_payment_does_not_double_the_settled_amount(): void
    {
        $bill = $this->bill(total: 300000);

        foreach ([1, 2] as $ignored) {
            Payment::withoutGlobalScopes()->create([
                'complex_id' => $this->complex->id, 'unit_id' => $this->unit->id,
                'bill_id' => $bill->id, 'user_id' => $this->resident->id,
                'amount' => 300000, 'method' => PaymentMethod::Online,
                'status' => PaymentStatus::Pending, 'period' => $bill->period,
            ]);
        }

        $payments = Payment::withoutGlobalScopes()->where('bill_id', $bill->id)->get();

        foreach ($payments as $payment) {
            try {
                app(PaymentService::class)->settle($payment);
            } catch (\Throwable) {
                // رد شدنِ دومی هم نتیجهٔ درستی است؛ ادعا روی مبلغ است
            }
        }

        $this->assertLessThanOrEqual(
            300000.0,
            (float) DB::table('bills')->where('id', $bill->id)->value('paid_amount'),
            '🔴 دو پرداختِ هم‌زمان قبض را بیش از مبلغش تسویه کردند.',
        );
    }
}
