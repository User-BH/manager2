<?php

namespace App\Models;

use App\Enums\ExpenseCategory;
use App\Models\Concerns\BelongsToComplex;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property Carbon|null $voided_at ابطال (۱۴/۳؛ سندِ مدیر ۱۵.۲) به‌جای حذف
 * @property int|null $voided_by
 * @property string|null $void_reason
 * @property string $expense_type `App\Enums\ExpenseType` (۱۴/۲)
 * @property string $approval_status `approved` · `pending` · `rejected` (۱۴/۱، د-۳)
 * @property int|null $requested_by
 * @property int|null $decided_by
 * @property Carbon|null $decided_at
 * @property string|null $decision_note
 * @property string|null $type_note نامِ دلخواهِ دسته، فقط برای «سایر»
 * @property string|null $group_id روزهای یک ثبت
 */
class Expense extends Model
{
    /*
     * ⚠️ `SoftDeletes` و نه بستنِ کاملِ حذف (R51).
     *
     * برخلافِ قبض و پرداخت، حذفِ هزینه یک عملیاتِ **مشروع** است: مدیر
     * مبلغی را اشتباه وارد کرده و می‌خواهد پاکش کند. آنچه نباید ممکن
     * باشد، برگشت‌ناپذیر بودنش است.
     *
     * پیش از این `$expense->delete()` رکورد را برای همیشه می‌برد؛
     * سیاهه‌ی ممیزی می‌گفت چه کسی حذف کرده، ولی خودِ مبلغ و شرح رفته
     * بود و فقط با بازیابیِ کلِ بکاپ برمی‌گشت.
     */
    use BelongsToComplex, SoftDeletes;
    use HasFactory;

    protected $fillable = [
        'complex_id', 'title', 'amount', 'category', 'period', 'spend_date',
        'vendor', 'split_method', 'split_config', 'target_units',
        'is_distributed', 'description', 'created_by',
    ];

    /*
     * صفِ تأییدِ هزینه‌ی مدیرِ فرعی (۱۴/۱، د-۳) بازنشسته است: مالی فقط با مدیرِ اصلی است (۱۶/۱) و هر هزینه تأییدشده ثبت
     * می‌شود. ستون و دامنه می‌مانند تا ردیفِ ردشده یا در انتظارِ پیشین به هیچ جمعی نرسد.
     */
    public const APPROVED = 'approved';

    public const PENDING = 'pending';

    public const REJECTED = 'rejected';

    /**
     * دامنه‌ی «فقط تأییدشده» — پیش‌فرضِ **هر** خواندن: مالی، گزارش، قبض، پیامک، جست‌وجو و دستیار. هزینه‌ی در انتظار یا
     * ردشده هیچ اثرِ مالی ندارد تا مدیرِ اصلی تأییدش کند؛ فقط صفِ تأیید و پشتیبان این دامنه را برمی‌دارند.
     */
    public const APPROVAL_SCOPE = 'approved';

    protected static function booted(): void
    {
        // ۱۴/۳: ابطال‌شده هم اثرِ مالی ندارد — همان دامنه، تا هیچ خواندنی از قلم نیفتد
        static::addGlobalScope(self::APPROVAL_SCOPE, fn ($query) => $query->where('expenses.approval_status', self::APPROVED)
            ->whereNull('expenses.voided_at'));
    }

    /** @return BelongsTo<User, $this> */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /** @return BelongsTo<User, $this> */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    protected function casts(): array
    {
        return [
            'decided_at' => 'datetime',
            'voided_at' => 'datetime',
            'amount' => 'decimal:2',
            'category' => ExpenseCategory::class,
            'split_config' => 'array',
            'target_units' => 'array',
            'is_distributed' => 'boolean',
            'spend_date' => 'date',
            'revisions' => 'array',
        ];
    }
}
