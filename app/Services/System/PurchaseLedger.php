<?php

namespace App\Services\System;

use App\Models\CheckoutIntent;
use App\Models\Complex;
use App\Models\Subscription;
use App\Models\User;
use App\Support\DemoData;
use App\Support\Jalali;
use App\Support\PlatformMoney;
use App\Support\SearchTerm;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * «خریدها» ِ سوپر ادمین (۱۶/۱۲؛ سندِ «ادمین»): همه‌ی خریدهای اولیه، تمدیدها، تغییرِ پلن‌ها و افزایشِ واحدها، با جمعِ ماهانه و
 * سالانه.
 *
 * ─── دو جدول، یک دفتر ───────────────────────────────────────────────────
 * خرید در `subscriptions` است؛ خریدِ مجتمعِ تازه تا ساخته‌شدنِ مجتمع فقط در `checkout_intents` است (در انتظار، ناموفق،
 * لغوشده، بازپرداخت‌شده). قصدی که به اشتراک رسیده فقط یک بار، از همان اشتراک، شمرده می‌شود.
 *
 * ─── آنچه این‌جا خرید نیست ──────────────────────────────────────────────
 * «فعال‌سازیِ دستی» (هدیه، بی پول). دادهٔ آزمایشی را فقط ادمینِ آزمایشی می‌بیند (`for`) — همان قاعده‌ی `PlatformOverview`، تا دو
 * عدد از یک چیز نباشد.
 *
 * ─── زمان و پول ─────────────────────────────────────────────────────────
 * خریدِ موفق مالِ لحظه‌ی پرداختش است و بقیه مالِ لحظه‌ی ثبتشان. ماه و سال شمسی‌اند و مرزشان به وقتِ تهران؛ پس در SQL با مرزهای
 * حساب‌شده جدا می‌شوند، نه با `MONTH()`. جمع فقط خریدِ موفق است. این دفتر هیچ چیزی نمی‌نویسد و هیچ مسیری برای پاک‌کردن ندارد.
 */
final class PurchaseLedger
{
    public const PER_PAGE = 20;

    /** @var array<string, string> */
    public const KINDS = ['purchase' => 'خرید اولیه', 'renewal' => 'تمدید', 'change' => 'تغییر پلن', 'units' => 'افزایش واحد'];

    /** @var array<string, string> */
    public const STATES = [
        'paid' => 'موفق', 'pending' => 'در انتظار پرداخت', 'failed' => 'ناموفق', 'canceled' => 'لغوشده', 'refunded' => 'بازپرداخت‌شده',
    ];

    private bool $demo = false;

    /** دفترِ سمتِ همین سوپر ادمین: واقعی یا آزمایشی («جزئیات ۷») */
    public function for(User $viewer): self
    {
        $ledger = clone $this;
        $ledger->demo = DemoData::seenBy($viewer);

        return $ledger;
    }

    /**
     * @param  array{kind?: string|null, state?: string|null, search?: string|null}  $filters
     * @return array{summary: array<string, int|string>, rows: list<array<string, mixed>>, meta: array{currentPage: int, lastPage: int, total: int}}
     */
    public function report(string $period, array $filters = []): array
    {
        [$from, $to] = self::bounds($period);
        $rows = fn (): Builder => $this->filtered($filters)->whereBetween('happened_at', [$from, $to]);

        $paid = $rows()->where('state', 'paid')
            ->selectRaw('count(*) as purchases, coalesce(sum(amount), 0) as total, coalesce(sum(list_amount - amount), 0) as discount')->first();

        $page = $rows()->orderByDesc('happened_at')->orderBy('source')->orderByDesc('id')->paginate(self::PER_PAGE, ['source', 'id', 'state', 'kind', 'happened_at']);

        return [
            'summary' => [
                'count' => (int) ($paid->purchases ?? 0),
                'total' => (int) ($paid->total ?? 0),
                'totalLabel' => PlatformMoney::label($paid->total ?? 0),
                'discountLabel' => PlatformMoney::label($paid->discount ?? 0),
            ],
            'rows' => $this->present(array_values($page->items())),
            'meta' => ['currentPage' => $page->currentPage(), 'lastPage' => $page->lastPage(), 'total' => $page->total()],
        ];
    }

    /**
     * جمعِ هر دوازده ماهِ یک سال، ماهِ بی‌خرید هم با صفر — با یک پرسش.
     *
     * @return list<array{period: string, label: string, count: int, total: int, totalLabel: string}>
     */
    public function months(int $year): array
    {
        $case = 'CASE';
        $bindings = [];
        for ($month = 1; $month <= 12; $month++) {
            $case .= " WHEN happened_at <= ? THEN {$month}";
            $bindings[] = Jalali::periodRange(sprintf('%04d-%02d', $year, $month))[1]->toDateTimeString();
        }

        $sums = DB::query()->fromSub(
            $this->rows()->where('state', 'paid')->whereBetween('happened_at', self::bounds((string) $year))
                ->selectRaw("{$case} END as month_number, amount", $bindings),
            'monthly',
        )->groupBy('month_number')->selectRaw('month_number, count(*) as purchases, sum(amount) as total')->get()->keyBy('month_number');

        return array_map(function (int $month) use ($year, $sums): array {
            $period = sprintf('%04d-%02d', $year, $month);
            $row = $sums->get($month);

            return [
                'period' => $period,
                'label' => Str::before(Jalali::periodLabel($period), ' '),
                'count' => (int) ($row->purchases ?? 0),
                'total' => (int) ($row->total ?? 0),
                'totalLabel' => PlatformMoney::label($row->total ?? 0),
            ];
        }, range(1, 12));
    }

