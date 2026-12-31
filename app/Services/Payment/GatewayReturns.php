<?php

namespace App\Services\Payment;

use App\Models\AdOrder;
use App\Models\CheckoutIntent;
use App\Models\Payment;
use App\Models\Subscription;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * کال‌بکِ یکتای همه‌ی پرداخت‌ها — `/payment/callback` (۲۰۲۶-۱۲-۳۱).
 *
 * درگاه یک نشانیِ بازگشتِ ثابت می‌خواهد، ولی چهار چیز با پولِ آنلاین خریده می‌شود: قبض، جای تبلیغ، تمدید یا افزایشِ واحد،
 * و مجتمعِ تازه. شناسه در نشانی نیست؛ سفارش از روی آنچه بانک عیناً برمی‌گرداند پیدا می‌شود:
 *
 * • سامان: `ResNum` که خودمان ساخته‌ایم — «نوع + شماره - زمان - امضا»، مثلِ `B42-mjv0k3x9-1a2b3c4d5e`؛
 * • زرین‌پال (`Authority`)، ملت (`RefId`) و سندباکس (`ref`): مرجعی که خودِ درگاه در گامِ اول داده و روی سفارش نشسته.
 *
 * ─── چرا نوع ───────────────────────────────────────────────────────────────
 * شماره‌ی چهار جدول هر کدام از ۱ شروع می‌شود: روی یک ترمینال، «۴۲» هم قبض است هم اشتراک. بی نوع، رسیدِ قبض به خریدِ
 * پلنِ هم‌شماره و هم‌مبلغ می‌چسبید.
 *
 * ─── چرا امضا ──────────────────────────────────────────────────────────────
 * بازگشت از مرورگر می‌آید و نشست ندارد. بی امضا، هر کسی با شمردنِ شماره‌ها و `State=Failed` پرداختِ در جریانِ دیگران را
 * ناموفق می‌کرد. امضا به‌جای ستونِ تازه است تا توکنِ قدیمیِ همان سفارش (تبِ دیگر) هم شناخته شود.
 */
final class GatewayReturns
{
    /**
     * قصدِ خرید اول: اشتراکی که از آن ساخته می‌شود همان مرجعِ درگاه را می‌گیرد، و بازگشتِ دوباره باید به خودِ خرید برسد.
     *
     * @var array<string, class-string<Model&GatewayOrder>>
     */
    private const KINDS = [
        'C' => CheckoutIntent::class,
        'B' => Payment::class,
        'A' => AdOrder::class,
        'S' => Subscription::class,
    ];

    /**
     * نشانیِ ثابتی که نزدِ درگاه ثبت می‌شود. روی Production از `APP_URL`، نه از دامنه‌ی درخواست: کاربری که با `www` آمده
     * هم باید با همان نشانیِ ثبت‌شده به بانک برود.
     */
    public static function url(): string
    {
        return app()->environment('production')
            ? rtrim((string) config('app.url'), '/').route('gateway.return', absolute: false)
            : route('gateway.return');
    }

    /** شماره‌ی خریدِ یکتا برای هر درخواستِ توکن (سامان، بندِ ۱) */
    public static function reservation(GatewayOrder $order): string
    {
        $kind = array_search($order::class, self::KINDS, true);
        if ($kind === false || ! $order instanceof Model) {
            throw new LogicException('سفارش ناشناخته برای درگاه: '.$order::class);
        }
        $body = $kind.$order->getKey().'-'.base_convert((string) (int) (microtime(true) * 1000), 10, 36);

        return $body.'-'.self::sign($body);
    }

    /** آیا این `ResNum` را ما برای همین سفارش ساخته‌ایم؟ */
    public static function owns(GatewayOrder $order, string $reservation): bool
    {
        [$class, $id] = self::parse($reservation) ?? [null, null];

        return $order instanceof Model && $class === $order::class && $id === (int) $order->getKey();
    }

    /**
     * سفارشِ این بازگشت؛ `null` یعنی چیزی که ما فرستاده باشیم نیست.
     *
     * @param  array<string, mixed>  $callback
     */
    public static function resolve(array $callback): (GatewayOrder&Model)|null
    {
        $text = fn (string $key): string => is_string($callback[$key] ?? null) ? trim($callback[$key]) : '';

        if ($text('ResNum') !== '') {
            [$class, $id] = self::parse($text('ResNum')) ?? [null, null];

            return $class === null ? null : $class::query()->withoutGlobalScopes()->find($id);
        }

        foreach (['Authority' => 'zarinpal', 'RefId' => 'mellat', 'ref' => 'fake'] as $key => $gateway) {
            if ($text($key) !== '') {
                return self::byReference($gateway, $text($key));
            }
        }

        return null;
    }

    private static function byReference(string $gateway, string $reference): (GatewayOrder&Model)|null
    {
        foreach (self::KINDS as $class) {
            $column = $class === CheckoutIntent::class ? 'authority' : 'ref_id';
            $order = $class::query()->withoutGlobalScopes()->where('gateway', $gateway)->where($column, $reference)->latest('id')->first();
            if ($order !== null) {
                return $order;
            }
        }

        return null;
    }

    /** @return array{0: class-string<Model&GatewayOrder>, 1: int}|null */
    private static function parse(string $reservation): ?array
    {
        if (preg_match('/^(([A-Z])(\d{1,18})-[0-9a-z]+)-([0-9a-f]+)$/', $reservation, $part) !== 1
            || ! isset(self::KINDS[$part[2]])
            || ! hash_equals(self::sign($part[1]), $part[4])) {
            return null;
        }

        return [self::KINDS[$part[2]], (int) $part[3]];
    }

    private static function sign(string $body): string
    {
        return substr(hash_hmac('sha256', 'gateway-reservation|'.$body, (string) config('app.key')), 0, 16);
    }
}
