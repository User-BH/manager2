<?php

namespace App\Models;

use App\Casts\EncryptedJson;
use App\Enums\ComplexType;
use App\Models\Concerns\KeepsHistory;
use App\Support\DemoData;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property ComplexType $type
 * @property array<string, mixed>|null $details فیلدهای بی‌ستونِ `InformationForms::complex` (۱۶/۵)
 * @property int|null $units_purchased ظرفیتِ امروز (۱۶/۱؛ ت-۲) — فقط سرویسِ خرید و ویرایشِ تعدادِ واحد؛ null = پیش از این مرحله
 * @property array<string, mixed>|null $settings
 * @property array<string, mixed>|null $gateway_config
 * @property string|null $join_code
 * @property Carbon|null $join_code_created_at
 * @property string|null $invite_code
 * @property Carbon|null $invite_code_created_at
 * @property Carbon|null $invites_history_cleared_at
 * @property Carbon|null $requests_history_cleared_at
 * @property list<string>|null $facilities
 * @property Carbon|null $information_completed_at
 * @property string|null $brand_name
 * @property string|null $province
 * @property string|null $city
 * @property string|null $postal_code
 * @property string|null $latitude
 * @property string|null $longitude
 * @property string|null $description
 * @property string|null $structure
 * @property string|null $common_areas
 * @property string|null $facilities_other
 * @property string|null $board
 * @property string|null $response_hours
 * @property string|null $emergency_info
 * @property Carbon|null $closed_at نخستین مدیر حذفش کرده (`ComplexClosure`)؛ دیگر باز نمی‌شود
 * @property bool $is_demo نشانگرِ سمتِ سرورِ مجتمعِ آزمایشی (۱۳/۱)؛ فقط seeder ِ Preview می‌نویسد، نه در `fillable`
 */
class Complex extends Model
{
    // مجتمع تعلیق می‌شود، هرگز حذف نه (۱۰/۱۴؛ بندِ ۷۹)
    use HasFactory, KeepsHistory;

    protected $fillable = [
        'name', 'slug', 'type', 'address', 'phone', 'currency',
        'messenger_enabled', 'good_payer_enabled', 'good_payer_config',
        'payment_gateway', 'gateway_config',
        'charge_due_day', 'penalty_enabled', 'penalty_type', 'penalty_value', 'penalty_grace_days',
        'settings', 'is_active',
        // تعلیق (R29) — بدونِ اینها `update()` بی‌صدا نادیده‌شان می‌گیرد
        'suspended_at', 'suspension_reason',
    ];

    /**
     * کدِ QR ِ ورودِ عمومی (مرحلهٔ ۱۰ · فاز ۵) فقط از `GET join-link` به مدیرِ همین مجتمع می‌رسد —
     * نه در تنظیماتِ مجتمع برای هر عضو، نه در فهرستِ ادمینِ کل، نه در پشتیبانِ خروجی. نوشتنش هم فقط
     * از `PublicJoinLink` (عمداً در `$fillable` نیست).
     */
    /**
     * `fund_balance` ستونی مرده است (مرحلهٔ ۱۰ · فاز ۱۳؛ بندِ ۲): هیچ کدی نمی‌نویسدش و موجودیِ صندوق از دفتر حساب
     * می‌شود (`ReportService::fundBalance` = پرداخت‌های موفق + درآمد − هزینه). پنهان است تا هیچ پاسخی عددِ دومی
     * برای «موجودیِ صندوق» نشان ندهد؛ حذفِ ستون برگشتِ دقیقِ مهاجرت را روی SQLite می‌شکست.
     */
    protected $hidden = ['join_code', 'invite_code', 'fund_balance'];

    protected function casts(): array
    {
        return [
            'type' => ComplexType::class,
            'units_purchased' => 'integer',
            'details' => 'array',
            'messenger_enabled' => 'boolean',
            'good_payer_enabled' => 'boolean',
            'good_payer_config' => 'array',
            /*
             * ⚠️ رمزشده روی دیسک (R55 / رفعِ M-01).
             *
             * این ستون رمز و شناسه‌ی درگاهِ بانکی را نگه می‌دارد. تا پیش
             * از این `'array'` بود، یعنی متنِ ساده — و هر نشتِ دیتابیس
             * مستقیماً به اعتبارنامه‌ی زنده‌ی بانکی تبدیل می‌شد.
             *
             * `EncryptedJson` عمداً **تحمل‌پذیر** است: ردیف‌های سادهٔ
             * قدیمی را هم می‌خواند و همیشه رمزشده می‌نویسد.
             */
            'gateway_config' => EncryptedJson::class,
            'settings' => 'array',
            'penalty_enabled' => 'boolean',
            'penalty_value' => 'decimal:2',
            'is_active' => 'boolean',
            'suspended_at' => 'datetime',
            'closed_at' => 'datetime',
            'join_code_created_at' => 'datetime',
            'invite_code_created_at' => 'datetime',
            'invites_history_cleared_at' => 'datetime',
            'requests_history_cleared_at' => 'datetime',
            // «اطلاعاتِ مجتمع» (مرحلهٔ ۱۰ · فاز ۷)
            'facilities' => 'array',
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'information_completed_at' => 'datetime',
            'is_demo' => 'boolean',
        ];
    }

