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
use App\Models\SupportTicketMessage;
use App\Models\Unit;
use App\Models\User;
use App\Services\Dashboard\DashboardPreferences;
use App\Support\Dashboard\DashboardMenu;
use App\Support\Dashboard\DashboardWidgets;
use App\Support\DemoData;
use App\Support\Jalali;
use App\Support\PlatformMoney;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * نمای کلی و گزارشِ پلتفرم (۱۴/۹؛ سند ۵–۷، ۳۸–۴۰). هر شاخص تعریف دارد و از داده‌ی canonical خوانده می‌شود، نه عددِ ساختگی. پولِ پلن با پرداختِ شارژ یا کیف پول جمع نمی‌شود.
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
            'complexes' => in_array('complexes', $widgets, true) ? $this->recentComplexes($viewer) : [],
        ];
    }

    /** @return list<array{id: int, name: string, units: int, users: int}> */
    private function recentComplexes(User $viewer): array
    {
        return array_values($this->complexes($viewer)->withCount(['units', 'users'])->latest('id')->limit(self::RECENT_COMPLEXES)->get()
            ->map(fn (Complex $c): array => ['id' => $c->id, 'name' => $c->name, 'units' => (int) $c->units_count, 'users' => (int) $c->users_count])->all());
    }

    /** @return list<array{key: string, label: string, value: int|float|string|null, money: bool, definition: string, link: string}> */
    public function cards(PlatformRange $range, User $viewer): array
    {
        [$from, $to] = $range->bounds();
        $users = fn () => User::query()->seenBy($viewer);
        $complexes = fn () => $this->complexes($viewer);
        $subs = fn () => $this->subscriptions($viewer);
        $sold = fn () => $subs()->where('method', '!=', 'manual');
        $tickets = fn () => $this->tickets($viewer);
        $backup = Backup::withoutGlobalScopes()->where('type', 'full')->latest('id')->first();

        $names = DashboardWidgets::for(DashboardMenu::PLATFORM);
        $card = fn (string $key, int|float|string|null $value, string $definition, string $link, bool $money = false) => ['key' => $key, 'label' => $names[$key]['label'], ...compact('value', 'money', 'definition', 'link')];

        return [
            $card('users_total', $users()->count(), 'همه‌ی حساب‌های ثبت‌شده، بدون مدیران سامانه.', '/system/members'),
            $card('users_active', $users()->where('is_active', true)->where('last_seen_at', '>=', now()->subDays(30))->count(), 'حساب باز که در ۳۰ روز اخیر درخواستی به سامانه زده است.', '/system/members'),
            $card('users_registered', $users()->whereBetween('created_at', [$from, $to])->count(), 'حساب‌هایی که در این بازه ساخته شده‌اند.', '/system/members'),
            $card('complexes_total', $complexes()->count(), 'همه‌ی مجتمع‌ها، بدون مجتمع‌های حذف‌شده.', '/system/complexes'),
            $card('complexes_active', $complexes()->where('is_active', true)->count(), 'مجتمعی که تعلیق نشده است؛ نه لزوماً دارای اشتراک.', '/system/complexes?status=active'),
            $card('complexes_types', Jalali::digits((string) $complexes()->where('type', ComplexType::Residential)->count()).' / '.Jalali::digits((string) $complexes()->where('type', ComplexType::Commercial)->count()), 'تعداد هر نوع مجتمع.', '/system/complexes'),
            $card('units_total', Unit::withoutGlobalScopes()->whereIn('complex_id', $complexes()->select('id'))->count(), 'واحدهای ثبت‌شده در همه‌ی مجتمع‌ها.', '/system/complexes'),
            $card('subscriptions_active', $subs()->where('status', 'active')->where('ends_at', '>=', now())->count(), 'اشتراکی که وضعیتش فعال است و پایانش نرسیده.', '/system/purchases'),
            $card('subscriptions_expired', $subs()->where('status', 'active')->where('ends_at', '<', now())->count(), 'اشتراکی که تاریخ پایانش گذشته است.', '/system/purchases'),
            $card('plan_purchases', $sold()->whereBetween('paid_at', [$from, $to])->count(), 'اشتراک‌هایی که پرداختشان در این بازه موفق شده.', '/system/purchases'),
            $card('plan_revenue', PlatformMoney::RIALS * (float) $sold()->whereBetween('paid_at', [$from, $to])->sum('amount'), 'جمع مبلغ اشتراک‌های پرداخت‌شده؛ بدون شارژ ساختمان و کیف پول.', '/system/stats', true),
            $card('payments_pending', $sold()->where('status', 'pending')->count(), 'سفارش پلن که هنوز نتیجه‌ی پرداخت ندارد.', '/system/purchases'),
            $card('payments_failed', $sold()->where('status', 'failed')->whereBetween('updated_at', [$from, $to])->count(), 'سفارش پلن که در این بازه ناموفق شده.', '/system/purchases'),
            $card('tickets_open', $tickets()->where('status', '!=', TicketStatus::Closed->value)->count(), 'همه‌ی تیکت‌های بسته‌نشده.', '/system/tickets'),
            $card('tickets_unanswered', $tickets()->where('status', '!=', TicketStatus::Closed->value)->whereNull('last_staff_reply_at')->count(), 'تیکت بازی که تیم هنوز پاسخی نداده.', '/system/tickets'),
            $card('feedback_new', $this->ofUsers(Feedback::query(), $viewer)->where('status', 'new')->count(), 'بازخوردی که هنوز خوانده نشده.', '/system/feedback'),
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
    public function report(PlatformRange $range, User $viewer): array
    {
        [$from, $to] = $range->bounds();
        $users = fn () => User::query()->seenBy($viewer);
        $complexes = fn () => $this->complexes($viewer);
        $tickets = fn () => $this->tickets($viewer);
        // فعال‌سازیِ دستی هدیه است، نه فروش («خریدها» هم نمی‌شمردش)
        $sold = fn () => $this->subscriptions($viewer)->where('method', '!=', 'manual');
        $paid = fn () => $sold()->whereBetween('paid_at', [$from, $to]);
        $success = $paid()->count();
        // پولِ سامانه این‌جا هم ریال گزارش می‌شود
        $revenue = PlatformMoney::RIALS * (float) $paid()->sum('amount');

        $byPlan = $paid()->selectRaw('plan_id, count(*) as purchases, sum(amount) as revenue')->groupBy('plan_id')->with('planRef:id,name')->get()
            ->map(fn (Subscription $s) => ['plan' => $s->planRef->name ?? 'پلن قدیمی', 'purchases' => (int) $s->getAttribute('purchases'), 'revenue' => PlatformMoney::RIALS * (float) $s->getAttribute('revenue')])->values()->all();
        $response = $this->averageFirstResponse($tickets()->whereBetween('created_at', [$from, $to]));

        return [
            'rangeLabel' => $range->label,
            'generatedAt' => Jalali::dateTime(now()),
            'users' => [
                'total' => $users()->count(),
                'registered' => $users()->whereBetween('created_at', [$from, $to])->count(),
                'active' => $users()->where('is_active', true)->where('last_seen_at', '>=', now()->subDays(30))->count(),
                'inactive' => $users()->where('is_active', false)->count(),
            ],
            'complexes' => [
                'total' => $complexes()->count(),
                'created' => $complexes()->whereBetween('created_at', [$from, $to])->count(),
                'residential' => $complexes()->where('type', ComplexType::Residential)->count(),
                'commercial' => $complexes()->where('type', ComplexType::Commercial)->count(),
                'suspended' => $complexes()->where('is_active', false)->count(),
                'units' => Unit::withoutGlobalScopes()->whereIn('complex_id', $complexes()->select('id'))->count(),
            ],
            'sales' => [
                'orders' => $sold()->whereBetween('created_at', [$from, $to])->count(),
                'success' => $success,
                'failed' => $sold()->where('status', 'failed')->whereBetween('updated_at', [$from, $to])->count(),
                'revenue' => $revenue,
                'average' => $success > 0 ? round($revenue / $success) : 0,
                'byPlan' => $byPlan,
            ],
            'views' => [
                'blogViews' => (int) BlogPostView::query()->whereBetween('day', [$range->from->toDateString(), $range->to->toDateString()])->sum('views'),
                ...SiteVisits::between($range->from->toDateString(), $range->to->toDateString()),
            ],
            'operations' => [
                'tickets' => $tickets()->whereBetween('created_at', [$from, $to])->count(),
                'ticketsOpen' => $tickets()->where('status', '!=', TicketStatus::Closed->value)->count(),
                'errors' => ErrorEvent::withoutGlobalScopes()->whereBetween('created_at', [$from, $to])->count(),
                'failedJobs' => DB::table('failed_jobs')->count(),
                'avgFirstResponse' => $response,
                'avgFirstResponseLabel' => self::duration($response),
            ],
        ];
    }

    /**
     * دقیقه‌ی میانِ ثبتِ تیکت و نخستین پاسخِ عمومیِ تیم؛ تیکتِ بی‌پاسخ در میانگین نیست.
     *
     * @param  Builder<SupportTicket>  $tickets
     */
    private function averageFirstResponse(Builder $tickets): ?int
    {
        $rows = $tickets->withMin(['messages as first_staff_reply_at' => fn ($q) => $q->where('from_staff', true)
            ->where('kind', SupportTicketMessage::REPLY)->where('visibility', SupportTicketMessage::PUBLIC)], 'created_at')
            ->get(['id', 'created_at'])->filter(fn (SupportTicket $t): bool => $t->getAttribute('first_staff_reply_at') !== null);

        return $rows->isEmpty() ? null : (int) round((float) $rows->avg(fn (SupportTicket $t): float => $t->created_at->diffInMinutes($t->getAttribute('first_staff_reply_at'))));
    }

    private static function duration(?int $minutes): string
    {
        if ($minutes === null) {
            return 'تیکتی پاسخ نگرفته';
        }
        $parts = array_filter([
            intdiv($minutes, 1440) > 0 ? intdiv($minutes, 1440).' روز' : null,
            intdiv($minutes % 1440, 60) > 0 ? intdiv($minutes % 1440, 60).' ساعت' : null,
            $minutes < 1440 && $minutes % 60 > 0 ? ($minutes % 60).' دقیقه' : null,
        ]);

        return $parts === [] ? 'کمتر از یک دقیقه' : Jalali::digits(implode(' و ', $parts));
    }

    /** @return Builder<Complex> بی مجتمع‌های حذف‌شده، مثلِ فهرستِ «مجتمع‌ها» */
    private function complexes(User $viewer): Builder
    {
        return Complex::withoutGlobalScopes()->seenBy($viewer)->whereNull('closed_at');
    }

    /** @return Builder<Subscription> */
    private function subscriptions(User $viewer): Builder
    {
        $demo = Complex::withoutGlobalScopes()->select('id')->where('is_demo', true);

        return Subscription::withoutGlobalScopes()->when(DemoData::seenBy($viewer),
            fn (Builder $q) => $q->whereIn('complex_id', $demo),
            fn (Builder $q) => $q->where(fn (Builder $w) => $w->whereNull('complex_id')->orWhereNotIn('complex_id', $demo)));
    }

    /** @return Builder<SupportTicket> */
    private function tickets(User $viewer): Builder
    {
        return $this->ofUsers(SupportTicket::query(), $viewer);
    }

    /**
     * ردیفِ بی‌حساب (مهمان یا حسابِ حذف‌شده) دادهٔ واقعی است
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    private function ofUsers(Builder $query, User $viewer): Builder
    {
        $demo = User::withoutGlobalScopes()->select('id')->where('is_demo', true);

        return DemoData::seenBy($viewer)
            ? $query->whereIn('user_id', $demo)
            : $query->where(fn (Builder $q) => $q->whereNull('user_id')->orWhereNotIn('user_id', $demo));
    }

    private function unreadImportant(User $viewer): int
    {
        return PlatformInbox::unread($viewer)->whereIn('severity', [PlatformEvent::WARNING, PlatformEvent::CRITICAL])->count();
    }
}
