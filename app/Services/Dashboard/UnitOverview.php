<?php

namespace App\Services\Dashboard;

use App\Enums\BillStatus;
use App\Enums\CaseKind;
use App\Enums\Feature;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Models\Announcement;
use App\Models\Bill;
use App\Models\Complex;
use App\Models\Incident;
use App\Models\Payment;
use App\Models\PeriodicService;
use App\Models\User;
use App\Services\Account\ComplexMembers;
use App\Services\Account\ManagerAuthority;
use App\Services\Finance\LedgerBook;
use App\Services\Finance\ResidentDebt;
use App\Services\Messenger\ConversationDirectory;
use App\Services\Operations\CaseDesk;
use App\Services\Operations\OperationsDesk;
use App\Services\Operations\ServiceSchedule;
use App\Services\Subscription\Entitlements;
use App\Support\Jalali;
use App\Support\Notifications;
use Illuminate\Support\Str;

/**
 * کارت‌های نمای کلیِ واحد (۱۴/۱۱؛ سندِ واحد ۹–۱۰).
 *
 * هر کارت به مرزِ همان صفحه‌ی مقصد بند است؛ بخشی که به این نوعِ مجتمع عرضه نمی‌شود یا پلن ندارد اصلاً در پاسخ نمی‌آید،
 * نه خالی و نه صفر (سندِ واحد ۹.۶). کیفِ پول برای همه برداشته شده و کارتی ندارد.
 */
class UnitOverview extends OverviewBuilder
{
    public function __construct(
        OperationsDesk $desk,
        ServiceSchedule $schedule,
        CaseDesk $cases,
        private readonly ManagerAuthority $authority,
        private readonly Entitlements $entitlements,
        private readonly ResidentDebt $debt,
        private readonly ConversationDirectory $conversations,
    ) {
        parent::__construct($desk, $schedule, $cases);
    }

    /** @return list<array<string, mixed>> */
    public function cards(Complex $complex, User $user): array
    {
        return array_values(array_filter([
            $this->guarded('announcements', 'اعلان‌ها و اطلاعیه‌ها', fn () => $this->announcements($user)),
            $this->guarded('messenger', 'پیام‌رسان', fn () => $this->messenger($complex, $user)),
            $this->guarded('bills', 'صورت‌حساب‌ها', fn () => $this->bills($complex, $user)),
            $this->guarded('managers', 'مدیران مجتمع', fn () => $this->managers($complex)),
            $this->ledger($complex, $user, LedgerBook::EXPENSES),
            $this->ledger($complex, $user, LedgerBook::INCOMES),
            $this->guarded('services', 'سرویس‌های دوره‌ای', fn () => $this->services($complex)),
            $this->guarded('guards', 'نگهبانی', fn () => $this->guardCard($complex, false)),
            $this->cases(CaseKind::Incident, $complex, $user),
            $this->cases(CaseKind::Complaint, $complex, $user),
            $this->entitlements->allows($complex, Feature::Amenities) ? $this->guarded('amenities', 'رزرو مشاعات', fn () => $this->amenitiesCard($complex, $user, false)) : null,
        ]));
    }

    /** @return array<string, mixed> */
    private function announcements(User $user): array
    {
        $latest = Announcement::query()->visibleTo($user)->notHiddenFor($user)->latest('id')->limit(2)->get();

        return $this->card('announcements', 'اعلان‌ها و اطلاعیه‌ها', '/announcements', [
            ['label' => 'اعلان خوانده‌نشده', 'value' => $this->count(Notifications::unreadCount($user))],
        ], $latest->map(fn (Announcement $a) => [
            'title' => (string) $a->title,
            'to' => '/announcements/list?focus='.$a->id,
            'meta' => implode(' · ', array_filter([$a->created_at ? Jalali::date($a->created_at) : null, Str::limit((string) $a->body, 70)])),
        ])->all());
    }

    /**
     * فقط گفت‌وگوهای مجازِ خودش، از همان فهرستِ پیام‌رسان؛ پیش‌نمایشِ پیامِ پنهان همان‌جا null می‌شود.
     *
     * @return array<string, mixed>
     */
    private function messenger(Complex $complex, User $user): array
    {
        $rows = array_slice($this->conversations->page($user, null, null, $complex)['data'], 0, 2);

        return $this->card('messenger', 'پیام‌رسان', '/messenger', [
            ['label' => 'پیام خوانده‌نشده', 'value' => $this->count(Notifications::messengerUnread($user))],
        ], array_map(fn (array $c) => [
            'title' => (string) $c['title'],
            'to' => '/messenger/'.$c['id'],
            // با implode و نه `trim`: `trim` بایتی است و با «·» بایتِ رقمِ «۷» را می‌برید و JSON خراب می‌شد
            'meta' => isset($c['lastMessage']) ? implode(' · ', array_filter([$c['lastMessage']['preview'] ?? null, $c['lastMessage']['sentAt']])) : null,
        ], $rows));
    }

