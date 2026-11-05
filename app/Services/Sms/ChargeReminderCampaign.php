<?php

namespace App\Services\Sms;

use App\Enums\BillStatus;
use App\Enums\NotificationChannelKey;
use App\Enums\PlanTier;
use App\Enums\SmsTemplate;
use App\Exceptions\DomainException;
use App\Models\Bill;
use App\Models\Complex;
use App\Models\Expense;
use App\Models\SmsCampaign;
use App\Models\User;
use App\Services\Subscription\Entitlements;
use App\Support\Jalali;
use App\Support\NotificationPreferences;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * یادآوریِ پیامکیِ شارژ — تنها پیامکی جز کدِ ورود (R27).
 *
 * ─── قاعده‌ی محصول، کلمه‌به‌کلمه ────────────────────────────────────────────
 * «مدیرِ مجتمع در ماه فقط یک بار سهمیه دارد که ارسالِ پیامک به ساکنین را
 * بزند تا شارژ و بدهی‌شان را بدهند، و زمانی می‌تواند بزند که تمامِ هزینه‌ها
 * را در سامانه وارد کرده باشد.»
 *
 * سه قید در همین جمله است و هر سه اینجا اعمال می‌شوند:
 *
 *   ۱. **ماهی یک بار** — از ۱۴/۱ به سطحِ پلن (د-۲): پایه ۱، حرفه‌ای ۳، پیشرفته بی‌سقفِ
 *      ماهانه با سقفِ فنیِ روزانه (`PlanTier::SMS_DAILY_CAP`). یکتاییِ (مجتمع، دوره، شماره)
 *      در دیتابیس؛ نه شمارنده و نه کش، چون هر دو می‌توانند سهمیه‌ی اضافه بدهند.
 *   ۲. **به ساکنین، برای بدهی.** فقط واحدهایی که واقعاً بدهی دارند. ساکنِ
 *      تسویه‌کرده پیامک نمی‌گیرد — وگرنه همان کسی که سرِ وقت پرداخت کرده،
 *      مزاحمت می‌بیند.
 *   ۳. **پس از ثبتِ هزینه‌ها.** «تمامِ هزینه‌ها» را نمی‌شود مستقیم سنجید
 *      (سامانه نمی‌داند مدیر چند فاکتور در جیبش دارد)، ولی نتیجه‌اش
 *      سنجیدنی است: قبضِ دوره باید **صادر شده** باشد و هزینه‌ای برای آن
 *      دوره ثبت شده باشد. پیش از این دو، مبلغی وجود ندارد که ساکن بپردازد
 *      و پیامک فقط هزینه و بی‌اعتمادی می‌سازد.
 */
class ChargeReminderCampaign
{
    /** سقفِ گیرنده در یک کارزار — بیش از این باید صف و گزارشِ جدا داشته باشد. */
    private const MAX_RECIPIENTS = 500;

    public function __construct(
        private readonly SmsManager $sms,
        private readonly NotificationPreferences $preferences,
        private readonly Entitlements $entitlements,
    ) {}

    /** سهمیه‌ی ماهانه‌ی همین مجتمع؛ null یعنی بی‌سقفِ ماهانه. پلنِ پیشینه‌ی بی سطح همان «ماهی یک بار» ِ پیش از ۱۴/۱ */
    public function quota(Complex $complex): ?int
    {
        $tier = $this->entitlements->tierFor($complex);

        return $tier === null ? 1 : $tier->smsReminderQuota();
    }

    /**
     * وضعیتِ سهمیه و پیش‌نمایشِ گیرندگان.
     *
     * همان چیزی که کنترلر به رابط می‌دهد و همان چیزی که `send()` بررسی
     * می‌کند — یک منبع، تا دکمه‌ای که فعال دیده می‌شود واقعاً کار کند.
     *
     * @return array<string, mixed>
     */
    public function status(Complex $complex): array
    {
        $period = Jalali::currentPeriod();
        $used = $this->usedCampaign($complex, $period);
        $quota = $this->quota($complex);
        $blocker = $this->blockReason($complex, $period);
        $recipients = $this->recipients($complex, $period);

        return [
            'period' => $period,
            'periodLabel' => Jalali::periodLabel($period),
            // «سهمیه تمام شد» — همان شرطی که `blockReason` را می‌سازد، نه «یک بار فرستاده شده»
            'quotaUsed' => $this->quotaBlocker($complex, $period) !== null,
            'quota' => $quota,
            'quotaRemaining' => $quota === null ? null : max(0, $quota - $this->sentCount($complex, $period)),
            'quotaLabel' => $quota === null
                ? 'بی‌محدودیتِ ماهانه، حداکثر '.Jalali::digits(PlanTier::SMS_DAILY_CAP).' بار در روز'
                : Jalali::digits($quota).' بار در ماه',
            'usedAt' => $used ? Jalali::dateTime($used->created_at) : null,
            'usedBy' => $used?->sender?->name,
            'lastRecipients' => $used?->recipients,
            'blockReason' => $blocker,
            'canSend' => $blocker === null,
            'recipientCount' => $recipients->count(),
            'totalDebt' => (float) $recipients->sum('debt'),
            'preview' => $recipients->isNotEmpty()
                ? $this->message($complex, $recipients->first())
                : null,
        ];
    }