    /** @return list<int> از سالِ نخستین خرید تا امسال، تازه‌ترین اول */
    public function years(): array
    {
        $current = (int) substr(Jalali::currentPeriod(), 0, 4);
        $first = $this->rows()->min('happened_at');

        return range($current, $first === null ? $current : min($current, (int) substr(Jalali::period((string) $first), 0, 4)));
    }

    /**
     * پولی که گرفته شد و به نتیجه نرسید، یا نتیجه‌اش هنوز از درگاه نیامده — کارِ آدم (۱۲/۲، ۱۶/۳).
     *
     * @return list<array<string, mixed>>
     */
    public function attention(): array
    {
        $buyers = User::withoutGlobalScopes()->select('id')->where('is_demo', true);
        $side = fn ($q) => $this->demo ? $q->whereIn('user_id', $buyers) : $q->whereNotIn('user_id', $buyers);
        $intents = CheckoutIntent::query()->with('user:id,name,phone')->where($side)
            ->where(fn ($q) => $q->where('status', CheckoutIntent::PAID)
                ->orWhere(fn ($p) => $p->where('status', CheckoutIntent::PENDING)->whereNotNull('authority')->where('created_at', '<', now()->subMinutes(30))))
            ->orderBy('id')->get()
            ->map(fn (CheckoutIntent $i): array => [
                'id' => $i->public_id,
                'refundable' => $i->status === CheckoutIntent::PAID,
                'problem' => $i->status === CheckoutIntent::PAID ? 'پرداخت شد ولی مجتمع ساخته نشد' : 'نتیجه‌ی درگاه هنوز نیامده',
                'title' => $i->complex_name.' · '.$i->plan_name,
                'buyerName' => $i->user?->name,
                'buyerPhone' => $i->user?->phone,
                'amountLabel' => PlatformMoney::label($i->amount),
                'transactionId' => $i->tracking_code,
                'reason' => $i->failure_reason,
                'at' => Jalali::dateTime($i->created_at),
            ]);

        $units = Subscription::withoutGlobalScopes()->with(['user:id,name,phone', 'complex', 'planRef'])->where('status', 'paid')
            ->whereIn('complex_id', Complex::withoutGlobalScopes()->select('id')->where('is_demo', $this->demo))->orderBy('id')->get()
            ->map(fn (Subscription $s): array => [
                'id' => 'subscription-'.$s->id,
                'refundable' => false,
                'problem' => 'پول افزایش واحد گرفته شد ولی دوره‌اش قبل از تأیید تمام شده بود',
                'title' => ($s->complex->name ?? '—').' · '.$s->planLabel(),
                'buyerName' => $s->user?->name,
                'buyerPhone' => $s->user?->phone,
                'amountLabel' => PlatformMoney::label($s->amount),
                'transactionId' => $s->tracking_code ?? $s->ref_id,
                'reason' => $s->review_note,
                'at' => Jalali::dateTime($s->paid_at ?? $s->created_at),
            ]);

        return [...$intents->all(), ...$units->all()];
    }

    /**
     * مرزِ یک ماه (`1405-10`) یا یک سال (`1405`).
     *
     * @return array{0: string, 1: string}
     */
    private static function bounds(string $period): array
    {
        $isYear = strlen($period) === 4;

        return [
            Jalali::periodRange($isYear ? $period.'-01' : $period)[0]->toDateTimeString(),
            Jalali::periodRange($isYear ? $period.'-12' : $period)[1]->toDateTimeString(),
        ];
    }

    /** @param  array{kind?: string|null, state?: string|null, search?: string|null}  $filters */
    private function filtered(array $filters): Builder
    {
        $term = SearchTerm::parse((string) ($filters['search'] ?? ''));

        return $this->rows()
            ->when($filters['kind'] ?? null, fn (Builder $q, string $kind) => $q->where('kind', $kind))
            ->when($filters['state'] ?? null, fn (Builder $q, string $state) => $q->where('state', $state))
            ->when($term->isSearchable(), fn (Builder $q) => SearchTerm::loose($q, ['buyer_name', 'complex_name', 'buyer_phone', 'transaction_id'], $term->text));
    }

