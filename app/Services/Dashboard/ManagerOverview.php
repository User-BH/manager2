<?php

namespace App\Services\Dashboard;

use App\Enums\BillStatus;
use App\Enums\CaseKind;
use App\Enums\Feature;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Models\AdBooking;
use App\Models\AdSpace;
use App\Models\Bill;
use App\Models\BillBatch;
use App\Models\Complex;
use App\Models\ComplexInvitation;
use App\Models\ContractTerm;
use App\Models\Payment;
use App\Models\Unit;
use App\Models\UnitRent;
use App\Models\User;
use App\Services\Account\ComplexMembers;
use App\Services\Account\ManagerAuthority;
use App\Services\Completion\CompletionPolicy;
use App\Services\Operations\AdSpaceDesk;
use App\Services\Operations\CaseDesk;
use App\Services\Operations\OperationsDesk;
use App\Services\Operations\ServiceSchedule;
use App\Services\Payment\GatewayManager;
use App\Services\ReportService;
use App\Services\Sms\ChargeReminderCampaign;
use App\Services\Subscription\Entitlements;
use App\Services\Subscription\PlanGate;
use App\Support\Jalali;
use App\Support\Notifications;

/**
 * شانزده کارتِ نمای کلیِ مدیر (۱۴/۱۱؛ سندِ مدیر ۳–۳.۴).
 *
 * مدیرِ فرعی بی مجوزِ یک بخش فقط کارتِ «دسترسی ندارید» می‌بیند و برای آن کارت هیچ کوئریِ داده‌ای اجرا نمی‌شود.
 * قابلیتِ بیرونِ پلن هم با همان «در پلنِ شما نیست»؛ قفل در خودِ مسیرها است و این فقط نمایش است.
 */
class ManagerOverview extends OverviewBuilder
{
    public function __construct(
        OperationsDesk $desk,
        ServiceSchedule $schedule,
        CaseDesk $cases,
        private readonly ManagerAuthority $authority,
        private readonly Entitlements $entitlements,
        private readonly PlanGate $plans,
        private readonly GatewayManager $gateways,
        private readonly ChargeReminderCampaign $campaign,
        private readonly CompletionPolicy $completion,
    ) {
        parent::__construct($desk, $schedule, $cases);
    }