    /**
     * ارسال. کلِ کار در یک تراکنش شروع می‌شود تا ردیفِ سهمیه **پیش از**
     * اولین پیامک ثبت شود.
     *
     * ─── چرا ترتیب مهم است ─────────────────────────────────────────────────
     * اگر اول پیامک می‌فرستادیم و بعد ردیف را می‌نوشتیم، یک خطای وسطِ کار
     * یعنی نصفِ ساکنین پیامک گرفته‌اند و سهمیه هم مصرف نشده — پس مدیر
     * دوباره می‌زند و همان‌ها دو بار پیامک می‌گیرند. حالا بدترین حالت این
     * است که سهمیه بسوزد و پیامکی نرود، که خیلی کم‌ضررتر است.
     *
     * @return array<string, mixed>
     */
    public function send(Complex $complex, User $manager): array
    {
        $period = Jalali::currentPeriod();

        if ($reason = $this->blockReason($complex, $period)) {
            throw DomainException::invalid($reason, 'sms.not_allowed');
        }

        $recipients = $this->recipients($complex, $period);

        if ($recipients->isEmpty()) {
            throw DomainException::invalid(
                'هیچ واحد بدهکاری برای ارسال پیامک وجود ندارد.',
                'sms.no_recipients',
            );
        }

        /*
         * ردیفِ سهمیه با `create` و نه `firstOrCreate`: اگر دو مدیر هم‌زمان
         * بزنند، قیدِ یکتای دیتابیس دومی را رد می‌کند و ما آن را به یک پیامِ
         * روشن تبدیل می‌کنیم، نه اینکه بی‌سروصدا دو کارزار بسازیم.
         */
        try {
            $campaign = $this->consume($complex, $manager, $recipients->count(), $this->message($complex, $recipients->first()));
        } catch (UniqueConstraintViolationException) {
            throw DomainException::invalid(
                'همین حالا پیامکِ یادآوریِ دیگری فرستاده شد؛ وضعیت را دوباره ببینید.',
                'sms.quota_used',
            );
        }

        $delivered = 0;
        $failed = 0;

        foreach ($recipients as $recipient) {
            // الگوی «یادآوریِ بدهیِ شارژ» با پترنِ خودش (۱۴، د-۸) — متنِ ثبت‌شده همان `message()` است
            $ok = $this->sms->sendTemplate($recipient['phone'], SmsTemplate::ChargeReminder, $this->values($complex, $recipient));
            $ok ? $delivered++ : $failed++;
        }

        $campaign->update(['delivered' => $delivered, 'failed' => $failed]);

        return [
            'recipients' => $recipients->count(),
            'delivered' => $delivered,
            'failed' => $failed,
        ];
    }

    /**
     * چرا الان نمی‌شود فرستاد — یا `null` اگر می‌شود.
     *
     * پیام برمی‌گرداند و نه `false`، چون مدیر باید بداند **چه کاری** باید
     * بکند تا دکمه فعال شود؛ دکمه‌ی خاموشِ بی‌دلیل فقط تماس با پشتیبانی
     * می‌سازد.
     */
    public function blockReason(Complex $complex, string $period): ?string
    {
        if ($reason = $this->quotaBlocker($complex, $period)) {
            return $reason;
        }

        $hasExpenses = Expense::where('complex_id', $complex->id)
            ->where('period', $period)
            ->exists();

        if (! $hasExpenses) {
            return 'ابتدا هزینه‌های '.Jalali::periodLabel($period).' را در سامانه ثبت کنید.';
        }

        $hasBills = Bill::where('complex_id', $complex->id)
            ->where('period', $period)
            ->exists();

        if (! $hasBills) {
            return 'ابتدا قبض‌های '.Jalali::periodLabel($period).' را صادر کنید.';
        }

        return null;
    }

