<?php

namespace App\Services\Payment;

use App\Models\AdOrder;
use App\Models\Complex;
use App\Models\Payment;
use App\Models\SettlementAccount;
use App\Services\Subscription\PlanGate;
use App\Support\Preview;
use RuntimeException;

/**
 * درگاهِ پرداختِ اینترنتیِ قبض (۲۰۲۶-۱۰-۳۱: تسهیمِ وجوه با سامان).
 *
 * از این تاریخ مدیرِ مجتمع ترمینالِ بانکیِ خودش را وارد نمی‌کند. قبض از **ترمینالِ سکو** پرداخت می‌شود و سامان سهمِ
 * مجتمع را مستقیم به شبای تأییدشده‌ی مدیر می‌ریزد (`SettlementIbanInfo`). درگاه فقط وقتی باز است که هر سه باشد:
 *
 * 1. پلنِ حرفه‌ای یا پیشرفته (`PlanGate::allowsOnlineBills`)؛
 * 2. حسابِ تسویه‌ی **تأییدشده** (`SettlementAccount::ACTIVE`)؛
 * 3. ترمینالِ تسهیمِ سکو در محیط (`payment.split.terminal_id`).
 *
 * تا آن زمان ساکنان کارت‌به‌کارت و «بارگذاریِ رسید» دارند. سندباکس (`fake`) بیرون از production و Preview می‌ماند.
 */
class GatewayManager
{
    public function __construct(protected PlanGate $plans) {}

    public function for(Complex $complex): PaymentGateway
    {
        // Preview: هرگز درگاهِ بانکیِ واقعی، هرچه مجتمع تنظیم کرده باشد (مرحلهٔ ۹ · فاز ۸)
        if (Preview::active()) {
            return Sandbox::gateway();
        }

        // سندباکس فقط بیرون از production؛ وگرنه تسویه‌ی قبض بدون پول
        if ($complex->payment_gateway === 'fake') {
            return Sandbox::gateway();
        }

        $blocker = $this->splitBlocker($complex);
        if ($blocker !== null) {
            throw new RuntimeException($blocker);
        }

        /** @var SettlementAccount $account `splitBlocker` حسابِ فعال را تضمین کرده است */
        $account = $complex->settlementAccount;

        return $this->split($account, $complex->currency);
    }

    /**
     * درایورِ تأییدِ **همان** پرداختی که به بانک رفته — نه وضعیتِ امروزِ مجتمع.
     *
     * اگر میانِ رفتن به بانک و بازگشت حسابِ تسویه معلق یا پلن منقضی شود، پولِ کسرشده باز هم باید تأیید و ثبت شود؛
     * تأیید شبا نمی‌خواهد، فقط ترمینال.
     */
    public function forPayment(Payment|AdOrder $payment): PaymentGateway
    {
        if ($payment->gateway === 'saman' && filled($this->terminal())) {
            return new SamanGateway(['terminal_id' => $this->terminal()], $payment->complex->currency);
        }

        return $this->for($payment->complex);
    }

    /** شبای مقصدِ پرداختِ تازه برای ثبت روی خودِ پرداخت (سندِ مدیر ۵.۴: تاریخچه بازنویسی نمی‌شود) */
    public function settlementIban(Complex $complex): ?string
    {
        if (Preview::active() || $complex->payment_gateway === 'fake') {
            return null;
        }

        return $complex->settlementAccount?->isActive() ? $complex->settlementAccount->iban : null;
    }

    /**
     * آیا دکمه‌ی «پرداخت آنلاین» باید به کاربر نشان داده شود؟
     *
     * بهتر از اینکه دکمه بیاید و وسطِ راه به خطا بخورد.
     */
    public function isOnlineEnabled(Complex $complex): bool
    {
        if (Preview::active() || $complex->payment_gateway === 'fake') {
            return Sandbox::isAllowed();
        }

        return $this->splitBlocker($complex) === null;
    }

    /**
     * وضعیتِ پرداختِ اینترنتیِ قبض برای مدیر: باز است، چرا بسته است، و آیا آزمایشی (بی پولِ واقعی) است.
     *
     * @return array{enabled: bool, blocker: string|null, sandbox: bool}
     */
    public function onlineBillsState(Complex $complex): array
    {
        $sandbox = Preview::active() || $complex->payment_gateway === 'fake';

        return [
            'enabled' => $this->isOnlineEnabled($complex),
            'blocker' => $sandbox ? null : $this->splitBlocker($complex),
            'sandbox' => $sandbox,
        ];
    }

    /** چرا درگاهِ قبضِ این مجتمع بسته است؛ `null` یعنی باز (پیامِ همین برای مدیر هم نشان داده می‌شود) */
    public function splitBlocker(Complex $complex): ?string
    {
        if (! $this->plans->allowsOnlineBills($complex)) {
            return 'پرداخت اینترنتی قبض فقط با پلن حرفه‌ای یا پیشرفته فعال است. از کارت‌به‌کارت و «بارگذاری رسید» استفاده کنید.';
        }

        if (! $complex->settlementAccount?->isActive()) {
            return 'حساب بانکی مجتمع هنوز برای تسهیم تأیید نشده است. از کارت‌به‌کارت و «بارگذاری رسید» استفاده کنید.';
        }

        if (blank($this->terminal())) {
            return 'درگاه پرداخت اینترنتی قبض فعلاً در دسترس نیست. از کارت‌به‌کارت و «بارگذاری رسید» استفاده کنید.';
        }

        return null;
    }

    private function split(SettlementAccount $account, string $currency): SamanGateway
    {
        return new SamanGateway(
            ['terminal_id' => $this->terminal()],
            $currency,
            // کلِ مبلغ به شبای مدیر؛ کارمزدِ ساکنا (اگر تصمیم شد) ردیفِ دومِ همین آرایه است
            [['iban' => $account->iban, 'amount' => null]],
        );
    }

    private function terminal(): ?string
    {
        $terminal = config('payment.split.terminal_id');

        return filled($terminal) ? (string) $terminal : null;
    }
}
