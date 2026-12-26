<?php

namespace App\Notifications;

use App\Enums\PaymentMethod;
use App\Models\Payment;
use App\Support\Jalali;
use Illuminate\Notifications\Notification;

/**
 * نتیجه‌ی بررسیِ رسید، برای ساکنی که آن را فرستاده.
 *
 * ─── چرا فقط کانالِ `database` ──────────────────────────────────────────────
 * قاعده‌ی محصول این است که **پیامک فقط برای کدِ یک‌بارمصرف** است، پس اینجا
 * پیامکی نمی‌رود. ایمیل هم پیکربندی نشده. کانالِ دیتابیس یعنی اعلان در همان
 * زنگوله‌ی هدر دیده می‌شود — جایی که کاربر از قبل نگاهش می‌کند.
 *
 * افزودنِ کانالِ تازه در آینده فقط تغییرِ `via()` است و به کدِ مالی دست
 * نمی‌خورد.
 */
class PaymentReviewedNotification extends Notification
{
    public function __construct(
        private readonly Payment $payment,
        private readonly bool $approved,
        private readonly ?string $note = null,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $amount = Jalali::money((int) round((float) $this->payment->amount)).' '.($this->payment->complex?->currencyLabel() ?? 'تومان');
        // پرداختِ اینترنتی رسیدی ندارد که مدیر تأییدش کند
        $online = $this->payment->method === PaymentMethod::Online;

        return [
            'type' => $this->approved ? 'payment.approved' : 'payment.rejected',
            'title' => $this->approved ? ($online ? 'پرداخت شما ثبت شد' : 'رسید شما تایید شد') : 'رسید شما تایید نشد',
            'body' => $this->approved
                ? 'پرداخت '.$amount.($online ? ' ثبت و از بدهی شما کم شد.' : ' تایید و از بدهی شما کم شد.')
                : 'رسید '.$amount.' تایید نشد.'
                    .($this->note ? ' دلیل: '.$this->note : ''),
            // برای اینکه کلیکِ روی اعلان کاربر را به همان قبض ببرد
            // مجتمعِ این اعلان: فقط در زمینه‌ی همان مجتمع دیده می‌شود (۱۲/۴، `Notifications::inContext`)
            'complexId' => $this->payment->complex_id,
            'billId' => $this->payment->bill_id,
            'paymentId' => $this->payment->id,
        ];
    }
}
