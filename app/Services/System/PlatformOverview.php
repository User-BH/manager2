<?php

namespace App\Services\System;

use App\Enums\ComplexType;
use App\Enums\TicketStatus;
use App\Models\Backup;
use App\Models\BlogPostView;
use App\Models\Complex;
use App\Models\ErrorEvent;
use App\Models\Feedback;
use App\Models\PlatformEvent;
use App\Models\Subscription;
use App\Models\SupportTicket;
use App\Models\Unit;
use App\Models\User;
use App\Services\Dashboard\DashboardPreferences;
use App\Support\Dashboard\DashboardMenu;
use App\Support\Dashboard\DashboardWidgets;
use App\Support\Jalali;
use App\Support\PlatformMoney;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * نمای کلی و گزارشِ پلتفرم (۱۴/۹؛ سند ۵–۷، ۳۸–۴۰). هر شاخص تعریف دارد و از داده‌ی canonical خوانده می‌شود؛ آنچه سنجیده نمی‌شود `null` با برچسبِ «اندازه‌گیری نشده»
 * است، نه عددِ ساختگی. پولِ پلن با پرداختِ شارژ یا کیف پول جمع نمی‌شود.
 */
final class PlatformOverview
{
    /** تعدادِ مجتمع در نمای «تازه‌ترین مجتمع‌ها»؛ فهرستِ کامل صفحه‌ی خودش را دارد */
    private const RECENT_COMPLEXES = 8;

    public function __construct(private readonly DashboardPreferences $preferences) {}

    /**
     * نمای کلی با چینشِ خودِ سوپر ادمین («تنظیمات داشبورد»؛ ۱۶/۱۲): کارتِ پنهان نمی‌آید و ترتیب همان است که گذاشته.
     *
     * @return array{widgets: list<string>, cards: list<array{key: string, label: string, value: int|float|string|null, money: bool, definition: string, link: string}>, complexes: list<array{id: int, name: string, units: int, users: int}>}
     */
    public function dashboard(PlatformRange $range, User $viewer): array
    {
        $widgets = $this->preferences->visible($viewer, DashboardMenu::PLATFORM);

        return [
            'widgets' => $widgets,
            'cards' => array_values(array_filter($this->cards($range, $viewer), fn (array $card): bool => in_array($card['key'], $widgets, true))),
            'complexes' => in_array('complexes', $widgets, true) ? $this->recentComplexes() : [],
        ];
    }

    /** @return list<array{id: int, name: string, units: int, users: int}> */
    private function recentComplexes(): array
    {
        return array_values(Complex::withoutGlobalScopes()->operational()->withCount(['units', 'users'])->latest('id')->limit(self::RECENT_COMPLEXES)->get()
            ->map(fn (Complex $c): array => ['id' => $c->id, 'name' => $c->name, 'units' => (int) $c->units_count, 'users' => (int) $c->users_count])->all());
    }

