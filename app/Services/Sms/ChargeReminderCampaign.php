<?php

namespace App\Services\Sms;

use App\Enums\BillStatus;
use App\Enums\NotificationChannelKey;
use App\Enums\PlanTier;
use App\Enums\SmsTemplate;
use App\Exceptions\DomainException;
use App\Models\Bill;
use App\Models\Complex;
use App\Models\SmsCampaign;
use App\Models\Unit;
use App\Models\User;
use App\Services\Subscription\Entitlements;
use App\Support\Jalali;
use App\Support\NotificationPreferences;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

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
 *   ۱. **سهمیه‌ی ماهانه‌ی پلن** («جزئیات ۴»، بندِ ۲): پایه پیامک ندارد، حرفه‌ای ۲ و پیشرفته ۵ بار در ماه، و در هر
 *      روز حداکثر یک بار (`PlanTier::SMS_DAILY_CAP`). یکتاییِ (مجتمع، دوره، شماره)
 *      در دیتابیس؛ نه شمارنده و نه کش، چون هر دو می‌توانند سهمیه‌ی اضافه بدهند.
 *   ۲. **به ساکنین، برای بدهی.** فقط واحدهایی که واقعاً بدهی دارند. ساکنِ
 *      تسویه‌کرده پیامک نمی‌گیرد — وگرنه همان کسی که سرِ وقت پرداخت کرده،
 *      مزاحمت می‌بیند.
 *   ۳. **پس از صدورِ قبض‌ها.** «تمامِ هزینه‌ها» را نمی‌شود مستقیم سنجید (سامانه نمی‌داند مدیر چند فاکتور در جیبش
 *      دارد)، ولی نتیجه‌اش سنجیدنی است: قبضِ دوره باید **صادر شده** باشد؛ پیش از آن مبلغی وجود ندارد که ساکن بپردازد.
 *      ردیفِ «هزینه» شرط نیست: از ۱۶/۱ در مسکونی اصلاً ثبت نمی‌شود و این شرط پیامک را برای همیشه می‌بست (۱۶/۹).
 */
class ChargeReminderCampaign
{
    /** سقفِ گیرنده در یک کارزار — بیش از این باید صف و گزارشِ جدا داشته باشد. */
    private const MAX_RECIPIENTS = 500;

    /** الگوهایی که مبلغ و واحد را سرور از قبضِ واقعی می‌گذارد و گیرنده فقط بدهکار است */
    private const BILLING = [SmsTemplate::ChargeReminder, SmsTemplate::BillIssued, SmsTemplate::OverdueNotice];

    /** متغیرهایی که مدیر پر نمی‌کند */
    private const SERVER_VARIABLES = ['complex', 'unit', 'amount', 'period', 'due'];

    public function __construct(
        private readonly SmsManager $sms,
        private readonly NotificationPreferences $preferences,
        private readonly Entitlements $entitlements,
    ) {}

    /**
     * مصرف و سهمیه‌ی همین ماه برای کارتِ نمای کلی (۱۴/۱۱)؛ بی فهرستِ گیرندگان که `status` می‌سازد.
     *
     * @return array{used: int, label: string}
     */
    public function quotaSummary(Complex $complex): array
    {
        $quota = $this->quota($complex);

        return [
            'used' => $this->sentCount($complex, Jalali::currentPeriod()),
            'label' => Jalali::digits($quota).' بار در ماه',
        ];
    }

