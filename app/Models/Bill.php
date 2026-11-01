<?php

namespace App\Models;

use App\Enums\BillStatus;
use App\Models\Concerns\BelongsToComplex;
use App\Models\Concerns\NeverDeleted;
use App\Support\Jalali;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property BillStatus $status
 * @property CarbonInterface|null $due_date
 * @property int $reminders_sent
 * @property CarbonInterface|null $last_reminded_at
 * @property int|null $owner_payer_id مسئولِ سهمِ مالکانه هنگامِ صدور (۱۴/۲؛ سندِ مدیر ۱۱.۸) — تاریخی، جابه‌جا نمی‌شود
 * @property int|null $tenant_payer_id مسئولِ سهمِ مستأجرانه هنگامِ صدور؛ تهی یعنی واحد مستأجر نداشت و مالک همه را می‌پردازد
 * @property CarbonInterface|null $voided_at
 * @property int|null $voided_by
 * @property string|null $void_reason
 * @property string|null $void_total
 * @property string|null $attachment_path
 * @property string|null $attachment_name
 * @property list<array<string, mixed>>|null $breakdown اقلامِ قبض؛ قلمِ جریمه `source_bill_id` ِ قبضِ مبدأ را دارد (۱۴/۲)
 */
class Bill extends Model
{
    /*
     * ⚠️ `NeverDeleted`: این رکورد ویرایش می‌شود ولی هرگز حذف نه (R51).
     *
     * هیچ عملیاتِ کاربریِ مشروعی به‌نامِ «حذفِ قبض» یا «حذفِ پرداخت»
     * وجود ندارد — اصلاح با تغییرِ مبلغ یا وضعیت انجام می‌شود. تا
     * پیش از این هیچ سدی نبود و یک `->delete()` در کدِ آینده
     * می‌توانست تاریخچه‌ی مالی را ببرد.
     */
    use BelongsToComplex, NeverDeleted;
    use HasFactory;

    protected $fillable = [
        'complex_id', 'unit_id', 'period', 'owner_amount', 'tenant_amount',
        'base_amount', 'penalty_amount', 'discount_amount', 'total_amount',
        'paid_amount', 'status', 'due_date', 'paid_at', 'issued_at', 'breakdown', 'last_reminded_at',
    ];

    /**
     * هر ذخیره‌ی قبض کشِ بدهیِ واحد را از قبض‌ها می‌شمارد (مرحلهٔ ۱۰ · فاز ۱۳؛ بندِ ۱۰۵).
     *
     * پیش‌تر فقط `syncStatus()` این کار را می‌کرد؛ قبضی که بی آن ذخیره می‌شد کش را کهنه می‌گذاشت. حالا ناوردایی به
     * خودِ ذخیره بسته است، نه به یادِ فراخواننده.
     */
    protected static function booted(): void
    {
        static::saved(function (Bill $bill): void {
            if ($bill->relationLoaded('unit') && $bill->unit !== null) {
                $bill->unit->recalculateBalance();

                return;
            }
            Unit::recalculateBalanceFor((int) $bill->unit_id);
        });
    }

    protected function casts(): array
    {
        return [
            'owner_amount' => 'decimal:2',
            'tenant_amount' => 'decimal:2',
            'base_amount' => 'decimal:2',
            'penalty_amount' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'total_amount' => 'decimal:2',
            'paid_amount' => 'decimal:2',
            'status' => BillStatus::class,
            'due_date' => 'date',
            'paid_at' => 'date',
            'issued_at' => 'datetime',
            'voided_at' => 'datetime',
            'void_total' => 'decimal:2',
            'last_reminded_at' => 'datetime',
            'breakdown' => 'array',
        ];
    }

