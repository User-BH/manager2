<?php

namespace App\Services\Payment;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * سامان / سپ (Saman / SEP) — «راهنمای استفاده از درگاه پرداخت اینترنتی» نگارشِ ۳.۶ (دی ۱۴۰۴) و «تراکنشِ تسویه به
 * چند حساب» (۲۰۲۶-۱۰-۳۱).
 *
 * ─── جریان ────────────────────────────────────────────────────────────────
 * ① توکن (`Action=Token`) از سرور ← ② فرمِ POST ِ مرورگر با `Token` به صفحه‌ی پرداخت (یا نشانیِ neo-pg ِ سرآیندِ
 * `X-IPG-Url`) ← ③ بازگشتِ مرورگر با `State`/`Status`/`RefNum`/`ResNum` ← ④ `VerifyTransaction` از سرور. تراکنشی
 * که ۳۰ دقیقه تأیید نشود، سامان خودش برمی‌گرداند.
 *
 * ─── تسهیم (`SettlementIbanInfo`) ────────────────────────────────────────
 * ترمینالِ سکو، سهمِ هر شبا در خودِ درخواستِ توکن (حداکثر ۹ ردیف، جمع = مبلغ، `PurchaseId` ِ ۳۰ صفر برای غیرِ
 * دولتی). پولِ قبض بی‌واسطه به شبای مدیرِ مجتمع می‌رود؛ ساکنا آن را نگه نمی‌دارد.
 *
 * ─── رسیدِ دیجیتال ────────────────────────────────────────────────────────
 * سامان یک `RefNum` را هر چند بار که پرسیده شود دوباره «تأیید» می‌کند؛ یکتابودنش کارِ ماست (`TrackingCodes`). `RefNum`
 * پیش از تأیید روی سفارش می‌نشیند تا اگر پاسخِ تأیید نرسید، `payments:reconcile` دوباره بپرسد (`Reverifiable`).
 *
 * Config: `terminal_id`. مبلغ‌ها به ریال.
 */
class SamanGateway implements PaymentGateway, Reverifiable
{
    private const TOKEN_URL = 'https://sep.shaparak.ir/onlinepg/onlinepg';

    /** صفحه‌ی پرداخت با فرمِ POST و فیلدِ `Token` (بندِ ۲.۱)؛ `SendToken` فقط برای پیوندِ GET است */
    private const PAY_URL = 'https://sep.shaparak.ir/OnlinePG/OnlinePG';

    private const VERIFY_URL = 'https://sep.shaparak.ir/verifyTxnRandomSessionkey/ipg/VerifyTransaction';

    private const REVERSE_URL = 'https://sep.shaparak.ir/verifyTxnRandomSessionkey/ipg/ReverseTransaction';

    /** `PurchaseId` ِ تراکنشِ غیرِ دولتی */
    public const NON_GOVERNMENT_PURCHASE_ID = '000000000000000000000000000000';

    /** حداکثر طولِ `SettlementIbanInfo` */
    public const MAX_SETTLEMENTS = 9;

    /** تراکنشِ تأییدنشده پس از این مدت به حسابِ دارنده‌ی کارت برمی‌گردد (بندِ ۹ و نکته‌ی ت) */
    public const AUTO_REVERSE_MINUTES = 30;

    /** `Status` ِ عددیِ بازگشتِ موفق (همتای `State=OK`) */
    private const STATUS_OK = 2;

    /** کدهای تأیید/اصلاحیه که یعنی «انجام شد» یا «پیش‌تر انجام شده» */
    private const RESULT_DONE = [0, 2];

    /** تراکنش یافت نشد (-۲)، بیش از نیم ساعت گذشته (-۶)، برگشت خورده (۵): قطعاً پولی نزدِ پذیرنده نیست */
    private const RESULT_NO_MONEY = [-2, -6, 5];

    /**
     * @param  list<array{iban: string, amount: float|int|null}>  $settlement  سهمِ هر شبا به واحدِ پولِ مجتمع؛ `null` یعنی باقی‌مانده
     */
    public function __construct(
        protected array $config,
        protected string $currency = 'toman',
        protected array $settlement = [],
    ) {}

