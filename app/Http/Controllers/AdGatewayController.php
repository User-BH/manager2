<?php

namespace App\Http\Controllers;

use App\Exceptions\DomainException;
use App\Http\Middleware\SecurityHeaders;
use App\Models\AdOrder;
use App\Models\AdReservation;
use App\Models\AuditLog;
use App\Services\Operations\AdReservations;
use App\Services\Payment\GatewayManager;
use App\Services\Payment\GatewayUnreachable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * رفت‌وبرگشتِ بانکیِ خریدِ جای تبلیغ («جزئیات ۴»، بندِ ۱۰) — همان قاعده‌های `GatewayController`: مرورگر واقعاً به بانک می‌رود،
 * بازگشت نشست نمی‌خواهد و اعتبارش از تأییدِ خودِ درگاه است، و «نمی‌دانم» هیچ‌وقت «ناموفق» نوشته نمی‌شود.
 */
class AdGatewayController extends Controller
{
    public function __construct(private readonly GatewayManager $gateways, private readonly AdReservations $reservations) {}

    public function start(Request $request, int $reservation): Response
    {
        $complex = $this->requireComplex();
        $row = AdReservation::query()->where('complex_id', $complex->id)->where('user_id', Auth::id())->findOrFail($reservation);
        $back = '/ad-spaces/'.$row->ad_space_id;

        if (! $this->gateways->isOnlineEnabled($complex)) {
            return redirect($back.'?error='.urlencode('درگاه پرداخت این مجتمع باز نیست؛ کارت‌به‌کارت کنید و رسید بفرستید.'));
        }
        try {
            $order = $this->reservations->beginOnline($row, Auth::user(), mb_substr(trim($request->string('title')->toString()), 0, 120) ?: null);
        } catch (DomainException $e) {
            return redirect($back.'?error='.urlencode($e->getMessage()));
        }
        try {
            $redirect = $this->gateways->for($complex)->request($order);
        } catch (\Throwable $e) {
            $this->reservations->failOnline($order);

            return redirect($back.'?error='.urlencode($e->getMessage()));
        }

        if (($redirect['method'] ?? 'GET') === 'POST') {
            SecurityHeaders::allowFormTarget($request, $redirect['redirect_url']);

            return response()->view('payments.redirect', ['action' => $redirect['redirect_url'], 'fields' => $redirect['fields'] ?? []]);
        }

        return redirect()->away($redirect['redirect_url']);
    }

    public function callback(Request $request, AdOrder $order): RedirectResponse
    {
        // نشست اگر هست باید مالِ همان خریدار باشد؛ نبودش مانع نیست (بانک سرور-به-سرور هم صدا می‌زند)
        abort_if(Auth::check() && Auth::id() !== $order->user_id, 403);

        $space = AdReservation::withoutGlobalScopes()->whereKey($order->ad_reservation_id)->value('ad_space_id');
        $back = fn (string $result, ?string $tracking = null): RedirectResponse => redirect('/ad-spaces/'.$space.'?payment='.$result.($tracking === null ? '' : '&tracking='.urlencode($tracking)));

        if ($order->status !== AdOrder::PENDING) {
            return $order->status === AdOrder::SUCCESS ? $back($order->refund_state === null ? 'success' : 'late', $order->tracking_code) : $back('failed');
        }

        try {
            $tracking = $this->gateways->forPayment($order)->verify($order, $request->all());
        } catch (GatewayUnreachable $e) {
            $this->reservations->markChecking($order);
            AuditLog::create([
                'complex_id' => $order->complex_id, 'user_id' => Auth::id(), 'action' => 'ad_order.indeterminate', 'subject_type' => AdOrder::class, 'subject_id' => $order->id,
                'description' => 'نتیجه‌ی خرید فضای تبلیغاتی از درگاه دریافت نشد', 'ip_address' => $request->ip(),
                'properties' => ['gateway' => $e->gateway, 'stage' => $e->stage, 'ref_id' => $order->ref_id, 'amount' => $order->amount_rial, 'reason' => $e->getMessage()],
                'created_at' => now(),
            ]);

            return $back('unknown');
        }

        if (! $tracking) {
            $this->reservations->failOnline($order);

            return $back('failed');
        }

        $outcome = $this->reservations->completeOnline($order, $tracking);
        if ($outcome === 'replayed') {
            Log::warning('[gateway] tracking code already settled another payment', ['ad_order' => $order->id, 'tracking' => $tracking]);

            return $back('failed');
        }
        $order->refresh();

        return $back($order->refund_state === null ? 'success' : 'late', $order->tracking_code);
    }
}