    /** @return list<array{key: string, label: string, value: int|float|string|null, money: bool, definition: string, link: string}> */
    public function cards(PlatformRange $range, User $viewer): array
    {
        [$from, $to] = $range->bounds();
        $users = fn () => User::query()->operational();
        $complexes = fn () => Complex::withoutGlobalScopes()->operational();
        $subs = fn () => $this->subscriptions();
        $backup = Backup::withoutGlobalScopes()->where('type', 'full')->latest('id')->first();

        $names = DashboardWidgets::for(DashboardMenu::PLATFORM);
        $card = fn (string $key, int|float|string|null $value, string $definition, string $link, bool $money = false) => ['key' => $key, 'label' => $names[$key]['label'], ...compact('value', 'money', 'definition', 'link')];

        return [
            $card('users_total', $users()->count(), 'همه‌ی حساب‌های ثبت‌شده، بدون حساب آزمایشی.', '/system/members'),
            $card('users_active', $users()->where('is_active', true)->where('last_seen_at', '>=', now()->subDays(30))->count(), 'حساب باز که در ۳۰ روز اخیر درخواستی به سامانه زده است.', '/system/members'),
            $card('users_registered', $users()->whereBetween('created_at', [$from, $to])->count(), 'حساب‌هایی که در این بازه ساخته شده‌اند.', '/system/members'),
            $card('complexes_total', $complexes()->count(), 'همه‌ی مجتمع‌ها، بدون مجتمع آزمایشی.', '/system/complexes'),
            $card('complexes_active', $complexes()->where('is_active', true)->count(), 'مجتمعی که تعلیق نشده است؛ نه لزوماً دارای اشتراک.', '/system/complexes?status=active'),
            $card('complexes_types', Jalali::digits((string) $complexes()->where('type', ComplexType::Residential)->count()).' / '.Jalali::digits((string) $complexes()->where('type', ComplexType::Commercial)->count()), 'تعداد هر نوع مجتمع.', '/system/complexes'),
            $card('units_total', Unit::withoutGlobalScopes()->whereIn('complex_id', $complexes()->select('id'))->count(), 'واحدهای ثبت‌شده در همه‌ی مجتمع‌ها، بدون مجتمع آزمایشی.', '/system/complexes'),
            $card('subscriptions_active', $subs()->where('status', 'active')->where('ends_at', '>=', now())->count(), 'اشتراکی که وضعیتش فعال است و پایانش نرسیده.', '/system/purchases'),
            $card('subscriptions_expired', $subs()->where('status', 'active')->where('ends_at', '<', now())->count(), 'اشتراکی که تاریخ پایانش گذشته است.', '/system/purchases'),
            $card('plan_purchases', $subs()->whereBetween('paid_at', [$from, $to])->count(), 'اشتراک‌هایی که پرداختشان در این بازه موفق شده.', '/system/purchases'),
            $card('plan_revenue', PlatformMoney::RIALS * (float) $subs()->whereBetween('paid_at', [$from, $to])->sum('amount'), 'جمع مبلغ اشتراک‌های پرداخت‌شده؛ بدون شارژ ساختمان و کیف پول.', '/system/stats', true),
            $card('payments_pending', $subs()->where('status', 'pending')->count(), 'سفارش پلن که هنوز نتیجه‌ی پرداخت ندارد.', '/system/purchases'),
            $card('payments_failed', $subs()->where('status', 'failed')->whereBetween('updated_at', [$from, $to])->count(), 'سفارش پلن که در این بازه ناموفق شده.', '/system/purchases'),
            $card('tickets_open', SupportTicket::query()->where('status', '!=', TicketStatus::Closed->value)->count(), 'همه‌ی تیکت‌های بسته‌نشده.', '/system/tickets'),
            $card('tickets_unanswered', SupportTicket::query()->where('status', '!=', TicketStatus::Closed->value)->whereNull('last_staff_reply_at')->count(), 'تیکت بازی که تیم هنوز پاسخی نداده.', '/system/tickets'),
            $card('feedback_new', Feedback::query()->where('status', 'new')->count(), 'بازخوردی که هنوز خوانده نشده.', '/system/feedback'),
            $card('events_important', $this->unreadImportant($viewer), 'رویداد هشدار یا بحرانی نخوانده برای شما.', '/system/events'),
            $card('backup_last', $backup ? ($backup->status === 'completed' ? 'موفق · ' : 'وضعیت '.$backup->status.' · ').Jalali::dateTime($backup->created_at) : null, 'آخرین بکاپ کامل سامانه. موفق‌بودن یعنی فایل ساخته شده، نه آزمون بازیابی.', '/system/backup'),
            $card('monitoring', Jalali::digits((string) ErrorEvent::withoutGlobalScopes()->where('is_resolved', false)->count()).' / '.Jalali::digits((string) DB::table('failed_jobs')->count()), 'از ثبت خطای خود سامانه؛ دسترس‌پذیری بیرونی اینجا سنجیده نمی‌شود.', '/system/observability'),
            $card('errors', ErrorEvent::withoutGlobalScopes()->whereBetween('created_at', [$from, $to])->count(), 'خطاهای ثبت‌شده‌ی سامانه در این بازه.', '/system/observability'),
        ];
    }

