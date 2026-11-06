<?php

namespace App\Services\Dashboard;

use App\Enums\BillStatus;
use App\Enums\Feature;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Models\Announcement;
use App\Models\Bill;
use App\Models\Complex;
use App\Models\Expense;
use App\Models\Income;
use App\Models\Payment;
use App\Models\User;
use App\Services\Account\ComplexMembers;
use App\Services\Account\ManagerAuthority;
use App\Services\Finance\FinanceVisibility;
use App\Services\Finance\FundLedger;
use App\Services\Finance\ResidentDebt;
use App\Services\Messenger\ConversationDirectory;
use App\Services\Operations\OperationsDesk;
use App\Services\Operations\ServiceSchedule;
use App\Services\Subscription\Entitlements;
use App\Support\Jalali;
use App\Support\Notifications;

/**
 * کارت‌های نمای کلیِ واحد (۱۴/۱۱؛ سندِ واحد ۹–۱۰).
 *
 * هر کارت به مرزِ همان صفحه‌ی مقصد بند است؛ بخشی که مدیر برای این نقش نبسته یا پلن ندارد اصلاً در پاسخ نمی‌آید،
 * نه خالی و نه صفر (سندِ واحد ۹.۶). کیفِ پول برای همه برداشته شده و کارتی ندارد.
 */
class UnitOverview extends OverviewBuilder
{
    public function __construct(
        FundLedger $ledger,
        OperationsDesk $desk,
        ServiceSchedule $schedule,
        private readonly ManagerAuthority $authority,
        private readonly Entitlements $entitlements,
        private readonly FinanceVisibility $visibility,
        private readonly ResidentDebt $debt,
        private readonly ConversationDirectory $conversations,
    ) {
        parent::__construct($ledger, $desk, $schedule);
    }

    /** @return list<array<string, mixed>> */
    public function cards(Complex $complex, User $user): array
    {
        return array_values(array_filter([
            $this->guarded('announcements', 'اعلان‌ها و اطلاعیه‌ها', fn () => $this->announcements($user)),
            $this->guarded('messenger', 'پیام‌رسان', fn () => $this->messenger($complex, $user)),
            $this->guarded('bills', 'صورت‌حساب‌ها', fn () => $this->bills($complex, $user)),
            $this->guarded('managers', 'مدیران مجتمع', fn () => $this->managers($complex)),
            $this->fund($complex, $user),
            $this->finance($complex, $user),
            $this->guarded('services', 'سرویس‌های دوره‌ای', fn () => $this->servicesCard($complex)),
            $this->guarded('guards', 'نگهبانی', fn () => $this->guardCard($complex, false)),
            $this->guarded('incidents', 'خسارات و حوادث', fn () => $this->incidentsCard($complex, $user, false)),
        ]));
    }