    /**
     * قبض‌هایی که این ساکن حقِ دیدنشان را دارد — **فقط دوره‌های خودش**
     * (مرحلهٔ ۹ · فاز ۶، F4).
     *
     * ─── 🔴 چه چیزی لو می‌رفت ─────────────────────────────────────────────
     * فهرست و جزئیاتِ قبض از «واحدهای جاریِ کاربر» خوانده می‌شد، بی هیچ مرزِ
     * زمانی. مستأجرِ تازه همه‌ی قبض‌های گذشته‌ی واحد را می‌دید — با پرداخت‌ها،
     * روش و تاریخِ پرداختِ مستأجرِ قبلی. تصمیمِ کارفرما: ساکنِ تازه به سابقه و
     * داده‌ی خصوصیِ ساکنِ قبلی دسترسی ندارد.
     *
     * حالا هر قبض فقط وقتی دیده می‌شود که دوره‌اش (`YYYY-MM` ِ شمسی) در بازه‌ی
     * یکی از دوره‌های سکونتِ همین کاربر روی همان واحد باشد. دوره‌ی بی‌تاریخِ
     * شروع (داده‌ی پیش از R26) مرزی ندارد.
     *
     * `$includePast`: دوره‌های بسته‌شده‌ی خودش هم (برای دیدن و پرداختِ قبضِ
     * خودش پس از جابه‌جایی در همان مجتمع)؛ فهرستِ «قبض‌های من» فقط جاری‌ها.
     *
     * @param  Builder<Bill>  $query
     */
    public function scopeVisibleToResident(Builder $query, User $user, bool $includePast = false): void
    {
        $tenures = UnitTenure::query()
            ->where('user_id', $user->id)
            ->when(! $includePast, fn ($q) => $q->where('is_current', true))
            ->get(['unit_id', 'start_date', 'end_date']);

        if ($tenures->isEmpty()) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->where(function (Builder $outer) use ($tenures): void {
            foreach ($tenures as $tenure) {
                $outer->orWhere(function (Builder $q) use ($tenure): void {
                    $q->where('unit_id', $tenure->unit_id);

                    if ($tenure->start_date) {
                        $q->where('period', '>=', Jalali::period($tenure->start_date));
                    }
                    if ($tenure->end_date) {
                        $q->where('period', '<=', Jalali::period($tenure->end_date));
                    }
                });
            }
        });
    }

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /**
     * تاریخچه‌ی تغییرات (۱۴/۲)
     *
     * @return HasMany<BillEvent, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(BillEvent::class)->orderBy('id');
    }

    /** @return HasMany<Payment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /* ── مسئولِ پرداخت (۱۴/۲؛ سندِ مدیر ۱۱.۸) ─────────────────────────────────── */

    /**
     * سهمی که این حساب مسئولِ پرداختش است: مالک سهمِ مالکانه را، مستأجرِ هنگامِ صدور بقیه را (مستأجرانه، جریمه، منهای
     * تخفیف). واحدِ بی مستأجر: مالک همه را. قبضِ پیشینِ بی مسئولِ ثبت‌شده: هر ساکنی که قبض را می‌بیند (رفتارِ پیش از ۱۴/۲).
     */
    public function shareOf(User $user): float
    {
        $total = (float) $this->total_amount;

        if ($this->owner_payer_id === null && $this->tenant_payer_id === null) {
            return $total;
        }

        $owner = min($total, (float) $this->owner_amount);
        $tenant = max(0, $total - $owner);
        $share = 0.0;

        if ($user->id === $this->owner_payer_id) {
            $share += $this->tenant_payer_id === null ? $total : $owner;
        }
        if ($user->id === $this->tenant_payer_id) {
            $share += $tenant;
        }

        return round(min($total, $share), 2);
    }

    /** آنچه این حساب برای همین قبض پرداخت کرده و تأیید شده (تخصیصِ پرداخت‌های موفقِ خودش) */
    public function paidBy(User $user): float
    {
        return round((float) PaymentAllocation::withoutGlobalScopes()
            ->join('payments', 'payments.id', '=', 'payment_allocations.payment_id')
            ->where('payment_allocations.bill_id', $this->id)
            ->where('payments.user_id', $user->id)
            ->where('payments.status', 'success')
            ->sum('payment_allocations.amount'), 2);
    }

    /** مانده‌ی سهمِ همین حساب — مبلغِ پرداختِ اینترنتی و سقفِ رسید از همین، نه از کلِ قبض */
    public function dueFor(User $user): float
    {
        return round(max(0, min($this->remaining(), $this->shareOf($user) - $this->paidBy($user))), 2);
    }

    /** «مسئولِ پرداختِ این قبض» برای نمایش به کسی که سهمی ندارد */
    public function responsibleLabel(): ?string
    {
        if ($this->tenant_payer_id !== null && $this->owner_payer_id !== null && $this->tenant_payer_id !== $this->owner_payer_id) {
            return 'سهمِ مالکانه با مالک و سهمِ مستأجرانه با مستأجر';
        }

        return match (true) {
            $this->tenant_payer_id !== null => 'مستأجر',
            $this->owner_payer_id !== null => 'مالک',
            default => null,
        };
    }

    public function isVoid(): bool
    {
        return $this->status === BillStatus::Void;
    }

    public function remaining(): float
    {
        return max(0, (float) $this->total_amount - (float) $this->paid_amount);
    }

    /** وضعیت را از پرداخت‌شده می‌سازد؛ کشِ واحد را رویدادِ `saved` به‌روز می‌کند. */
    public function syncStatus(): void
    {
        // ابطال‌شده با پرداخت عوض نمی‌شود (۱۴/۲)
        if ($this->status === BillStatus::Void) {
            $this->save();

            return;
        }

        $remaining = $this->remaining();

        if ($remaining <= 0 && (float) $this->total_amount > 0) {
            $this->status = BillStatus::Paid;
            $this->paid_at ??= now();
        } elseif ((float) $this->paid_amount > 0) {
            $this->status = BillStatus::Partial;
        } else {
            $this->status = BillStatus::Unpaid;
        }

        $this->save();
    }
}