    /** دفترِ یکی‌شده: هر ردیف یک خرید */
    private function rows(): Builder
    {
        // خریدی که هنوز مجتمعی نساخته از روی خریدارش شناخته می‌شود
        $operational = fn (Builder $q) => $q->where('complexes.is_demo', $this->demo)
            ->orWhere(fn (Builder $w) => $w->whereNull('complexes.id')->whereRaw('coalesce(users.is_demo, 0) = ?', [(int) $this->demo]));

        $subscriptions = DB::table('subscriptions')
            ->leftJoin('complexes', 'complexes.id', '=', 'subscriptions.complex_id')
            ->leftJoin('users', 'users.id', '=', 'subscriptions.user_id')
            ->where($operational)->where('subscriptions.method', '!=', 'manual')
            ->selectRaw("'subscription' as source, subscriptions.id as id, coalesce(subscriptions.paid_at, subscriptions.created_at) as happened_at,
                case when subscriptions.paid_at is not null then 'paid' when subscriptions.status = 'pending' then 'pending'
                    when subscriptions.status = 'canceled' then 'canceled' else 'failed' end as state,
                coalesce(subscriptions.purchase_kind, 'purchase') as kind, subscriptions.amount as amount,
                coalesce(subscriptions.list_amount, subscriptions.amount) as list_amount,
                complexes.name as complex_name, users.name as buyer_name, users.phone as buyer_phone,
                coalesce(subscriptions.tracking_code, subscriptions.ref_id) as transaction_id");

        $intents = DB::table('checkout_intents')
            ->leftJoin('complexes', 'complexes.id', '=', 'checkout_intents.complex_id')
            ->leftJoin('users', 'users.id', '=', 'checkout_intents.user_id')
            ->where($operational)->whereNull('checkout_intents.subscription_id')
            ->selectRaw("'intent' as source, checkout_intents.id as id, coalesce(checkout_intents.paid_at, checkout_intents.created_at) as happened_at,
                case checkout_intents.status when 'refunded' then 'refunded' when 'paid' then 'paid' when 'pending' then 'pending'
                    when 'cancelled' then 'canceled' else 'failed' end as state,
                'purchase' as kind, checkout_intents.amount as amount,
                coalesce(checkout_intents.list_amount, checkout_intents.amount) as list_amount,
                checkout_intents.complex_name as complex_name, users.name as buyer_name, users.phone as buyer_phone,
                coalesce(checkout_intents.tracking_code, checkout_intents.authority) as transaction_id");

        return DB::query()->fromSub($subscriptions->unionAll($intents), 'purchases');
    }

    /**
     * @param  list<\stdClass>  $rows
     * @return list<array<string, mixed>>
     */
    private function present(array $rows): array
    {
        $ids = fn (string $source) => array_map(fn (\stdClass $r) => $r->id, array_filter($rows, fn (\stdClass $r) => $r->source === $source));
        $subscriptions = Subscription::withoutGlobalScopes()->with(['user:id,name,phone', 'complex', 'planRef'])->findMany($ids('subscription'))->keyBy('id');
        $intents = CheckoutIntent::query()->with(['user:id,name,phone', 'plan'])->findMany($ids('intent'))->keyBy('id');

        return array_map(function (\stdClass $row) use ($subscriptions, $intents): array {
            $purchase = $row->source === 'subscription' ? $subscriptions[$row->id] : $intents[$row->id];
            $isSubscription = $purchase instanceof Subscription;
            $list = $purchase->list_amount ?? $purchase->amount;

            return [
                'id' => $row->source.'-'.$row->id,
                'buyerId' => $purchase->user_id,
                'buyerName' => $purchase->user?->name,
                'buyerPhone' => $purchase->user?->phone,
                'complexId' => $purchase->complex_id,
                'complexName' => $isSubscription ? $purchase->complex?->name : $purchase->complex_name,
                'complexTypeLabel' => $isSubscription ? $purchase->complex?->type->label() : $purchase->complex_type->label(),
                'kind' => $row->kind,
                'kindLabel' => self::KINDS[$row->kind] ?? $row->kind,
                'planLabel' => ($isSubscription ? $purchase->planRef?->tier?->label() : $purchase->plan?->tier?->label())
                    ?? ($isSubscription ? $purchase->planLabel() : $purchase->plan_name),
                'units' => $purchase->units,
                // افزایشِ واحد دوره‌ی تازه نیست؛ مدتی ندارد
                'months' => $row->kind === 'units' ? null : (int) $purchase->months,
                'listAmountLabel' => PlatformMoney::label($list),
                'discountPercent' => (int) $purchase->discount_percent,
                'discountLabel' => PlatformMoney::label((float) $list - (float) $purchase->amount),
                'amountLabel' => PlatformMoney::label($purchase->amount),
                'date' => Jalali::date((string) $row->happened_at),
                'time' => Jalali::date((string) $row->happened_at, 'H:i'),
                'transactionId' => $isSubscription ? ($purchase->tracking_code ?? $purchase->ref_id) : ($purchase->tracking_code ?? $purchase->authority),
                'state' => $row->state,
                'stateLabel' => self::STATES[$row->state] ?? $row->state,
                // رسیدِ خریدهای پیش از ۱۲/۲ (سابقه)
                'receiptUrl' => $isSubscription && filled($purchase->receipt_path) ? route('api.system.subscriptions.receipt', $purchase) : null,
            ];
        }, $rows);
    }
}