    /** سهمیه‌ی ماهانه‌ی همین مجتمع؛ صفر یعنی پلن پیامک ندارد */
    public function quota(Complex $complex): int
    {
        return $this->entitlements->tierFor($complex)->smsReminderQuota();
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
            'quotaRemaining' => max(0, $quota - $this->sentCount($complex, $period)),
            'quotaLabel' => Jalali::digits($quota).' بار در ماه، حداکثر روزی '.Jalali::digits(PlanTier::SMS_DAILY_CAP).' بار',
            'sentToday' => $this->sentToday($complex),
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
            'serviceReady' => ! $this->sms->isLogDriver() || app()->environment('local', 'testing', 'preview'),
            'templates' => array_values(array_map(fn (SmsTemplate $t) => [
                'key' => $t->value,
                'title' => $t->title(),
                'body' => $t->body(),
                'billing' => in_array($t, self::BILLING, true),
                'variables' => collect($t->variables())->except(self::SERVER_VARIABLES)->map(fn (string $label, string $name) => ['name' => $name, 'label' => $label])->values()->all(),
            ], array_filter(SmsTemplate::cases(), fn (SmsTemplate $t) => $t->kind() === 'manager'))),
            'units' => Unit::query()->where('complex_id', $complex->id)->orderByRaw('unit_number + 0, length(unit_number), unit_number')->limit(500)->get(['id', 'unit_number'])
                ->map(fn (Unit $u) => ['value' => $u->id, 'label' => 'واحد '.$u->unit_number])->values()->all(),
            'residents' => User::query()->whereIn('id', DB::table('unit_user')->where('complex_id', $complex->id)->where('is_current', true)->select('user_id'))->where('is_active', true)->orderBy('name')->limit(500)->get(['id', 'first_name', 'last_name', 'name'])
                ->map(fn (User $u) => ['value' => $u->id, 'label' => $u->name])->values()->all(),
        ];
    }

    /**
     * پیش‌نمایشِ یک ارسال (مدیر ۲۶.۲): تعداد، متنِ نمونه و سهمیه‌ای که می‌رود.
     *
     * @param  array<string, mixed>  $spec
     * @return array<string, mixed>
     */
    public function preview(Complex $complex, array $spec): array
    {
        $period = Jalali::currentPeriod();
        $template = SmsTemplate::from($spec['template'] ?? SmsTemplate::ChargeReminder->value);
        $recipients = $this->selected($complex, $period, $template, $spec);
        $reason = $this->blockFor($complex, $period, $template);
        $quota = $this->quota($complex);

        return [
            'recipientCount' => $recipients->count(),
            'preview' => $recipients->isNotEmpty() ? $template->render($this->valuesFor($complex, $recipients->first(), $spec['values'] ?? [])) : null,
            'quotaCost' => 1,
            'quotaRemaining' => max(0, $quota - $this->sentCount($complex, $period)),
            'blockReason' => $reason,
            'canSend' => $reason === null && $recipients->isNotEmpty(),
        ];
    }

    /**
     * ارسالِ یک الگو به یک گروه (د-۸، ۱۴/۲-پ۹): یک واحد از سهمیه، پیش از اولین پیامک. `client_key` کلیکِ دوباره را بی‌اثر می‌کند.
     *
     * @param  array<string, mixed>  $spec
     * @return array{recipients: int, delivered: int, failed: int}
     */
    public function sendTemplate(Complex $complex, User $manager, array $spec): array
    {
        $key = $spec['client_key'] ?? null;
        if ($key !== null && ($done = SmsCampaign::query()->where('complex_id', $complex->id)->where('client_key', $key)->first()) !== null) {
            return ['recipients' => $done->recipients, 'delivered' => $done->delivered, 'failed' => $done->failed];
        }

        $period = Jalali::currentPeriod();
        $template = SmsTemplate::from($spec['template'] ?? SmsTemplate::ChargeReminder->value);
        if ($reason = $this->blockFor($complex, $period, $template)) {
            throw DomainException::invalid($reason, 'sms.not_allowed');
        }

        $values = $spec['values'] ?? [];
        foreach (collect($template->variables())->except(self::SERVER_VARIABLES) as $name => $label) {
            $value = trim((string) ($values[$name] ?? ''));
            if ($value === '') {
                throw ValidationException::withMessages(['values.'.$name => $label.' را بنویسید.']);
            }
            // الگو متنِ آزاد نیست: پیوند و نشانی از راهِ متغیر هم نمی‌رود
            if (preg_match('#(https?://|www\.|\.[a-z]{2,4}(/|$))#iu', $value) === 1) {
                throw ValidationException::withMessages(['values.'.$name => 'لینک در این پیامک مجاز نیست.']);
            }
        }

        $recipients = $this->selected($complex, $period, $template, $spec);
        if ($recipients->isEmpty()) {
            throw DomainException::invalid('این انتخاب گیرنده‌ای ندارد.', 'sms.no_recipients');
        }

        try {
            $campaign = $this->consume($complex, $manager, $recipients->count(), $template->render($this->valuesFor($complex, $recipients->first(), $values)), [
                'template_key' => $template->value,
                'audience_label' => self::audienceLabel($spec['audience'] ?? 'all'),
                'client_key' => $key,
            ]);
        } catch (UniqueConstraintViolationException) {
            throw DomainException::invalid('همین حالا پیامک دیگری فرستاده شد؛ وضعیت را دوباره ببینید.', 'sms.quota_used');
        }

        $delivered = 0;
        $failed = 0;
        foreach ($recipients as $recipient) {
            $ok = $this->sms->sendTemplate((string) $recipient['phone'], $template, $this->valuesFor($complex, $recipient, $values));
            $ok ? $delivered++ : $failed++;
        }
        $campaign->update(['delivered' => $delivered, 'failed' => $failed]);

        return ['recipients' => $recipients->count(), 'delivered' => $delivered, 'failed' => $failed];
    }

    public static function audienceLabel(string $audience): string
    {
        return match ($audience) {
            'owners' => 'همه‌ی مالکان',
            'tenants' => 'همه‌ی مستأجران',
            'units' => 'واحدهای انتخابی',
            'users' => 'افراد انتخابی',
            default => 'همه‌ی ساکنان',
        };
    }

    private function blockFor(Complex $complex, string $period, SmsTemplate $template): ?string
    {
        return in_array($template, self::BILLING, true) ? $this->blockReason($complex, $period) : $this->quotaBlocker($complex, $period);
    }

    /**
     * گیرندگانِ یک انتخاب: همیشه از ساکنانِ جاریِ همین مجتمع، پس شناسه‌ی بیگانه بی‌اثر است.
     *
     * @param  array<string, mixed>  $spec
     * @return Collection<int, array<string, mixed>>
     */
    private function selected(Complex $complex, string $period, SmsTemplate $template, array $spec): Collection
    {
        $audience = $spec['audience'] ?? 'all';
        $unitIds = array_map('intval', $spec['unit_ids'] ?? []);
        $userIds = array_map('intval', $spec['user_ids'] ?? []);

        $keep = function (User $user, int $unitId) use ($audience, $unitIds, $userIds): bool {
            $relation = $user->pivot->relation ?? null;
            $relation = $relation instanceof \BackedEnum ? $relation->value : $relation;

            return match ($audience) {
                'owners' => $relation === 'owner',
                'tenants' => $relation === 'tenant',
                'units' => in_array($unitId, $unitIds, true),
                'users' => in_array($user->id, $userIds, true),
                default => true,
            };
        };
        $allowed = fn (User $user) => $user->is_active && $user->phone && $this->preferences->allows($user, NotificationChannelKey::SmsReminder);

        if (in_array($template, self::BILLING, true)) {
            $bills = Bill::where('complex_id', $complex->id)->where('period', $period)->where('status', '!=', BillStatus::Paid->value)
                ->when($template === SmsTemplate::OverdueNotice, fn ($q) => $q->whereDate('due_date', '<', now(Jalali::zone())->toDateString()))
                ->with(['unit.residents' => fn ($q) => $q->wherePivot('is_current', true)])->get();

            /** @var Collection<int, array<string, mixed>> $rows */
            $rows = $bills->toBase()->flatMap(function (Bill $bill) use ($keep, $allowed, $period) {
                $debt = (float) $bill->total_amount - (float) $bill->paid_amount;
                if ($debt <= 0 || ! $bill->unit) {
                    return [];
                }

                return $bill->unit->residents->filter(fn (User $u) => $allowed($u) && $keep($u, $bill->unit->id))->map(fn (User $u) => [
                    'phone' => (string) $u->phone, 'unit' => $bill->unit->unit_number, 'debt' => $debt, 'user' => $u,
                    'period' => Jalali::periodLabel($period), 'due' => $bill->due_date ? Jalali::date($bill->due_date->toDateString()) : '—',
                ]);
            })->unique('phone')->take(self::MAX_RECIPIENTS)->values();

            return $rows;
        }

        /** @var Collection<int, array<string, mixed>> $rows */
        $rows = Unit::query()->where('complex_id', $complex->id)->with(['residents' => fn ($q) => $q->wherePivot('is_current', true)])->get()->toBase()
            ->flatMap(fn (Unit $unit) => $unit->residents->filter(fn (User $u) => $allowed($u) && $keep($u, $unit->id))->map(fn (User $u) => [
                'phone' => (string) $u->phone, 'unit' => $unit->unit_number, 'debt' => 0.0, 'user' => $u,
            ]))->unique('phone')->take(self::MAX_RECIPIENTS)->values();

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $recipient
     * @param  array<string, mixed>  $values
     * @return array<string, string>
     */
    private function valuesFor(Complex $complex, array $recipient, array $values): array
    {
        return [
            ...array_map(fn ($v) => (string) $v, $values),
            'complex' => $complex->name,
            'unit' => Jalali::digits((string) $recipient['unit']),
            'amount' => Jalali::money($complex->toToman((float) $recipient['debt'])),
            'period' => (string) ($recipient['period'] ?? ''),
            'due' => (string) ($recipient['due'] ?? ''),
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
                'همین حالا پیامک یادآوری دیگری فرستاده شد؛ وضعیت را دوباره ببینید.',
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
            'amount' => Jalali::money($complex->toToman($recipient['debt'])),
        ];
    }

    /**
     * مصرفِ یک واحد از سهمیه (۱۴/۲-پ۹: یک بار ارسالِ یک الگو به یک گروه) — ردیف پیش از اولین پیامک؛ کلیکِ هم‌زمان به قیدِ
     * یکتا می‌خورد و صداکننده `UniqueConstraintViolationException` می‌گیرد.
     */
    public function consume(Complex $complex, User $manager, int $recipients, string $template, array $meta = []): SmsCampaign
    {
        $period = Jalali::currentPeriod();

        return DB::transaction(function () use ($complex, $manager, $recipients, $template, $meta, $period): SmsCampaign {
            // دو مدیر در یک لحظه: دومی پشتِ همین قفل می‌ماند و سهمیه‌ی روز و ماه را دوباره می‌بیند
            Complex::query()->whereKey($complex->id)->lockForUpdate()->first();
            if ($reason = $this->quotaBlocker($complex, $period)) {
                throw DomainException::invalid($reason, 'sms.quota_used');
            }

            return SmsCampaign::create([
                'complex_id' => $complex->id,
                'period' => $period,
                // شماره‌ی بعدی؛ کلیکِ هم‌زمان همین شماره را می‌خواهد و قیدِ یکتا ردش می‌کند
                'sequence' => $this->sentCount($complex, $period) + 1,
                'sent_by' => $manager->id,
                'recipients' => $recipients,
                'template' => $template,
                ...$meta,
            ]);
        }, attempts: 3);
    }

    /** چرا سهمیه‌ی این ماه اجازه نمی‌دهد — یا null؛ برای پیامکی جز یادآوری (دعوت، ۱۴/۵) */
    public function quotaReason(Complex $complex): ?string
    {
        return $this->quotaBlocker($complex, Jalali::currentPeriod());
    }

    /** پلنِ بی‌پیامک، سهمیه‌ی پرشده‌ی ماه یا ارسالِ همین امروز؟ */
    private function quotaBlocker(Complex $complex, string $period): ?string
    {
        $quota = $this->quota($complex);

        if ($quota === 0) {
            return 'ارسال پیامک در پلن حرفه‌ای و پیشرفته باز است.';
        }

        if ($this->sentCount($complex, $period) >= $quota) {
            return 'سهمیه‌ی پیامک '.Jalali::periodLabel($period).' ('.Jalali::digits($quota).' بار در ماه) مصرف شده است.';
        }

        if ($this->sentToday($complex)) {
            return 'امروز یک بار پیامک فرستاده‌اید؛ سهمیه‌ی بعدی را از فردا می‌توانید مصرف کنید.';
        }

        return null;
    }

    /** روز، روزِ تهران است نه سرور */
    private function sentToday(Complex $complex): bool
    {
        return SmsCampaign::where('complex_id', $complex->id)
            ->where('created_at', '>=', now(Jalali::zone())->startOfDay()->setTimezone((string) config('app.timezone')))
            ->count() >= PlanTier::SMS_DAILY_CAP;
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