    public function request(GatewayOrder $order): array
    {
        $amount = $this->toRial($order->gatewayAmount());
        $payload = array_filter([
            'action' => 'token',
            'TerminalId' => $this->terminal(),
            'Amount' => $amount,
            // یکتا برای هر درخواستِ توکن (بندِ ۱)، با شماره‌ی سفارش در ابتدا — همان که بازگشت با آن سنجیده می‌شود
            'ResNum' => $order->gatewayOrderId().'-'.base_convert((string) (int) (microtime(true) * 1000), 10, 36),
            'RedirectUrl' => $order->gatewayCallbackUrl(),
            'CellNumber' => $this->cellNumber($order->gatewayPayerPhone()),
            'SettlementIbanInfo' => $this->settlementInfo($amount),
        ], fn ($value) => $value !== null && $value !== []);

        try {
            $response = Http::connectTimeout(5)->timeout(30)->post(self::TOKEN_URL, $payload);
        } catch (\Throwable $e) {
            Log::error('[Saman] token exception: '.$e->getMessage());

            throw new \RuntimeException('اتصال به درگاه سامان ناموفق بود.');
        }

        $token = $response->json('token');

        if ((int) $response->json('status') === 1 && is_string($token) && $token !== '') {
            $order->markGatewayRequested('saman', $token);

            return [
                'method' => 'POST',
                'redirect_url' => $this->paymentPage($response),
                'ref_id' => $token,
                'fields' => ['Token' => $token],
            ];
        }

        Log::warning('[Saman] token request failed', [
            'order' => $order->gatewayOrderId(),
            'error_code' => $response->json('errorCode'),
            'error' => $response->json('errorDesc'),
            'http' => $response->status(),
        ]);

        // ۲۱: محدودیت‌های مدلِ چندحسابی (ترمینال تسهیم ندارد یا شبا/سهم پذیرفته نشد)
        throw new \RuntimeException((int) $response->json('errorCode') === 21
            ? 'درگاه سامان تقسیم مبلغ میان حساب‌ها را نپذیرفت. با پشتیبانی ساکنا تماس بگیرید.'
            : 'اتصال به درگاه سامان ناموفق بود.');
    }

    public function verify(GatewayOrder $order, array $callback): ?string
    {
        $refNum = trim((string) ($callback['RefNum'] ?? ''));

        // بندِ ۷ و نکته‌ی ۱: موفق فقط `State=OK` (و `Status=2` اگر آمده)؛ `RefNum` ِ تهی یعنی خریدار پرداخت نکرد
        if (($callback['State'] ?? '') !== 'OK'
            || (isset($callback['Status']) && (int) $callback['Status'] !== self::STATUS_OK)
            || $refNum === '') {
            return null;
        }

        /*
         * 🔴 تراکنشِ بانک باید مالِ **همین** سفارش باشد (مرحلهٔ ۵ · فاز ۹).
         *
         * همه‌ی مقادیرِ بازگشتی از مرورگرِ کاربر می‌آیند. پیش از این `RefNum`
         * هر چه بود تأیید می‌شد: کسی که قبضِ ارزانی را پرداخت می‌کرد و
         * بازگشتش را رها می‌کرد، می‌توانست همان `RefNum` را به بازگشتِ قبضِ
         * گران بفرستد و بانک «تأیید شد» می‌گفت — چون آن تراکنش واقعاً روی
         * همین ترمینال انجام شده بود.
         *
         * ① `ResNum`ِ بازگشتی، اگر هست، باید شماره‌ی سفارشِ خودمان باشد —
         *   پیش از تأیید، تا تراکنشِ بیگانه اصلاً تأیید نشود.
         * ② مبلغِ تأییدشده (پایین) باید مبلغِ همین سفارش باشد.
         * ③ ترمینالِ بازگشتی (`TerminalId`/`MID`)، اگر هست، ترمینالِ خودمان.
         */
        if (isset($callback['ResNum']) && ! $this->ownsResNum($order, (string) $callback['ResNum'])) {
            Log::warning('[Saman] callback carries another order', [
                'order' => $order->gatewayOrderId(),
                'res_num' => (string) $callback['ResNum'],
            ]);

            return null;
        }

        foreach (['TerminalId', 'MID'] as $field) {
            if (isset($callback[$field]) && (string) $callback[$field] !== (string) $this->terminal()) {
                Log::warning('[Saman] callback from another terminal', ['order' => $order->gatewayOrderId(), 'field' => $field]);

                return null;
            }
        }

        // پیش از تأیید: اگر پاسخِ تأیید نرسید، بازبینی همین را می‌پرسد
        $order->rememberGatewayReceipt($refNum);

        return $this->confirm($order, $refNum);
    }

