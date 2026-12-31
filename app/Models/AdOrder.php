<?php

namespace App\Models;

use App\Models\Concerns\BelongsToComplex;
use App\Models\Concerns\NeverDeleted;
use App\Services\Payment\GatewayOrder;
use App\Services\Payment\GatewayReturns;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * یک پرداختِ رزروِ جای تبلیغ: از درگاه، یا کارت‌به‌کارت با رسید. فایل‌های رسید در `complex_files` اند (`ComplexFile::AD_RECEIPT`).
 *
 * @property int $id
 * @property string $public_id
 * @property int $complex_id
 * @property int $ad_reservation_id
 * @property int|null $user_id
 * @property string $method
 * @property string $status
 * @property int $amount_rial
 * @property string|null $gateway
 * @property string|null $ref_id
 * @property string|null $gateway_receipt
 * @property string|null $tracking_code
 * @property CarbonInterface|null $paid_on
 * @property string|null $description
 * @property Carbon|null $paid_at
 * @property Carbon|null $reviewed_at
 * @property string|null $review_note
 * @property string|null $refund_state
 * @property Carbon|null $refunded_at
 * @property string|null $refund_note
 * @property Carbon|null $created_at
 * @property-read Complex $complex
 * @property-read AdReservation|null $reservation
 * @property-read User|null $user
 */
class AdOrder extends Model implements GatewayOrder
{
    use BelongsToComplex, NeverDeleted;

    public const ONLINE = 'online';

    public const RECEIPT = 'receipt';

    public const PENDING = 'pending';

    public const SUCCESS = 'success';

    public const FAILED = 'failed';

    public const REJECTED = 'rejected';

    public const REFUND_DUE = 'due';

    public const REFUND_DONE = 'done';

    /** شماره‌ی سفارشِ بانک با `payments` روی یک ترمینال است؛ این دو بازه هرگز به هم نمی‌رسند */
    private const ORDER_BASE = 7_000_000_000;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['amount_rial' => 'integer', 'paid_on' => 'date', 'paid_at' => 'datetime', 'reviewed_at' => 'datetime', 'refunded_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::creating(function (AdOrder $order): void {
            // نشانیِ بازگشت از بانک حدس‌زدنی نیست
            $order->public_id ??= (string) Str::ulid();
        });
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    /** @return BelongsTo<AdReservation, $this> */
    public function reservation(): BelongsTo
    {
        return $this->belongsTo(AdReservation::class, 'ad_reservation_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function gatewayOrderId(): int
    {
        return self::ORDER_BASE + $this->id;
    }

    /** درگاه مبلغ را به واحدِ پولِ مجتمع می‌خواهد */
    public function gatewayAmount(): float
    {
        return $this->complex->currency === 'rial' ? (float) $this->amount_rial : $this->amount_rial / 10;
    }

    public function gatewayCallbackUrl(): string
    {
        return GatewayReturns::url();
    }

    public function gatewayPayerPhone(): ?string
    {
        return $this->user?->phone;
    }

    public function gatewayDescription(): string
    {
        return 'رزرو فضای تبلیغاتی';
    }

    public function gatewayRefId(): ?string
    {
        return $this->ref_id;
    }

    public function markGatewayRequested(string $gateway, string $refId): void
    {
        $this->forceFill(['gateway' => $gateway, 'ref_id' => $refId])->save();
    }

    public function rememberGatewayReceipt(string $receipt): void
    {
        $this->forceFill(['gateway_receipt' => $receipt])->save();
    }

    public function gatewayReceipt(): ?string
    {
        return $this->gateway_receipt;
    }

    public function gatewayCreatedAt(): ?\DateTimeInterface
    {
        return $this->created_at;
    }
}