    /** @return list<array<string, mixed>> */
    public function cards(Complex $complex, User $user): array
    {
        $report = new ReportService($complex);
        $period = Jalali::currentPeriod();
        $primary = $user->isSuperAdmin() || $this->authority->isPrimary($user, $complex->id);
        // مالی، ساکنین، دعوت و پیامک فقط با مدیرِ اصلی است (۱۶/۱)؛ مدیرِ فرعی هفت مجوزِ عملیاتی دارد
        $finance = $primary;

        /*
         * کارتِ قابلیتی که به نوعِ این مجتمع عرضه نمی‌شود (ماتریسِ ۱۶: هزینه و درآمد فقط تجاری؛ صندوق بازنشسته، ت-۱)
         * اصلاً نمی‌آید — «در پلنِ فعلی نیست» با پیوندِ خرید وعده‌ای می‌داد که هیچ پلنی وفا نمی‌کند.
         */
        return array_values(array_filter([
            $this->section('notices', 'اعلان‌های مهم', true, fn () => $this->notices($user)),
            $this->section('plan', 'پلن و اشتراک', $primary, fn () => $this->plan($complex)),
            $this->section('managers', 'مدیران مجتمع', true, fn () => $this->managers($complex)),
            $this->section('bills', 'قبوض و شارژهای باز', $primary, fn () => $this->bills($complex, $report)),
            $this->section('rent', 'اجاره‌بها', $finance, fn () => $this->rent($complex, $period), Feature::Rent, $complex, $primary),
            $this->section('expenses', 'هزینه‌ها', $finance, fn () => $this->card('expenses', 'هزینه‌ها', '/expenses', [
                ['label' => Jalali::periodLabel($period), 'value' => $this->money($complex, $report->monthlyExpense($period))],
            ]), Feature::Expenses, $complex, $primary),
            $this->section('incomes', 'درآمدها', $finance, fn () => $this->card('incomes', 'درآمدها', '/incomes', [
                ['label' => Jalali::periodLabel($period), 'value' => $this->money($complex, $report->monthlyIncome($period))],
            ]), Feature::Incomes, $complex, $primary),
            $this->section('payments', 'بررسی پرداخت‌ها', $primary, fn () => $this->payments($complex)),
            $this->section('services', 'سرویس‌های دوره‌ای', true, fn () => $this->servicesCard($complex, true)),
            $this->section('guards', 'نگهبانی روز جاری', true, fn () => ['title' => 'نگهبانی روز جاری'] + $this->guardCard($complex, true)),
            $this->section('incidents', 'خسارات و حوادث', true, fn () => $this->casesCard(CaseKind::Incident, $complex, $user, true), Feature::Incidents, $complex, $primary),
            $this->section('complaints', 'شکایات', true, fn () => $this->casesCard(CaseKind::Complaint, $complex, $user, true), Feature::Complaints, $complex, $primary),
            $this->section('amenities', 'رزرو مشاعات', true, fn () => $this->amenitiesCard($complex, $user, true), Feature::Amenities, $complex, $primary),
            $this->section('contracts', 'قراردادها', $primary, fn () => $this->contracts($complex), Feature::Contracts, $complex, $primary),
            $this->section('ad-spaces', 'فضاهای تبلیغاتی', $primary, fn () => $this->adSpaces($complex), Feature::AdSpaces, $complex, $primary),
            $this->section('join-requests', 'درخواست‌های عضویت', $primary, fn () => $this->joinRequests($complex)),
            $this->section('information', 'اطلاعات مجتمع', true, fn () => $this->information($complex)),
            $this->section('bank', 'اطلاعات بانکی', $primary, fn () => $this->bank($complex)),
            $this->section('sms', 'سهمیه‌ی پیامک', $primary, fn () => $this->sms($complex), Feature::Sms, $complex, $primary),
            $this->section('messenger', 'پیام‌رسان', true, fn () => $this->card('messenger', 'پیام‌رسان', '/messenger', [
                ['label' => 'پیام خوانده‌نشده', 'value' => $this->count(Notifications::messengerUnread($user))],
            ])),
        ]));
    }

    /**
     * @param  callable(): array<string, mixed>  $build
     * @return array<string, mixed>|null null = این قابلیت به نوعِ این مجتمع عرضه نمی‌شود
     */
    private function section(string $key, string $title, bool $allowed, callable $build, ?Feature $feature = null, ?Complex $complex = null, bool $primary = false): ?array
    {
        if (! $this->wanted($key) || ($feature !== null && $complex !== null && ! $feature->availableFor($complex->type))) {
            return null;
        }
        if (! $allowed) {
            return $this->notice($key, $title, self::DENIED, 'دسترسی به این بخش به شما داده نشده است.');
        }
        if ($feature !== null && ! $this->entitlements->allows($complex, $feature)) {
            return $this->notice($key, $title, self::PLAN, 'پلن فعلی مجتمع این بخش را ندارد.', $primary ? '/account' : null);
        }

        return $this->guarded($key, $title, $build);
    }

    /** @return array<string, mixed> */
    private function notices(User $user): array
    {
        return $this->card('notices', 'اعلان‌های مهم', '/notifications', [
            ['label' => 'خوانده‌نشده', 'value' => $this->count(Notifications::unreadCount($user))],
        ], array_map(fn (array $n) => [
            'title' => (string) $n['title'],
            'meta' => (string) $n['publishedAt'],
            'to' => $n['link'] ?? null,
        ], Notifications::personal($user, 2)));
    }

