<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateComplexSettingsRequest;
use App\Models\Complex;
use App\Services\Auth\PasswordConfirmation;
use App\Services\Payment\GatewayManager;
use App\Services\Payment\Sandbox;
use App\Services\Subscription\PlanGate;
use App\Support\Audit;
use Illuminate\Http\JsonResponse;

class SettingController extends Controller
{
    public function show(GatewayManager $gateways, PlanGate $plans): JsonResponse
    {
        $complex = $this->requireComplex();

        return response()->json([
            'settings' => [
                'name' => $complex->name,
                'address' => $complex->address,
                'phone' => $complex->phone,
                'currency' => $complex->currency,
                'charge_due_day' => (int) $complex->charge_due_day,
                'payment_gateway' => $complex->payment_gateway,
                /*
                 * ⚠️ منسوخ (۲۰۲۶-۱۰-۳۱): مدیر دیگر ترمینالِ خودش را وارد نمی‌کند. فیلدها برای کلاینتِ کش‌شده‌ی قدیمی
                 * می‌مانند (`ResponseShapeTest`: برداشتن ممنوع)، همیشه تهی؛ اعتبارنامه‌ای هم نمانده که برگردد.
                 */
                'gw_terminal_id' => '',
                'gw_username' => '',
                'gw_password_set' => false,
                /*
                 * 🔴 کارتِ مقصدِ کارت‌به‌کارت (۲۰۲۶-۱۰-۳۱). ذخیره آن را می‌پذیرفت ولی این پاسخ برنمی‌گرداند و فرم فیلدش
                 * را نداشت؛ پس هر ذخیره‌ی تنظیمات شماره‌کارت را بی‌صدا پاک می‌کرد. پیش از تأییدِ تسهیم تنها راهِ پرداخت
                 * همین است.
                 */
                'card_number' => (string) ($complex->settings['card_number'] ?? ''),
                'card_holder' => (string) ($complex->settings['card_holder'] ?? ''),
                'card_bank' => (string) ($complex->settings['card_bank'] ?? ''),
                'messenger_enabled' => (bool) $complex->messenger_enabled,
                'good_payer_enabled' => (bool) $complex->good_payer_enabled,
                'penalty_enabled' => (bool) $complex->penalty_enabled,
                'penalty_type' => $complex->penalty_type,
                'penalty_value' => (float) $complex->penalty_value,
                'penalty_grace_days' => (int) $complex->penalty_grace_days,
            ],
            'options' => [
                'currencies' => [
                    ['value' => 'toman', 'label' => 'تومان'],
                    ['value' => 'rial', 'label' => 'ریال'],
                ],
                'gateways' => $this->gatewayOptions($complex),
                'penaltyTypes' => [
                    ['value' => 'fixed', 'label' => 'مبلغ ثابت'],
                    ['value' => 'percent', 'label' => 'درصدی از مبلغ قبض'],
                    ['value' => 'percent_per_day', 'label' => 'درصد روزانه'],
                ],
            ],
            // کلاینت با این دو، هشدار مناسب را بالای بخش درگاه نشان می‌دهد
            'sandboxAllowed' => Sandbox::isAllowed(),
            'sandboxActive' => $complex->payment_gateway === 'fake',
            // پلن پرداختِ اینترنتیِ قبض را نمی‌دهد (همان معنای قبلی؛ منسوخ — `onlineBills` را بخوانید)
            'gatewayBlockedByPlan' => $complex->payment_gateway !== 'fake' && ! $plans->allowsOnlineBills($complex),
            // پرداختِ اینترنتیِ قبض با تسهیم (۲۰۲۶-۱۰-۳۱): باز است یا چرا بسته است
            'onlineBills' => $gateways->onlineBillsState($complex),
        ]);
    }

    /**
     * فهرست درگاه‌های قابل انتخاب.
     *
     * از ۲۰۲۶-۱۰-۳۱ مدیر ترمینالِ بانکیِ خودش را وارد نمی‌کند: پرداختِ اینترنتیِ قبض با تسهیم از ترمینالِ سکو است
     * (`GatewayManager`) و فقط به حسابِ تسویه‌ی تأییدشده بسته است. «بدون درگاه» یعنی همان مسیرِ پیش‌فرض.
     *
     * سندباکس روی سرور واقعی اصلاً پیشنهاد نمی‌شود. ولی اگر مجتمعی از قبل
     * روی سندباکس مانده باشد، گزینه با برچسب هشدار در فهرست می‌ماند — وگرنه
     * مقدار فعلیِ فرم در هیچ گزینه‌ای نمی‌نشست و ذخیره‌ی ساده‌ی تنظیمات،
     * درگاه را بی‌خبر عوض می‌کرد.
     *
     * @return array<int,array<string,string>>
     */
    private function gatewayOptions(Complex $complex): array
    {
        $options = [['value' => 'none', 'label' => 'تسهیمِ ساکنا (پس از تأییدِ حسابِ بانکی)']];

        if (Sandbox::isAllowed()) {
            $options[] = ['value' => 'fake', 'label' => 'سندباکس (تست — بدون پول واقعی)'];
        } elseif ($complex->payment_gateway === 'fake') {
            $options[] = ['value' => 'fake', 'label' => 'سندباکس (روی این سرور غیرفعال است — تغییرش دهید)'];
        }

        return $options;
    }