    /**
     * بازبینی بی بازگشتِ مرورگر (`payments:reconcile`).
     *
     * بی `RefNum` نمی‌شود پرسید؛ ولی سامان تراکنشِ تأییدنشده را پس از ۳۰ دقیقه خودش برمی‌گرداند، پس سفارشی که بازگشتش
     * هرگز نرسید و از آن مدت گذشته **قطعاً** پولی نزدِ پذیرنده ندارد.
     */
    public function reverify(GatewayOrder $order): ?string
    {
        $refNum = $order->gatewayReceipt();

        if ($refNum === null || $refNum === '') {
            $created = $order->gatewayCreatedAt();

            if ($created !== null && $created->getTimestamp() < now()->subMinutes(self::AUTO_REVERSE_MINUTES + 5)->getTimestamp()) {
                return null;
            }

            throw GatewayUnreachable::transport('saman', 'reverify', 'بازگشت مرورگر هنوز نرسیده');
        }

        return $this->confirm($order, $refNum);
    }

    /** `VerifyTransaction` و سنجشِ کاملِ پاسخ (نکته‌ی د: همه‌ی پارامترهای پاسخ باید بررسی شوند) */
    private function confirm(GatewayOrder $order, string $refNum): ?string
    {
        $response = $this->call('verify', $refNum);
        $code = (int) $response->json('ResultCode');

        if (in_array($code, self::RESULT_DONE, true) && $response->json('Success') !== false) {
            $mismatch = $this->mismatch($order, $refNum, $response);

            if ($mismatch === null) {
                return $refNum;
            }

            Log::warning('[Saman] verified transaction does not match the order', [
                'order' => $order->gatewayOrderId(),
                'detail' => $mismatch,
            ]);

            /*
             * بندِ ۷-B: «اگر این دو مبلغ برابر نباشند، کلِ مبلغ باید به حسابِ مشتری بازگردانده شود». اصلاحیه تا ۵۰
             * دقیقه ممکن است؛ اگر نشد، پرداخت نامعلوم می‌ماند و در `payments:stale` به آدم می‌رسد — نه ناموفق، چون
             * پول کسر شده است.
             */
            if ($this->reverse($refNum)) {
                return null;
            }

            throw GatewayUnreachable::unmatched('saman', $mismatch);
        }

        if (in_array($code, self::RESULT_NO_MONEY, true)) {
            Log::info('[Saman] verify: no money', ['order' => $order->gatewayOrderId(), 'code' => $code]);

            return null;
        }

        /*
         * ⚠️ ترمینال غیرفعال/ناشناخته (-۱۰۴/-۱۰۵)، IP ِ غیرمجاز (-۱۰۶) یا کدِ ناشناخته: بانک پاسخِ «نه» به تراکنش نداده،
         * پیکربندیِ ما را رد کرده. پول شاید کسر شده باشد؛ پس نامعلوم، و بازبینی دوباره می‌پرسد تا تکلیف روشن شود.
         */
        Log::error('[Saman] verify rejected the merchant', ['order' => $order->gatewayOrderId(), 'code' => $code]);

        throw GatewayUnreachable::transport('saman', 'verify', 'کد '.$code.': '.(string) $response->json('ResultDescription'));
    }

    /** اصلاحیه (`ReverseTransaction`)؛ `true` یعنی بانک برگشتِ وجه را پذیرفت */
    public function reverse(string $refNum): bool
    {
        try {
            $response = $this->call('reverse', $refNum);
        } catch (GatewayUnreachable) {
            return false;
        }

        $done = in_array((int) $response->json('ResultCode'), self::RESULT_DONE, true) && $response->json('Success') !== false;
        Log::warning('[Saman] reverse '.($done ? 'accepted' : 'refused'), ['code' => $response->json('ResultCode')]);

        return $done;
    }

    /** ناهمخوانیِ پاسخِ تأیید با سفارش؛ `null` یعنی همه‌چیز می‌خواند */
    private function mismatch(GatewayOrder $order, string $refNum, Response $response): ?string
    {
        $detail = (array) $response->json('TransactionDetail', []);

        /*
         * ⚠️ نبودِ مبلغ در پاسخ «ناموفق» نیست، «نامعلوم» است: بانک تأیید کرده و پول شاید کسر شده. ناموفق‌خواندنش همان
         * خطای R59 بود — پولی که از دفترها ناپدید می‌شد.
         */
        $amount = $detail['OrginalAmount'] ?? $detail['AffectiveAmount'] ?? null;
        if ($amount === null) {
            throw GatewayUnreachable::unmatched('saman', 'مبلغ در پاسخ تأیید بانک نیامد');
        }

        $expected = $this->toRial($order->gatewayAmount());
        if ((int) $amount !== $expected) {
            return sprintf('مبلغ تأییدشده %d ریال، مبلغ سفارش %d ریال', (int) $amount, $expected);
        }

        if (isset($detail['TerminalNumber']) && (string) $detail['TerminalNumber'] !== (string) $this->terminal()) {
            return 'ترمینال تراکنش ترمینال این پذیرنده نیست';
        }

        if (isset($detail['RefNum']) && (string) $detail['RefNum'] !== $refNum) {
            return 'رسید دیجیتال پاسخ با رسید بازگشت یکی نیست';
        }

        return null;
    }