    /** @return array<string, mixed> */
    private function bills(Complex $complex, User $user): array
    {
        $today = ServiceSchedule::today()->toDateString();
        $open = Bill::query()->billedTo($user)
            ->whereIn('status', [BillStatus::Unpaid, BillStatus::Partial, BillStatus::Pending])
            ->get(['id', 'total_amount', 'paid_amount', 'due_date', 'status']);
        $overdue = $open->filter(fn (Bill $b) => $b->due_date !== null && $b->due_date->toDateString() < $today);
        $remaining = fn (Bill $b) => max(0.0, (float) $b->total_amount - (float) $b->paid_amount);
        $nearest = $open->filter(fn (Bill $b) => $b->due_date !== null && $b->due_date->toDateString() >= $today)->min(fn (Bill $b) => $b->due_date->toDateString());
        $payments = Payment::query()->where('complex_id', $complex->id)->where('user_id', $user->id);

        return $this->card('bills', 'صورت‌حساب‌ها', '/my-bills', [
            ['label' => 'بدهی فعلی', 'value' => $this->money($complex, $this->debt->total($user)), 'tone' => 'danger'],
            ['label' => 'صورت‌حساب باز', 'value' => $this->count($open->count())],
            ['label' => 'سررسیدشده', 'value' => $this->money($complex, (float) $overdue->sum($remaining))],
            ['label' => 'در انتظار بررسی', 'value' => $this->money($complex, (float) (clone $payments)->where('status', PaymentStatus::Pending)->sum('amount'))],
            ...($nearest ? [['label' => 'نزدیک‌ترین سررسید', 'value' => Jalali::date($nearest)]] : []),
        ], (clone $payments)->where('status', PaymentStatus::Success)->latest('id')->limit(2)->get()->map(fn (Payment $p) => [
            'title' => 'پرداخت: '.$this->money($complex, (float) $p->amount),
            'meta' => Jalali::date($p->paid_at ?? $p->created_at),
        ])->all());
    }

    /** @return array<string, mixed> */
    private function managers(Complex $complex): array
    {
        $managers = ComplexMembers::managers($complex->id)->pluck('cm.role');
        $primaries = $managers->filter(fn (string $role): bool => $role === UserRole::ComplexAdmin->value)->count();
        $primary = $this->authority->primaryOf($complex->id);

        return $this->card('managers', 'مدیران مجتمع', '/community-managers', [
            ['label' => 'مدیر اصلی', 'value' => $primary->name ?? '—'],
            // همان شماره‌ای که صفحه‌ی «مدیرانِ مجتمع» به ساکن نشان می‌دهد (سندِ واحد ۹.۴)
            ...($primary?->phone ? [['label' => 'تماس', 'value' => (string) $primary->phone]] : []),
            ...($primaries > 1 ? [['label' => 'مدیران اصلی', 'value' => $this->count($primaries)]] : []),
            ['label' => 'مدیران فرعی', 'value' => $this->count($managers->count() - $primaries)],
        ]);
    }

    /**
     * سرویس‌ها برای واحد (سندِ واحد ۹.۷). ثبتِ «انجام شد» در مدل نیست، پس موعدِ گذشته به همین نام می‌آید و ادعای انجام‌شدن
     * نمی‌کند. هشدار همان «متوقف‌شده» است که صفحه‌ی سرویس‌ها هم به ساکن نشان می‌دهد.
     *
     * @return array<string, mixed>
     */
    private function services(Complex $complex): array
    {
        $card = $this->servicesCard($complex);
        $today = ServiceSchedule::today();
        $past = collect($this->schedule->events($complex, $today->subDays(7), $today->subDay()))->where('kind', 'service')->count();
        $paused = PeriodicService::query()->where('complex_id', $complex->id)->where('status', PeriodicService::PAUSED)->where('visible_to_units', true)->count();

        $card['lines'] = [
            ...$card['lines'],
            ['label' => 'موعد هفت روز گذشته', 'value' => $this->count($past)],
            ...($paused > 0 ? [['label' => 'متوقف‌شده', 'value' => $this->count($paused), 'tone' => 'danger']] : []),
        ];

        return $card;
    }

    /**
     * خسارات یا شکایات برای واحد. هر دو شمارش روی همان `visible` است؛ خصوصیِ دیگران شمرده نمی‌شود. بی پلن، کارت هم نیست.
     *
     * @return array<string, mixed>|null
     */
    private function cases(CaseKind $kind, Complex $complex, User $user): ?array
    {
        if (! $this->entitlements->allows($complex, $kind->feature())) {
            return null;
        }

        return $this->guarded($kind->value.'s', $kind->title(), function () use ($kind, $complex, $user): array {
            $card = $this->casesCard($kind, $complex, $user, false);
            $units = $this->cases->unitsOf($complex, $user);
            $own = $this->cases->visible($kind, $complex, $user)
                ->where(fn ($q) => $q->where('reporter_id', $user->id)->orWhereHas('units', fn ($u) => $u->whereIn('units.id', $units)))->count();
            $shared = $this->cases->visible($kind, $complex, $user)->where('visibility', '!=', Incident::MANAGERS)
                ->where(fn ($q) => $q->whereNull('reporter_id')->orWhere('reporter_id', '!=', $user->id))->count();

            $card['lines'] = [
                ...$card['lines'],
                ['label' => 'مربوط به واحد شما', 'value' => $this->count($own)],
                ['label' => 'فرستاده‌شده برای شما', 'value' => $this->count($shared)],
            ];

            return $card;
        });
    }

    /**
     * هزینه یا درآمدِ این ماهِ خودِ واحدِ تجاری، از دفترِ شخصی‌اش (۱۶/۹) — نه مالِ مجتمع.
     *
     * @return array<string, mixed>|null
     */
    private function ledger(Complex $complex, User $user, string $kind): ?array
    {
        $book = LedgerBook::ofMember($complex, $kind, $user);
        if (! $this->entitlements->allows($complex, $book->feature())) {
            return null;
        }

        return $this->guarded($kind, $book->title(), fn () => $this->card($kind, $book->title(), '/my-'.$kind, [
            ['label' => Jalali::periodLabel(Jalali::currentPeriod()), 'value' => $this->money($complex, (float) $book->query()->where('period', Jalali::currentPeriod())->sum('amount'))],
        ]));
    }
}
