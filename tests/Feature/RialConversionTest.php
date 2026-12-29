<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Bill;
use App\Models\Complex;
use App\Models\Expense;
use App\Models\Unit;
use App\Models\User;
use App\Notifications\BillChangedNotification;
use App\Services\Charge\BillIssuer;
use App\Services\Finance\RialConversion;
use App\Services\Sms\ChargeReminderCampaign;
use App\Support\Jalali;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** همه‌ی مبلغ‌ها ریال («جزئیات ۳»، بندِ ۹) */
class RialConversionTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_toman_complex_becomes_rial_once_with_every_amount_and_its_history(): void
    {
        [$complex, $manager, $resident] = $this->complexWithBill();
        $expense = Expense::factory()->create(['complex_id' => $complex->id, 'amount' => 70000, 'title' => 'نظافت']);
        DB::table('expenses')->where('id', $expense->id)->update(['revisions' => json_encode([['at' => 'x', 'by' => null, 'text' => 'نام: الف ← ب؛ مبلغ: ۵۰,۰۰۰ ← ۷۰,۰۰۰']], JSON_UNESCAPED_UNICODE)]);
        $bill = Bill::sole();
        DB::table('notifications')->insert(['id' => '11111111-1111-1111-1111-111111111111', 'type' => BillChangedNotification::class, 'notifiable_type' => User::class, 'notifiable_id' => $resident->id,
            'data' => json_encode(['complexId' => $complex->id, 'body' => 'سهم شما ۳۰۰,۰۰۰ است؛ مهلت پرداخت امروز.']), 'created_at' => now()]);

        $this->assertSame(1, app(RialConversion::class)->run());
        // اجرای دوباره هیچ عددی را دو بار عوض نمی‌کند
        $this->assertSame(0, app(RialConversion::class)->run());

        $complex->refresh();
        $after = Bill::sole();
        $this->assertSame('rial', $complex->currency);
        $this->assertEquals(10 * (float) $bill->total_amount, (float) $after->total_amount);
        $this->assertSame(10 * $bill->breakdown[0]['amount'], $after->breakdown[0]['amount']);
        $this->assertEquals(100000, (float) $after->batch->penalty_value);
        $this->assertEquals(700000, (float) $expense->fresh()->amount);
        $this->assertSame('نام: الف ← ب؛ مبلغ: ۵۰,۰۰۰ ← ۷۰,۰۰۰ تومان', $expense->fresh()->revisions[0]['text']);
        $this->assertStringContainsString('سهم شما ۳۰۰,۰۰۰ تومان است', (string) json_decode((string) DB::table('notifications')->where('id', '11111111-1111-1111-1111-111111111111')->value('data'))->body);

        // پیامک هم ریالی است
        $campaign = app(ChargeReminderCampaign::class);
        $this->assertStringContainsString(Jalali::money((float) $bill->total_amount * 10).' ریال', $campaign->message($complex, ['unit' => '1', 'debt' => $after->remaining()]));

        // مدیر دیگر واحدِ پول را عوض نمی‌کند، حتی با درخواستِ تبِ قدیمی
        $this->actingAs($manager)->putJson('/api/v1/settings', ['name' => 'نام تازه', 'currency' => 'toman', 'payment_gateway' => 'none', 'messenger_enabled' => true]);
        $this->assertSame('rial', $complex->fresh()->currency);
    }

    /** درصدِ جریمه پول نیست */
    public function test_a_percent_penalty_is_not_money(): void
    {
        [$complex] = $this->complexWithBill(['penalty_type' => 'percent', 'penalty_value' => 5]);
        app(RialConversion::class)->run();
        $this->assertEquals(5, DB::table('bill_batches')->where('complex_id', $complex->id)->value('penalty_value'));
    }

    /** ستونِ مبلغِ تازه‌ای که در فهرستِ تبدیل نیاید این‌جا دیده می‌شود */
    public function test_every_money_column_is_either_converted_or_named_here(): void
    {
        $known = [
            // از اول ریال
            'unit_rents.amount_rial', 'contract_terms.rent_rial', 'contract_terms.increase_rial', 'ad_spaces.monthly_rial', 'ad_spaces.daily_rial', 'ad_payments.amount_rial', 'ad_bookings.amount_rial',
            'ad_spaces.price_rial', 'ad_reservations.amount_rial', 'ad_orders.amount_rial',
            'incidents.cost',
            // پولِ سامانه؛ هنگامِ نمایش ریال می‌شود (`PlatformMoney`)
            'plans.price', 'plans.unit_price', 'plan_prices.price', 'subscriptions.amount', 'subscriptions.list_amount', 'subscriptions.unit_price', 'checkout_intents.amount', 'checkout_intents.list_amount',
            // کلیدِ «واحدها هزینه را ببینند»، نه مبلغ
            'periodic_services.show_cost',
            // با شرط یا جداگانه
            'complexes.fund_balance', 'complexes.penalty_value', 'bill_batches.penalty_value', 'rent_schedules.penalty_value',
        ];
        foreach (RialConversion::COLUMNS as $table => $columns) {
            array_push($known, ...array_map(fn (string $c): string => $table.'.'.$c, $columns));
        }

        $money = [];
        foreach (Schema::getTableListing(schemaQualified: false) as $table) {
            foreach (Schema::getColumnListing($table) as $column) {
                if (preg_match('/(^|_)(amount|price|cost|balance|rial|total|fee)($|_after$)|_amount$|^(old|new)_total$|^penalty_value$|^void_total$/', $column) === 1) {
                    $money[] = $table.'.'.$column;
                }
            }
        }
        $this->assertSame([], array_values(array_diff($money, $known)), 'ستون مبلغ تازه: در `RialConversion::COLUMNS` یا همین فهرست بگذارید.');
    }

    /**
     * @param  array<string, mixed>  $terms
     * @return array{0: Complex, 1: User, 2: User}
     */
    private function complexWithBill(array $terms = ['penalty_type' => 'fixed', 'penalty_value' => 10000]): array
    {
        $complex = Complex::factory()->create(['currency' => 'toman']);
        $manager = User::factory()->create(['complex_id' => $complex->id, 'role' => UserRole::ComplexAdmin, 'is_active' => true]);
        $resident = User::factory()->create(['complex_id' => $complex->id, 'role' => UserRole::Owner, 'is_active' => true]);
        $unit = Unit::factory()->create(['complex_id' => $complex->id]);
        $unit->residents()->attach($resident->id, ['relation' => 'owner', 'complex_id' => $complex->id]);
        $this->actingAs($manager);
        app(BillIssuer::class)->issue($complex, [
            'type' => 'charge', 'total_amount' => 300000, 'split_method' => 'equal', 'all_units' => true, 'payer' => 'owner',
            'period' => Jalali::currentPeriod(), 'due_date' => now()->addDays(5)->toDateString(), ...$terms,
        ], $manager);

        return [$complex, $manager, $resident];
    }
}