    /**
     * گزارشِ بازه برای صفحه‌ی آمار و خروجی (سند ۳۸–۴۰).
     *
     * @return array<string, mixed>
     */
    public function report(PlatformRange $range): array
    {
        [$from, $to] = $range->bounds();
        $subs = fn () => $this->subscriptions();
        $paid = fn () => $subs()->whereBetween('paid_at', [$from, $to]);
        $orders = $subs()->whereBetween('created_at', [$from, $to])->count();
        $success = $paid()->count();
        // پولِ سامانه این‌جا هم ریال گزارش می‌شود
        $revenue = PlatformMoney::RIALS * (float) $paid()->sum('amount');

        $byPlan = $paid()->selectRaw('plan_id, count(*) as purchases, sum(amount) as revenue')->groupBy('plan_id')->with('planRef:id,name')->get()
            ->map(fn (Subscription $s) => ['plan' => $s->planRef->name ?? 'پلن قدیمی', 'purchases' => (int) $s->getAttribute('purchases'), 'revenue' => PlatformMoney::RIALS * (float) $s->getAttribute('revenue')])->values()->all();

        $tickets = SupportTicket::query()->whereBetween('created_at', [$from, $to]);

        return [
            'rangeLabel' => $range->label,
            'generatedAt' => Jalali::dateTime(now()),
            'users' => [
                'total' => User::query()->operational()->count(),
                'registered' => User::query()->operational()->whereBetween('created_at', [$from, $to])->count(),
                'active' => User::query()->operational()->where('is_active', true)->where('last_seen_at', '>=', now()->subDays(30))->count(),
                'inactive' => User::query()->operational()->where('is_active', false)->count(),
            ],
            'complexes' => [
                'total' => Complex::withoutGlobalScopes()->operational()->count(),
                'created' => Complex::withoutGlobalScopes()->operational()->whereBetween('created_at', [$from, $to])->count(),
                'residential' => Complex::withoutGlobalScopes()->operational()->where('type', ComplexType::Residential)->count(),
                'commercial' => Complex::withoutGlobalScopes()->operational()->where('type', ComplexType::Commercial)->count(),
                'suspended' => Complex::withoutGlobalScopes()->operational()->where('is_active', false)->count(),
            ],
            'sales' => [
                'orders' => $orders,
                'success' => $success,
                'failed' => $subs()->where('status', 'failed')->whereBetween('updated_at', [$from, $to])->count(),
                'revenue' => $revenue,
                'average' => $success > 0 ? round($revenue / $success) : null,
                'byPlan' => $byPlan,
            ],
            'views' => [
                'blogViews' => (int) BlogPostView::query()->whereBetween('day', [$range->from->toDateString(), $range->to->toDateString()])->sum('views'),
                // بی ابزارِ معتبر، عدد ساخته نمی‌شود (سند ۳۹)
                'pageViews' => null,
                'sessions' => null,
                'uniqueVisitors' => null,
            ],
            'operations' => [
                'tickets' => (clone $tickets)->count(),
                'ticketsOpen' => SupportTicket::query()->where('status', '!=', TicketStatus::Closed->value)->count(),
                'errors' => ErrorEvent::withoutGlobalScopes()->whereBetween('created_at', [$from, $to])->count(),
                'failedJobs' => DB::table('failed_jobs')->count(),
                'avgFirstResponse' => null,
            ],
        ];
    }

    /** @return Builder<Subscription> */
    private function subscriptions(): Builder
    {
        return Subscription::withoutGlobalScopes()
            ->where(fn (Builder $q) => $q->whereNull('complex_id')->orWhereNotIn('complex_id', Complex::withoutGlobalScopes()->select('id')->where('is_demo', true)));
    }

    private function unreadImportant(User $viewer): int
    {
        return PlatformEvent::query()->whereIn('severity', [PlatformEvent::WARNING, PlatformEvent::CRITICAL])
            ->whereDoesntHave('reads', fn ($q) => $q->where('user_id', $viewer->id))->count();
    }
}
