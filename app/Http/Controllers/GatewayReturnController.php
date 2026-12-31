<?php

namespace App\Http\Controllers;

use App\Models\AdOrder;
use App\Models\CheckoutIntent;
use App\Models\Payment;
use App\Models\Subscription;
use App\Services\Payment\GatewayReturns;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * تنها نشانیِ بازگشت که به درگاه داده می‌شود. فقط سفارش را پیدا می‌کند؛ تأیید، تسویه و مقصد همان است که بود — هر خرید
 * کنترلرِ خودش را دارد.
 */
class GatewayReturnController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $order = GatewayReturns::resolve($request->all());

        return match (true) {
            $order instanceof Payment => app(GatewayController::class)->callback($request, $order),
            $order instanceof AdOrder => app(AdGatewayController::class)->callback($request, $order),
            $order instanceof Subscription => app(SubscriptionCheckoutController::class)->callback($request, $order),
            $order instanceof CheckoutIntent => app(SubscriptionCheckoutController::class)->intentCallback($request, $order),
            default => $this->unrecognised($request),
        };
    }

    /** هیچ سفارشی دست نمی‌خورد؛ پرداختِ واقعیِ بی‌بازگشت را `payments:reconcile` و برگشتِ خودکارِ بانک روشن می‌کنند */
    private function unrecognised(Request $request): Response
    {
        if ($request->all() !== []) {
            Log::warning('[gateway] return matches no order', ['fields' => array_slice(array_keys($request->all()), 0, 20)]);
        }

        return response()->view('payments.unrecognised', status: 404);
    }
}
