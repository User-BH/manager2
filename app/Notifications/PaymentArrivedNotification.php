<?php

namespace App\Notifications;

use App\Enums\PaymentMethod;
use App\Models\Bill;
use App\Models\Payment;
use App\Support\Jalali;
use Illuminate\Notifications\Notification;

/**
 * خبرِ پرداختِ یک واحد به مدیر («جزئیات ۲»، بندِ ۱۵): از درگاه پرداخت کرد (تمام شده)، یا رسیدِ واریز فرستاد و منتظرِ تأیید است.
 * پیوند به همان قبضِ همان واحد در «بررسی پرداخت‌ها» می‌رود.
 */
class PaymentArrivedNotification extends Notification
{
    public function __construct(private readonly Payment $payment) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        $payment = $this->payment;
        $online = $payment->method === PaymentMethod::Online;
        $unit = $payment->unit !== null ? 'واحد '.Jalali::digits($payment->unit->unit_number) : 'یک واحد';
        $bills = Bill::withoutGlobalScopes()->whereIn('id', $payment->billIds())->with('batch')->orderBy('id')->get();
        $bill = $bills->first();
        $what = $bills->map(fn (Bill $b): string => $b->name().' '.Jalali::periodLabel($b->period))->unique()->implode('، ');
        $amount = Jalali::money((int) round((float) $payment->amount)).' '.($payment->complex?->currencyLabel() ?? 'تومان');

        return [
            'type' => $online ? 'payment.online' : 'payment.receipt',
            'title' => $online ? $unit.' از درگاه پرداخت کرد' : $unit.' رسید واریز فرستاد',
            'body' => ($what !== '' ? $what.'، ' : '').$amount.'. '.($online ? 'پرداخت ثبت و از بدهی واحد کم شد.' : 'رسید منتظر تایید شماست.'),
            'complexId' => $payment->complex_id,
            'paymentId' => $payment->id,
            'operationUrl' => $bill?->batch_id !== null ? '/payments/'.$bill->batch_id.'/bills/'.$bill->id : '/payments',
        ];
    }
}