    /** قراردادهای رو به پایان (۱۶/۱۱) @return array<string, mixed> */
    private function contracts(Complex $complex): array
    {
        $today = ServiceSchedule::today();
        $ending = ContractTerm::query()->where('complex_id', $complex->id)
            ->whereDate('ends_on', '>=', $today->toDateString())->whereDate('ends_on', '<=', $today->addDays(30)->toDateString());

        return $this->card('contracts', 'قراردادها', '/contracts', [
            ['label' => 'قرارداد ثبت‌شده', 'value' => $this->count(ContractTerm::query()->where('complex_id', $complex->id)->count())],
            ['label' => 'پایان تا ۳۰ روز دیگر', 'value' => $this->count((clone $ending)->count())],
        ], $ending->with('user:id,name')->orderBy('ends_on')->limit(2)->get()->map(fn (ContractTerm $t) => [
            'title' => $t->user->name ?? '—',
            'meta' => 'پایان: '.($t->ends_on ? Jalali::date($t->ends_on->toDateString()) : '—'),
            'to' => '/contracts/people/'.$t->user_id,
        ])->all());
    }

    /** @return array<string, mixed> */
    private function adSpaces(Complex $complex): array
    {
        $total = AdSpace::query()->where('complex_id', $complex->id)->whereNull('removed_at')->where('is_active', true)->count();
        $today = ServiceSchedule::today()->toDateString();
        $running = AdSpaceDesk::live($complex)->whereDate('starts_on', '<=', $today)->whereHas('space', fn ($q) => $q->whereNull('removed_at'));

        return $this->card('ad-spaces', 'فضاهای تبلیغاتی', '/ad-spaces', [
            ['label' => 'فضای فعال', 'value' => $this->count($total)],
            ['label' => 'در حال نمایش', 'value' => $this->count((clone $running)->count())],
        ], $running->reorder('ends_on')->with('space:id,name')->limit(2)->get()->map(fn (AdBooking $b) => [
            'title' => $b->brand.' · '.($b->space->name ?? '—'),
            'meta' => 'تا '.Jalali::date($b->ends_on->toDateString()),
            'to' => '/ad-spaces/'.$b->ad_space_id,
        ])->all());
    }

    /** @return array<string, mixed> */
    private function plan(Complex $complex): array
    {
        $active = $this->plans->activeSubscription($complex);
        if ($active === null) {
            return $this->notice('plan', 'پلن و اشتراک', self::SETUP, 'اشتراک فعالی برای این مجتمع نیست.', '/account');
        }

        return $this->card('plan', 'پلن و اشتراک', '/account', [
            ['label' => 'پلن', 'value' => $active->planRef->name ?? $this->plans->planFor($complex)->planLabel()],
            ['label' => 'وضعیت', 'value' => $active->statusLabel()],
            ['label' => 'پایان', 'value' => $active->ends_at ? Jalali::date($active->ends_at) : '—'],
        ]);
    }

    /** @return array<string, mixed> */
    private function managers(Complex $complex): array
    {
        $managers = ComplexMembers::managers($complex->id)->pluck('cm.role');
        $primaries = $managers->filter(fn (string $role): bool => $role === UserRole::ComplexAdmin->value)->count();

        return $this->card('managers', 'مدیران مجتمع', '/managers', [
            ['label' => 'مدیر اصلی', 'value' => $this->authority->primaryOf($complex->id)->name ?? '—'],
            ...($primaries > 1 ? [['label' => 'مدیران اصلی', 'value' => $this->count($primaries)]] : []),
            ['label' => 'مدیران فرعی', 'value' => $this->count($managers->count() - $primaries)],
        ]);
    }

    /** @return array<string, mixed> */
    private function bills(Complex $complex, ReportService $report): array
    {
        $overdue = Bill::query()->where('complex_id', $complex->id)
            ->whereIn('status', [BillStatus::Unpaid, BillStatus::Partial, BillStatus::Pending])
            ->whereDate('due_date', '<', ServiceSchedule::today()->toDateString())->count();

        return $this->card('bills', 'قبوض و شارژهای باز', '/bills', [
            ['label' => 'مبلغ کل', 'value' => $this->money($complex, $report->totalDebt()), 'tone' => 'danger'],
            ['label' => 'واحد بدهکار', 'value' => $this->count(Unit::query()->where('complex_id', $complex->id)->where('balance', '>', 0)->count())],
            ['label' => 'سررسیدگذشته', 'value' => $this->count($overdue)],
        ]);
    }

