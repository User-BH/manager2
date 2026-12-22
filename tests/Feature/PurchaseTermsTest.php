<?php

namespace Tests\Feature;

use App\Models\CheckoutIntent;
use App\Models\Complex;
use App\Models\Subscription;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * شرایطِ خریدِ واحدمحور (مرحلهٔ ۱۶ · فاز ۱): تعدادِ واحد، مبلغِ پیش از تخفیف و درصدِ تخفیف روی هر خرید، و ظرفیتِ
 * امروزِ مجتمع. هیچ‌کدام از ورودیِ کلاینت پر نمی‌شود — فقط سرویسِ خرید با قیمتِ سرور (فاز ۲) می‌نویسدشان.
 */
class PurchaseTermsTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_purchase_records_its_units_list_amount_and_discount(): void
    {
        $this->assertTrue(Schema::hasColumn('complexes', 'units_purchased'));

        foreach (['subscriptions', 'checkout_intents'] as $table) {
            foreach (['units', 'list_amount', 'discount_percent', 'amount'] as $column) {
                $this->assertTrue(Schema::hasColumn($table, $column), "{$table}.{$column}");
            }
        }
    }

    public function test_the_terms_cannot_be_mass_assigned_from_a_request(): void
    {
        $complex = Complex::factory()->create();
        $complex->fill(['units_purchased' => 999])->save();
        $this->assertNull($complex->fresh()->units_purchased);

        $subscription = new Subscription(['units' => 999, 'list_amount' => 1, 'discount_percent' => 90]);
        $this->assertNull($subscription->units);
        $this->assertNull($subscription->list_amount);

        $intent = new CheckoutIntent(['units' => 999, 'list_amount' => 1, 'discount_percent' => 90]);
        $this->assertNull($intent->units);
        $this->assertNull($intent->discount_percent);
    }

    public function test_the_service_side_can_write_them(): void
    {
        $complex = Complex::factory()->create();
        $complex->forceFill(['units_purchased' => 100])->save();

        $this->assertSame(100, $complex->fresh()->units_purchased);
    }
}