    /**
     * واحدهای بدهکار و شماره‌ی ساکنِ جاری‌شان.
     *
     * ─── چه کسانی حذف می‌شوند ──────────────────────────────────────────────
     * • واحدی که قبضِ این دوره‌اش تسویه شده،
     * • کاربری که خودش این پیامک را خاموش کرده (R27، تنظیماتِ اعلان)،
     * • و کاربرِ غیرفعال یا بی‌شماره.
     *
     * @return Collection<int, array{phone: string, unit: string, debt: float, user: User}>
     */
    public function recipients(Complex $complex, string $period): Collection
    {
        $bills = Bill::where('complex_id', $complex->id)
            ->where('period', $period)
            ->where('status', '!=', BillStatus::Paid->value)
            ->with(['unit.residents' => fn ($q) => $q->wherePivot('is_current', true)])
            ->get();

        return $bills
            ->flatMap(function (Bill $bill) {
                $debt = (float) $bill->total_amount - (float) $bill->paid_amount;

                if ($debt <= 0 || ! $bill->unit) {
                    return [];
                }

                return $bill->unit->residents
                    ->filter(fn (User $user) => $user->is_active
                        && $user->phone
                        && $this->preferences->allows($user, NotificationChannelKey::SmsReminder))
                    ->map(fn (User $user) => [
                        // صافیِ بالا بی‌شماره را بیرون گذاشته؛ از ۱۳/۱ ستون در نوع هم nullable است
                        'phone' => (string) $user->phone,
                        'unit' => $bill->unit->unit_number,
                        'debt' => $debt,
                        'user' => $user,
                    ]);
            })
            // یک شماره دو بار پیامک نمی‌گیرد، حتی اگر دو واحد داشته باشد
            ->unique('phone')
            ->take(self::MAX_RECIPIENTS)
            ->values();
    }

    /**
     * متنِ پیامک.
     *
     * عمداً کوتاه است: متنِ فارسی یونیکد است و هر ۷۰ کاراکتر یک قبضِ جدا
     * حساب می‌شود، پس هر جمله‌ی اضافه هزینه‌ی واقعی دارد. رقم‌ها فارسی
     * می‌مانند چون گیرنده فارسی‌زبان است.
     *
     * @param  array{unit: string, debt: float}  $recipient
     */
    public function message(Complex $complex, array $recipient): string
    {
        return SmsTemplate::ChargeReminder->render($this->values($complex, $recipient));
    }

    /**
     * متغیرهای الگوی «یادآوریِ بدهیِ شارژ»
     *
     * @param  array{unit: string, debt: float}  $recipient
     * @return array<string, string>
     */
    private function values(Complex $complex, array $recipient): array
    {
        return [
            'complex' => $complex->name,
            'unit' => Jalali::digits($recipient['unit']),
            'amount' => Jalali::money($recipient['debt']),
        ];
    }

    /**
     * مصرفِ یک واحد از سهمیه (۱۴/۲-پ۹: یک بار ارسالِ یک الگو به یک گروه) — ردیف پیش از اولین پیامک؛ کلیکِ هم‌زمان به قیدِ
     * یکتا می‌خورد و صداکننده `UniqueConstraintViolationException` می‌گیرد.
     */
    public function consume(Complex $complex, User $manager, int $recipients, string $template): SmsCampaign
    {
        $period = Jalali::currentPeriod();

        return DB::transaction(fn () => SmsCampaign::create([
            'complex_id' => $complex->id,
            'period' => $period,
            // شماره‌ی بعدی؛ کلیکِ هم‌زمان همین شماره را می‌خواهد و قیدِ یکتا ردش می‌کند
            'sequence' => $this->sentCount($complex, $period) + 1,
            'sent_by' => $manager->id,
            'recipients' => $recipients,
            'template' => $template,
        ]));
    }

    /** چرا سهمیه‌ی این ماه اجازه نمی‌دهد — یا null؛ برای پیامکی جز یادآوری (دعوت، ۱۴/۵) */
    public function quotaReason(Complex $complex): ?string
    {
        return $this->quotaBlocker($complex, Jalali::currentPeriod());
    }

    /** سهمیه‌ی ماهانه یا سقفِ روزانه‌ی «بی‌محدودیت» پر شده؟ */
    private function quotaBlocker(Complex $complex, string $period): ?string
    {
        $quota = $this->quota($complex);

        if ($quota !== null && $this->sentCount($complex, $period) >= $quota) {
            return 'سهمیه‌ی پیامکِ '.Jalali::periodLabel($period).' ('.Jalali::digits($quota).' بار در ماه) مصرف شده است.';
        }

        if ($quota === null && SmsCampaign::where('complex_id', $complex->id)->where('created_at', '>=', now()->startOfDay())
            ->count() >= PlanTier::SMS_DAILY_CAP) {
            return 'سقفِ روزانه‌ی پیامکِ یادآوری امروز مصرف شده است؛ فردا دوباره می‌توانید بفرستید.';
        }

        return null;
    }

    private function sentCount(Complex $complex, string $period): int
    {
        return SmsCampaign::where('complex_id', $complex->id)->where('period', $period)->count();
    }

    /** آخرین ارسالِ همین دوره، برای «چه کسی، کی، به چند نفر» */
    private function usedCampaign(Complex $complex, string $period): ?SmsCampaign
    {
        return SmsCampaign::where('complex_id', $complex->id)
            ->where('period', $period)
            ->with('sender:id,name')
            ->latest('sequence')
            ->first();
    }
}
