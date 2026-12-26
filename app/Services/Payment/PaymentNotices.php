<?php

namespace App\Services\Payment;

use App\Enums\UserRole;
use App\Models\Payment;
use App\Notifications\PaymentArrivedNotification;
use App\Services\Account\ComplexMembers;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * خبرِ پول به مدیرِ اصلی، که «بررسی پرداخت‌ها» فقط با اوست (`manager:primary`). بیرون از تراکنش صدا زده می‌شود و شکستش پرداخت را
 * برنمی‌گرداند. خاموش‌کردنی نیست: رسیدِ دیده‌نشده یعنی بدهیِ بازِ کسی که پول داده.
 */
final class PaymentNotices
{
    public function arrived(Payment $payment): void
    {
        try {
            $managers = ComplexMembers::query((int) $payment->complex_id, [UserRole::ComplexAdmin])->where('users.is_active', true)->get();
            Notification::send($managers, new PaymentArrivedNotification($payment->loadMissing(['unit', 'complex'])));
        } catch (Throwable $e) {
            report($e);
        }
    }
}