    public function update(UpdateComplexSettingsRequest $request, PasswordConfirmation $confirmation): JsonResponse
    {
        $complex = $this->requireComplex();

        /*
         * 🔴 مسیرِ پول: تأییدِ دوباره‌ی رمز (مرحلهٔ ۵ · فاز ۱۰).
         *
         * شماره‌کارت همان جایی است که ساکنین کارت‌به‌کارت پول می‌زنند، و درگاه
         * همان جایی که پرداختِ آنلاین می‌رود. کسی که نشستِ
         * مدیر را دزدیده بود با یک ذخیره پولِ ماهِ بعدِ همه را به کارتِ خودش
         * می‌برد. بقیه‌ی تنظیمات (نام، جریمه، مهلت) رمز نمی‌خواهند تا مدیر
         * برای هر ذخیره‌ی ساده رمز نزند.
         */
        if ($this->touchesMoneyRoute($complex, $request)) {
            $confirmation->ensure($request);
        }

        /*
         * سندباکس روی سرور واقعی پذیرفته نمی‌شود. بررسی در خودِ درخواست است
         * (`UpdateComplexSettingsRequest`) و نه فقط در فهرست گزینه‌ها، چون فهرست فقط رابط کاربری را می‌سازد و درخواست
         * مستقیم به سرور آن را دور می‌زد.
         *
         * تنها استثنا: مجتمعی که از قبل روی سندباکس مانده، می‌تواند تنظیمات
         * دیگرش را ذخیره کند بی‌آنکه فرم قفل شود. خودِ درگاه به‌هرحال در
         * `GatewayManager` مسدود است، پس این استثنا پرداختی را باز نمی‌کند.
         */
        $data = $request->validated();

        $previousGateway = $complex->payment_gateway;

        $complex->update([
            'name' => $data['name'],
            'address' => $data['address'] ?? null,
            'phone' => $data['phone'] ?? null,
            'currency' => $data['currency'],
            'charge_due_day' => $data['charge_due_day'],
            'payment_gateway' => $data['payment_gateway'],
            /*
             * اطلاعاتِ کارت داخلِ `settings` می‌نشیند: چیزی است که عمداً به ساکنین **نشان داده می‌شود**. کلیدی که اصلاً
             * نیامده دست نمی‌خورد (کلاینتِ کش‌شده‌ی قدیمی این فیلدها را نداشت و هر ذخیره کارت را پاک می‌کرد)؛ رشته‌ی تهی
             * یعنی پاک کن.
             */
            'settings' => array_merge($complex->settings ?? [], array_filter([
                'card_number' => $data['card_number'] ?? null,
                'card_holder' => $data['card_holder'] ?? null,
                'card_bank' => $data['card_bank'] ?? null,
            ], fn (string $key) => $request->exists($key), ARRAY_FILTER_USE_KEY)),
            'messenger_enabled' => $request->boolean('messenger_enabled'),
            'good_payer_enabled' => $request->boolean('good_payer_enabled'),
            'penalty_enabled' => $request->boolean('penalty_enabled'),
            'penalty_type' => $data['penalty_type'],
            'penalty_value' => $data['penalty_value'],
            'penalty_grace_days' => $data['penalty_grace_days'],
        ]);

        // تغییر درگاه بانکی مستقیم روی مسیر پول اثر دارد و باید ردیابی شود
        if ($previousGateway !== $data['payment_gateway']) {
            Audit::log('settings.gateway_changed', 'تغییر درگاه پرداخت مجتمع', $complex, [
                'from' => $previousGateway,
                'to' => $data['payment_gateway'],
            ]);
        }

        return response()->json(['message' => 'تنظیمات مجتمع ذخیره شد.']);
    }

    /** آیا این ذخیره مقصدِ پول (کارت یا درگاه) را عوض می‌کند؟ شبای تسهیم مسیرِ جدای خودش را دارد */
    private function touchesMoneyRoute(Complex $complex, UpdateComplexSettingsRequest $request): bool
    {
        $settings = $complex->settings ?? [];

        return ($request->exists('card_number') && (string) $request->input('card_number') !== (string) ($settings['card_number'] ?? ''))
            || ($request->exists('card_holder') && (string) $request->input('card_holder') !== (string) ($settings['card_holder'] ?? ''))
            || $request->input('payment_gateway') !== $complex->payment_gateway;
    }
}