    /** @return array<string, mixed> */
    private function announcements(User $user): array
    {
        $latest = Announcement::query()->visibleTo($user)->notHiddenFor($user)->latest('id')->limit(2)->get();

        return $this->card('announcements', 'اعلان‌ها و اطلاعیه‌ها', '/announcements', [
            ['label' => 'اعلانِ خوانده‌نشده', 'value' => $this->count(Notifications::unreadCount($user))],
        ], $latest->map(fn (Announcement $a) => [
            'title' => (string) $a->title,
            'meta' => $a->created_at ? Jalali::date($a->created_at) : null,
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
            ['label' => 'پیامِ خوانده‌نشده', 'value' => $this->count(Notifications::messengerUnread($user))],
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
        $open = Bill::query()->visibleToResident($user)
            ->whereIn('status', [BillStatus::Unpaid, BillStatus::Partial, BillStatus::Pending])
            ->get(['id', 'total_amount', 'paid_amount', 'due_date', 'status']);
        $overdue = $open->filter(fn (Bill $b) => $b->due_date !== null && $b->due_date->toDateString() < $today);
        $remaining = fn (Bill $b) => max(0.0, (float) $b->total_amount - (float) $b->paid_amount);
        $nearest = $open->filter(fn (Bill $b) => $b->due_date !== null && $b->due_date->toDateString() >= $today)->min(fn (Bill $b) => $b->due_date->toDateString());
        $payments = Payment::query()->where('complex_id', $complex->id)->where('user_id', $user->id);

        return $this->card('bills', 'صورت‌حساب‌ها', '/my-bills', [
            ['label' => 'بدهیِ فعلی', 'value' => $this->money($complex, $this->debt->total($user)), 'tone' => 'danger'],
            ['label' => 'صورت‌حسابِ باز', 'value' => $this->count($open->count())],
            ['label' => 'سررسیدشده', 'value' => $this->money($complex, (float) $overdue->sum($remaining))],
            ['label' => 'در انتظارِ بررسی', 'value' => $this->money($complex, (float) (clone $payments)->where('status', PaymentStatus::Pending)->sum('amount'))],
            ...($nearest ? [['label' => 'نزدیک‌ترین سررسید', 'value' => Jalali::date($nearest)]] : []),
        ], (clone $payments)->where('status', PaymentStatus::Success)->latest('id')->limit(2)->get()->map(fn (Payment $p) => [
            'title' => 'پرداخت: '.$this->money($complex, (float) $p->amount),
            'meta' => Jalali::date($p->paid_at ?? $p->created_at),
        ])->all());
    }

    /** @return array<string, mixed> */
    private function managers(Complex $complex): array
    {
        $total = ComplexMembers::query($complex->id, [UserRole::ComplexAdmin])->count();

        return $this->card('managers', 'مدیران مجتمع', '/community-managers', [
            ['label' => 'مدیرِ اصلی', 'value' => $this->authority->primaryOf($complex->id)->name ?? '—'],
            ['label' => 'مدیرانِ فرعی', 'value' => $this->count(max(0, $total - 1))],
        ]);
    }

    /** @return array<string, mixed>|null */
    private function fund(Complex $complex, User $user): ?array
    {
        if (! $this->visibility->allows($complex, 'fund', $user->role) || ! $this->entitlements->allows($complex, Feature::BuildingFund)) {
            return null;
        }

        return $this->guarded('fund', 'صندوق ساختمان', fn () => $this->card('fund', 'صندوق ساختمان', '/community-finance', [
            ['label' => 'مانده', 'value' => $this->money($complex, $this->ledger->balanceAt($complex))],
        ], $this->fundItems($this->ledger->latestMoves($complex), $complex, false)));
    }

    /**
     * هزینه و درآمدِ دوره، جدا جدا طبقِ سیاستِ نمایشِ مدیر (سندِ مدیر ۱۴.۴؛ سندِ واحد ۹.۶).
     *
     * @return array<string, mixed>|null
     */
    private function finance(Complex $complex, User $user): ?array
    {
        $expenses = $this->visibility->allows($complex, 'expenses', $user->role);
        $incomes = $this->visibility->allows($complex, 'incomes', $user->role) && $this->entitlements->allows($complex, Feature::Incomes);
        if (! $expenses && ! $incomes) {
            return null;
        }

        return $this->guarded('finance', 'هزینه‌ها و درآمدها', function () use ($complex, $expenses, $incomes): array {
            $period = Jalali::currentPeriod();
            $lines = [];
            $bars = [];
            if ($expenses) {
                $total = (float) Expense::query()->where('period', $period)->sum('amount');
                $lines[] = ['label' => 'هزینه‌های دوره', 'value' => $this->money($complex, $total)];
                $bars[] = ['label' => 'هزینه', 'value' => $total, 'tone' => 'warning'];
            }
            if ($incomes) {
                $total = (float) Income::query()->where('period', $period)->sum('amount');
                $lines[] = ['label' => 'درآمدهای دوره', 'value' => $this->money($complex, $total)];
                $bars[] = ['label' => 'درآمد', 'value' => $total, 'tone' => 'success'];
            }

            return $this->card('finance', 'هزینه‌ها و درآمدها', '/community-finance', $lines, [], ['bars' => $bars]);
        });
    }
}