    /** اجاره‌ی همین ماه: صادرشده، دریافت‌شده و واحدِ بی مبلغ @return array<string, mixed> */
    private function rent(Complex $complex, string $period): array
    {
        $row = Bill::query()->where('bills.complex_id', $complex->id)->where('bills.period', $period)->where('bills.status', '!=', BillStatus::Void->value)
            ->whereHas('batch', fn ($q) => $q->where('kind', BillBatch::RENT))->toBase()
            ->selectRaw('COALESCE(SUM(total_amount), 0) as billed, COALESCE(SUM(paid_amount), 0) as paid')->first();
        $units = Unit::query()->where('complex_id', $complex->id)->where('is_active', true)->count();
        $priced = UnitRent::query()->where('complex_id', $complex->id)->where('amount_rial', '>', 0)->count();

        return $this->card('rent', 'اجاره‌بها', '/rent', [
            ['label' => 'صادرشده‌ی '.Jalali::periodLabel($period), 'value' => $this->money($complex, (float) ($row->billed ?? 0))],
            ['label' => 'دریافت‌شده', 'value' => $this->money($complex, (float) ($row->paid ?? 0))],
            ['label' => 'واحد بدون مبلغ اجاره', 'value' => $this->count(max(0, $units - $priced))],
        ]);
    }

    /** @return array<string, mixed> */
    private function payments(Complex $complex): array
    {
        $row = Payment::query()->where('complex_id', $complex->id)->where('status', PaymentStatus::Pending)
            ->selectRaw('count(*) as total, coalesce(sum(amount), 0) as amount')->first();

        return $this->card('payments', 'بررسی پرداخت‌ها', '/payments', [
            ['label' => 'در انتظار بررسی', 'value' => $this->count((int) $row?->getAttribute('total'))],
            ['label' => 'مبلغ', 'value' => $this->money($complex, (float) $row?->getAttribute('amount'))],
        ]);
    }

    /** @return array<string, mixed> */
    private function joinRequests(Complex $complex): array
    {
        return $this->card('join-requests', 'درخواست‌های عضویت', '/invitations/received', [
            ['label' => 'منتظر پاسخ شما', 'value' => $this->count(ComplexInvitation::query()->inboxOf($complex->id)->pending()->count())],
        ]);
    }

    /** @return array<string, mixed> */
    private function information(Complex $complex): array
    {
        $missing = $this->completion->complexMissing($complex);
        if ($missing !== []) {
            return $this->notice('information', 'اطلاعات مجتمع', self::SETUP, 'ناقص است: '.implode('، ', $missing), '/settings/information');
        }

        return $this->card('information', 'اطلاعات مجتمع', '/settings/information', [['label' => 'وضعیت', 'value' => 'کامل']]);
    }

    /** @return array<string, mixed> */
    private function bank(Complex $complex): array
    {
        $account = $complex->settlementAccount;
        $state = $this->gateways->onlineBillsState($complex);
        if ($account === null && ! $state['enabled']) {
            return $this->notice('bank', 'اطلاعات بانکی', self::SETUP, $state['blocker'] ?? 'حساب بانکی ثبت نشده است.', '/settings/complex');
        }

        return $this->card('bank', 'اطلاعات بانکی', '/settings/complex', [
            ['label' => 'پرداخت اینترنتی قبض', 'value' => $state['enabled'] ? 'فعال' : 'بسته'],
            ...($state['blocker'] ? [['label' => 'دلیل', 'value' => (string) $state['blocker']]] : []),
        ]);
    }

    /** @return array<string, mixed> */
    private function sms(Complex $complex): array
    {
        $quota = $this->campaign->quotaSummary($complex);

        return $this->card('sms', 'سهمیه‌ی پیامک', '/sms-campaign', [
            ['label' => 'مصرف این ماه', 'value' => $this->count($quota['used'])],
            ['label' => 'سهمیه', 'value' => $quota['label']],
        ]);
    }
}
