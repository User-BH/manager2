<?php

namespace Tests\Feature;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Models\CheckoutIntent;
use App\Models\Complex;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\Unit;
use App\Models\User;
use App\Services\Features\FeatureFlags;
use App\Services\Payment\GatewayReturns;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\UsesSplitGateway;
use Tests\TestCase;

/**
 * کال‌بکِ یکتای درگاه (`/payment/callback`): قبض و خریدِ پلن با یک نشانی و حتی یک ترمینال، بی آن‌که به هم بچسبند.
 */
class GatewayReturnTest extends TestCase
{
    use RefreshDatabase;
    use UsesSplitGateway;

    private Complex $complex;

    private User $resident;

    protected function setUp(): void
    {
        parent::setUp();
        $this->complex = Complex::create(['type' => 'residential', 'name' => 'مجتمع بازگشت', 'slug' => 'return', 'currency' => 'toman']);
        $this->enableSplit($this->complex);
        $this->resident = User::create([
            'complex_id' => $this->complex->id, 'name' => 'ساکن', 'phone' => '09191110085',
            'role' => UserRole::Owner, 'password' => 'secret123', 'is_active' => true,
        ]);
        // هر دو درگاه روی یک ترمینال
        config(['subscription.gateway' => 'saman', 'subscription.config' => ['terminal_id' => self::SPLIT_TERMINAL]]);
    }

    private function payment(): Payment
    {
        $unit = Unit::withoutGlobalScopes()->firstOrCreate(['complex_id' => $this->complex->id, 'unit_number' => '1'], [
            'floor' => 1, 'area' => 100, 'residents_count' => 1, 'coefficient' => 1, 'occupancy_status' => 'owner_occupied',
        ]);

        return Payment::withoutGlobalScopes()->create([
            'complex_id' => $this->complex->id, 'unit_id' => $unit->id, 'user_id' => $this->resident->id, 'amount' => 500000,
            'method' => PaymentMethod::Online, 'status' => PaymentStatus::Pending, 'period' => '1405-04', 'gateway' => 'saman', 'ref_id' => 'tok-b',
        ]);
    }

    private function subscription(): Subscription
    {
        return Subscription::create([
            'complex_id' => $this->complex->id, 'user_id' => $this->resident->id, 'plan' => 'pro', 'status' => 'pending',
            'method' => 'online', 'amount' => 500000, 'months' => 12, 'gateway' => 'saman', 'ref_id' => 'tok-s',
        ]);
    }

    /** @return array<string, string> */
    private function cancelled(string $reservation): array
    {
        return ['State' => 'CanceledByUser', 'Status' => '1', 'RefNum' => '', 'ResNum' => $reservation, 'TerminalId' => self::SPLIT_TERMINAL];
    }

    /** 🔴 شماره‌ی هم‌شکل در دو جدول: بازگشتِ یکی به دیگری نمی‌رسد */
    public function test_a_bill_and_a_plan_with_the_same_number_never_mix(): void
    {
        Http::fake();
        $payment = $this->payment();
        $subscription = $this->subscription();
        $this->assertSame($payment->id, $subscription->id, 'آزمون دو شماره‌ی یکسان می‌خواهد.');
        $this->assertSame($payment->gatewayCallbackUrl(), $subscription->gatewayCallbackUrl());

        $this->post('/payment/callback', $this->cancelled(GatewayReturns::reservation($subscription)))->assertRedirect('/account?checkout=failed');
        $this->assertSame('failed', $subscription->fresh()->status);
        $this->assertSame(PaymentStatus::Pending, $payment->fresh()->status);

        $this->post('/payment/callback', $this->cancelled(GatewayReturns::reservation($payment)))->assertRedirect('/my-bills?payment=failed');
        $this->assertSame(PaymentStatus::Failed, $payment->fresh()->status);
    }

    /** 🔴 سامان با POST ِ بین‌سایتی برمی‌گردد؛ کوکیِ نشستِ تازه در پاسخ یعنی خروجِ کاربر درست پس از پرداخت */
    public function test_the_banks_post_return_never_replaces_the_login_cookie(): void
    {
        $payment = $this->payment();

        foreach ([$this->cancelled(GatewayReturns::reservation($payment)), ['ResNum' => 'x'], []] as $callback) {
            $this->assertSame([], $this->post('/payment/callback', $callback)->headers->getCookies());
        }
    }

    /** بازگشتِ ناشناس صفحه‌ی روشن دارد و هیچ سفارشی را عوض نمی‌کند */
    public function test_an_unknown_return_explains_itself_and_touches_nothing(): void
    {
        $payment = $this->payment();
        foreach ([[], ['ref' => 'NOPE'], ['ref' => ['a']], ['ResNum' => 'B1-1-1'], ['Authority' => 'A1', 'Status' => 'NOK'], ['RefId' => 'tok-b']] as $callback) {
            $this->post('/payment/callback', $callback)->assertNotFound()->assertSee('این پرداخت شناخته نشد');
        }
        $this->assertSame(PaymentStatus::Pending, $payment->fresh()->status);
    }

    /** پولِ کسرشده در حالتِ تعمیر هم ثبت می‌شود — پیش از این بازگشتِ خریدِ مجتمع در آن بسته بود */
    public function test_every_return_stays_open_during_maintenance(): void
    {
        app(FeatureFlags::class)->set('maintenance_mode', true);
        $intent = (new CheckoutIntent)->forceFill([
            'user_id' => $this->resident->id, 'plan_name' => 'پرو', 'months' => 12, 'amount' => 1000,
            'complex_name' => 'تازه', 'complex_type' => 'residential', 'status' => CheckoutIntent::PENDING, 'gateway' => 'saman', 'authority' => 'tok-c',
        ]);
        $intent->save();

        $this->post('/payment/callback', $this->cancelled(GatewayReturns::reservation($intent)))->assertRedirect('/account?checkout=failed');
    }

    /** نشانیِ ثبت‌شده نزدِ درگاه با دامنه‌ی درخواست عوض نمی‌شود */
    public function test_the_registered_address_is_fixed_in_production(): void
    {
        config(['app.url' => 'https://sakena.ir/']);
        $this->app['env'] = 'production';

        $this->assertSame('https://sakena.ir/payment/callback', GatewayReturns::url());
    }
}
