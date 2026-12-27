<?php

namespace App\Notifications;

use App\Models\Bill;
use App\Models\BillBatch;
use App\Support\Jalali;
use Illuminate\Notifications\Notification;

/**
 * صدور، تغییر یا حذفِ قبض برای پرداخت‌کننده‌ی همان سهم (۱۶/۸؛ سندِ «مدیر»: «باید بلافاصله در داشبورد واحد هم تغییر
 * کند»). فقط درون‌برنامه‌ای: پیامک جز کدِ یک‌بارمصرف و کمپینِ مدیر فرستاده نمی‌شود.
 */
class BillChangedNotification extends Notification
{
    public function __construct(
        private readonly Bill $bill,
        private readonly BillBatch $batch,
        private readonly string $what,
    ) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        $name = '«'.$this->batch->name().'»';
        $amount = Jalali::money($this->bill->total_amount).' '.($this->bill->complex?->currencyLabel() ?? 'ریال');

        [$title, $body] = match ($this->what) {
            'removed' => ["قبض {$name} حذف شد", 'این قبض از صورت‌حساب‌های شما برداشته شد. اگر پرداختش کرده بودید، مبلغ به شما برمی‌گردد.'],
            'edited' => ["قبض {$name} تغییر کرد", 'سهم شما اکنون '.$amount.' و مهلت پرداخت '.Jalali::date($this->batch->due_date).' است.'],
            default => ["قبض جدید: {$name}", 'سهم شما '.$amount.' است؛ مهلت پرداخت '.Jalali::date($this->batch->due_date).'.'],
        };

        return [
            'type' => 'bill.'.$this->what,
            'title' => $title,
            'body' => $body,
            'complexId' => $this->bill->complex_id,
            'billId' => $this->bill->id,
            'url' => '/my-bills',
        ];
    }
}