    /** @param 'verify'|'reverse' $stage */
    private function call(string $stage, string $refNum): Response
    {
        $payload = ['RefNum' => $refNum, 'TerminalNumber' => (int) $this->terminal()];
        $http = Http::connectTimeout(5)->timeout(30);

        try {
            // دو مقصدِ ثابت (نه نشانیِ متغیر — `OutboundSurfaceTest`)
            $response = $stage === 'reverse'
                ? $http->post(self::REVERSE_URL, $payload)
                : $http->post(self::VERIFY_URL, $payload);
        } catch (\Throwable $e) {
            /*
             * ⚠️ **نرسیدن به بانک، «نه» گفتنِ بانک نیست** (R59). سامان می‌گوید تا ۳۰ دقیقه دوباره بپرس؛ همین را
             * `payments:reconcile` با `RefNum` ِ نگه‌داشته انجام می‌دهد.
             */
            Log::error('[Saman] '.$stage.' exception: '.$e->getMessage());

            throw GatewayUnreachable::transport('saman', $stage, $e->getMessage());
        }

        if ($response->serverError() || $response->json('ResultCode') === null) {
            Log::error('[Saman] '.$stage.' unusable response: HTTP '.$response->status());

            throw GatewayUnreachable::transport('saman', $stage, 'HTTP '.$response->status());
        }

        return $response;
    }

    /**
     * `SettlementIbanInfo` با جمعِ دقیقاً برابر با مبلغ؛ ردیفِ `null` باقی‌مانده را می‌گیرد.
     *
     * @return list<array{IBAN: string, Amount: int, PurchaseId: string}>
     */
    private function settlementInfo(int $total): array
    {
        if ($this->settlement === []) {
            return [];
        }

        if (count($this->settlement) > self::MAX_SETTLEMENTS) {
            throw new \RuntimeException('درگاه سامان بیش از '.self::MAX_SETTLEMENTS.' حساب تسویه نمی‌پذیرد.');
        }

        $fixed = 0;
        foreach ($this->settlement as $row) {
            $fixed += $row['amount'] === null ? 0 : $this->toRial($row['amount']);
        }

        $rows = [];
        foreach ($this->settlement as $row) {
            $share = $row['amount'] === null ? $total - $fixed : $this->toRial($row['amount']);

            if ($share <= 0) {
                throw new \RuntimeException('سهم حساب تسویه معتبر نیست.');
            }

            $rows[] = ['IBAN' => $row['iban'], 'Amount' => $share, 'PurchaseId' => self::NON_GOVERNMENT_PURCHASE_ID];
        }

        if (array_sum(array_column($rows, 'Amount')) !== $total) {
            throw new \RuntimeException('جمع سهم‌های تسویه با مبلغ پرداخت برابر نیست.');
        }

        return $rows;
    }

    /** neo-pg: نشانیِ صفحه‌ی پرداخت در سرآیندِ `X-IPG-Url` می‌آید — فقط اگر https و روی دامنه‌ی خودِ سامان باشد */
    private function paymentPage(Response $response): string
    {
        $url = (string) $response->header('X-IPG-Url');
        $parts = parse_url($url);
        $host = strtolower((string) ($parts['host'] ?? ''));

        if (($parts['scheme'] ?? null) === 'https'
            && preg_match('/(^|\.)(sep\.ir|shaparak\.ir)$/', $host) === 1) {
            return $url;
        }

        return self::PAY_URL;
    }

    private function ownsResNum(GatewayOrder $order, string $resNum): bool
    {
        // «۴۲-k3x9» (این درایور) یا «۴۲» (توکن‌های پیش از ۲۰۲۶-۱۰-۳۱)
        return explode('-', $resNum, 2)[0] === (string) $order->gatewayOrderId();
    }

    /** نمونه‌ی مستند «9120000000» است — بی صفرِ ابتدا */
    private function cellNumber(?string $phone): ?string
    {
        if ($phone === null || $phone === '') {
            return null;
        }

        return (string) preg_replace('/^(\+?98|0)/', '', $phone);
    }

    private function terminal(): string
    {
        return (string) ($this->config['terminal_id'] ?? '');
    }

    private function toRial(float|int|string $amount): int
    {
        // ریالِ آخرِ مبلغِ تومانی (رقمِ اعشار) هم می‌رود؛ گرد کردنِ پیش از ضرب آن را می‌انداخت
        return (int) round((float) $amount * ($this->currency === 'toman' ? 10 : 1));
    }
}