    /**
     * مجتمع‌های عملیاتی — بی دادهٔ آزمایشی («داشبورد های آزمایشی» بندِ ۴.۲)؛ فهرست و آمارِ سوپر ادمین به‌طورِ
     * پیش‌فرض از همین می‌خوانند.
     *
     * @param  Builder<Complex>  $query
     * @return Builder<Complex>
     */
    public function scopeOperational(Builder $query): Builder
    {
        return $query->where('complexes.is_demo', false);
    }

    /**
     * مجتمع‌های سمتِ همین سوپر ادمین: واقعی یا آزمایشی (`DemoData::seenBy`)
     *
     * @param  Builder<Complex>  $query
     * @return Builder<Complex>
     */
    public function scopeSeenBy(Builder $query, User $viewer): Builder
    {
        return $query->where('complexes.is_demo', DemoData::seenBy($viewer));
    }

    /**
     * مجتمعی که حسابِ آزمایشی می‌سازد نشانگرِ آزمایشی می‌گیرد («حفره ها۲»، بندِ ۱۸.۵) — از نشانگرِ سمتِ سرورِ خودِ
     * حساب، نه از ورودیِ درخواست؛ `is_demo` هنوز `fillable` نیست.
     */
    public function markDemoIf(?User $creator): void
    {
        if ($creator?->is_demo && ! $this->is_demo) {
            $this->forceFill(['is_demo' => true])->save();
        }
    }

    /** @return HasMany<Building, $this> */
    /**
     * حسابِ تسویه‌ی تسهیم (۲۰۲۶-۱۰-۳۱)
     *
     * @return HasOne<SettlementAccount, $this>
     */
    public function settlementAccount(): HasOne
    {
        return $this->hasOne(SettlementAccount::class);
    }

    public function buildings(): HasMany
    {
        return $this->hasMany(Building::class);
    }

    /** @return HasMany<Unit, $this> */
    public function units(): HasMany
    {
        return $this->hasMany(Unit::class);
    }

    /**
     * اعضای **فعالِ** مجتمع، از عضویت (مرحلهٔ ۱۰ · فاز ۳) — نه از زمینه‌ی فعالِ حساب‌ها:
     * عضوی که الان در مجتمعِ دیگری کار می‌کند همچنان عضوِ این‌جاست (شمارش، بکاپِ مجتمع).
     *
     * @return BelongsToMany<User, $this>
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'complex_memberships')
            ->wherePivot('status', ComplexMembership::ACTIVE)
            ->withPivot('role');
    }

    /** @return HasMany<Expense, $this> */
    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }

    /** @return HasMany<Income, $this> */
    public function incomes(): HasMany
    {
        return $this->hasMany(Income::class);
    }

    /** @return HasMany<Bill, $this> */
    public function bills(): HasMany
    {
        return $this->hasMany(Bill::class);
    }

    /** @return HasMany<Payment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /** @return HasMany<Announcement, $this> */
    public function announcements(): HasMany
    {
        return $this->hasMany(Announcement::class);
    }

    /** @return HasMany<Message, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    /** مبلغِ ریالی به واحدِ پولِ این مجتمع — اجاره‌بها و قرارداد همیشه به ریال نوشته می‌شوند (۱۶/۹) */
    public function fromRial(int $rial): int
    {
        return $this->currency === 'rial' ? $rial : intdiv($rial, 10);
    }

    /** یک واحدِ پولِ این مجتمع چند ریال است؛ فرم‌های ریالی با همین به نمایشِ درست می‌رسند */
    public function rialRate(): int
    {
        return $this->currency === 'rial' ? 1 : 10;
    }

    /** مبلغِ پیامک، همیشه به ریال («جزئیات ۵»، بندِ ۸) */
    public function toRial(float $amount): int
    {
        return (int) round($amount * $this->rialRate());
    }

    public function currencyLabel(): string
    {
        return $this->currency === 'rial' ? 'ریال' : 'تومان';
    }
}
