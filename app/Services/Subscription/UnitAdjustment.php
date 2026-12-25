<?php

namespace App\Services\Subscription;

use App\Enums\SubscriptionPlan;
use App\Exceptions\DomainException;
use App\Models\Complex;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Units\UnitDeclarations;
use App\Support\Audit;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * «ویرایشِ تعدادِ واحدها» (مرحلهٔ ۱۶ · فاز ۳؛ سندِ مدیر، تنظیماتِ اشتراک «پ»؛ تصمیمِ ت-۲).
 *
 *   افزایش: فقط واحدهای افزوده × همان مبلغی که هر واحد هنگامِ خریدِ دوره داشت (قیمتِ ماهانه × همه‌ی ماه‌های دوره، با درصدِ
 *           تخفیفِ همان دوره). روزهای گذشته چیزی کم نمی‌کند و مدت عوض نمی‌شود (سندِ «جزئیات ۱»، بندِ ۴؛ جایگزینِ ت-۲):
 *           پایه‌ی تجاریِ یک‌ساله = ۱۰۰٬۰۰۰ × ۱۲ × ۵۰٪ = ۶۰۰٬۰۰۰ تومان برای هر واحدِ افزوده، در هر روزِ سال.
 *   کاهش:  بی پرداخت و بی بازپرداخت؛ ظرفیت فوراً با تعدادِ تازه سنجیده می‌شود.
 *   هر دو: تمدیدِ بعدی با تعدادِ تازه حساب می‌شود (`UnitPricing::renewalUnits`).
 *
 * مبلغ برای **هر دوره‌ی پرداخت‌شده** جدا حساب می‌شود (دوره‌ی جاری و تمدیدهای صف‌شده‌ی پشتش)، چون هر دوره با تعداد و
 * تخفیفِ خودش خریده شده: واحدی که در یک دوره پرداخت شده دوباره گرفته نمی‌شود (مثالِ سند: ۱۰ ← ۲۰ فقط ۱۰ واحد).
 *
 * 🔴 مقاوم در برابرِ دستکاری و هم‌زمانی (فایلِ اجرایی ۲۳۷): مبلغ فقط این‌جا و از داده‌ی سرور حساب می‌شود؛ ردیفِ
 * `purchase_kind = units` تا تأییدِ مستقلِ درگاه `pending` است و اعمالش زیرِ قفلِ همان ردیف و دوره‌ها، یک بار. پوششِ
 * پرداخت (`covered_periods`: شناسه‌ی دوره‌هایی که مبلغشان حساب شد) در لحظه‌ی شروع ثابت می‌شود: تمدید یا **پلنِ دیگری**
 * که بعد از آن خریده شود از این پرداخت واحدِ رایگان نمی‌گیرد، و ظرفیتِ مؤثر هرگز از پرداخت‌شده‌ی دوره‌ی جاری بیشتر نیست
 * (`PlanGate::purchasedUnits`). اگر هیچ‌کدام از آن دوره‌ها نمانده باشد، پول گرفته شده ولی چیزی برای اعمال نیست: ردیف
 * `paid` می‌ماند تا آدم تکلیفش را روشن کند (همتای `CheckoutIntent::PAID`) — نه «اعمال شد»، نه «ناموفق».
 */
final class UnitAdjustment
{
    public const KIND = 'units';

    public function __construct(
        private readonly PlanGate $gate,
        private readonly UnitPricing $pricing,
        private readonly UnitDeclarations $declarations,
    ) {}

    /** تعدادِ واحدی که مدیر امروز دارد (پیش‌فرضِ فرم و مبنای مقایسه) */
    public function currentUnits(Complex $complex): int
    {
        return $this->pricing->renewalUnits($complex);
    }

    /**
     * پیش‌نمایشِ دقیقِ تغییر — همان که فرم نشان می‌دهد و همان که هنگامِ پرداخت از نو حساب می‌شود.
     *
     * @return array{current: int, target: int, registered: int, direction: string, amount: int, listAmount: int,
     *     discountPercent: int, coverageEnds: Carbon|null, periods: list<array{id: int, paidUnits: int, addedUnits: int,
     *     months: int, unitPrice: int, discountPercent: int, unitAmount: int, listAmount: int, amount: int, endsAt: Carbon}>}
     */
    public function quote(Complex $complex, int $target): array
    {
        if ($target < 1 || $target > UnitPricing::MAX_UNITS) {
            throw DomainException::invalid('تعداد واحد باید بین ۱ و '.UnitPricing::MAX_UNITS.' باشد.', 'subscription.invalid_units');
        }

        $current = $this->currentUnits($complex);
        if ($target === $current) {
            throw DomainException::invalid('تعداد جدید با تعداد فعلی واحدها یکی است.', 'subscription.units_unchanged');
        }

        $periods = [];
        if ($target > $current) {
            foreach ($this->running($complex) as $period) {
                $periods[] = $this->periodCharge($complex, $period, $target);
            }
            $periods = array_values(array_filter($periods, fn (array $p) => $p['addedUnits'] > 0));
        }

        $first = $this->gate->activeSubscription($complex);
        $coverage = collect($periods)->max('endsAt');

        return [
            'current' => $current,
            'target' => $target,
            'registered' => $this->gate->occupiedUnits($complex),
            'direction' => $target > $current ? 'increase' : 'decrease',
            'amount' => array_sum(array_column($periods, 'amount')),
            'listAmount' => array_sum(array_column($periods, 'listAmount')),
            'discountPercent' => $periods[0]['discountPercent'] ?? $this->discountOf($first),
            'coverageEnds' => $coverage !== null ? Carbon::parse($coverage) : null,
            'periods' => $periods,
        ];
    }

    /**
     * تغییرِ بی‌پرداخت — کاهش، یا افزایشی که چیزی برای پرداخت ندارد (واحدها پیش‌تر در همین دوره پرداخت شده‌اند، یا
     * دوره‌ی فعالی نیست و تعدادِ تازه فقط مبنای خریدِ بعدی است). زیرِ قفلِ مجتمع از نو حساب می‌شود: درخواستی که در فاصله‌ی
     * پیش‌نمایش تا تأیید پولی شده باشد این‌جا رد می‌شود.
     */
    public function applyWithoutPayment(Complex $complex, User $actor, int $target): Complex
    {
        return DB::transaction(function () use ($complex, $actor, $target): Complex {
            $locked = Complex::query()->lockForUpdate()->findOrFail($complex->id);
            $quote = $this->quote($locked, $target);

            if ($quote['amount'] > 0) {
                throw DomainException::invalid('افزایش واحد پرداخت لازم دارد؛ از دکمه‌ی پرداخت استفاده کنید.', 'subscription.units_payment_required');
            }

            $locked->forceFill(['units_purchased' => $target])->save();
            // اعلام‌هایی که بی‌ظرفیت مانده بودند (۱۶/۵)
            $this->declarations->reconcile($locked);

            Audit::log('subscription.units_changed', $quote['direction'] === 'decrease'
                ? 'کاهش تعداد واحدهای اشتراک (بدون بازپرداخت)'
                : 'افزایش تعداد واحدهای اشتراک (پیش‌تر پرداخت‌شده)', $locked, [
                    'from' => $quote['current'],
                    'to' => $target,
                    'by' => $actor->id,
                ], $locked->id);

            return $locked;
        }, attempts: 3);
    }

    /** ردیفِ در انتظارِ درگاه برای افزایشِ پولی؛ مبلغ از همین سرویس، هرگز از درخواست */
    public function begin(Complex $complex, User $buyer, int $target): Subscription
    {
        $quote = $this->quote($complex, $target);

        if ($quote['amount'] <= 0) {
            throw DomainException::invalid('این تغییر پرداختی ندارد و بدون درگاه ثبت می‌شود.', 'subscription.units_no_payment');
        }

        $active = $this->gate->activeSubscription($complex);

        return Subscription::query()->forceCreate([
            'complex_id' => $complex->id,
            'user_id' => $buyer->id,
            'plan' => SubscriptionPlan::Pro->value,
            'plan_id' => $active?->plan_id,
            'status' => 'pending',
            'method' => 'online',
            'purchase_kind' => self::KIND,
            'amount' => $quote['amount'],
            'months' => 0,
            'units' => $target,
            'list_amount' => $quote['listAmount'],
            'discount_percent' => $quote['discountPercent'],
            // پوششِ این پرداخت — همان دوره‌هایی که مبلغشان حساب شد، نه دوره‌ای که بعداً خریده شود
            'covered_periods' => array_column($quote['periods'], 'id'),
            'starts_at' => now(),
            'ends_at' => $quote['coverageEnds'],
        ]);
    }

    /**
     * درگاه تأیید کرد — درونِ قفل و تراکنشِ `SubscriptionRenewal::complete` (ردیف `pending` و کدِ رهگیری سنجیده شده).
     * دوره‌هایی که پوشش داده شدند و هنوز فعال‌اند تعدادِ تازه را می‌گیرند و ظرفیتِ مجتمع همان می‌شود.
     */
    public function applyPaid(Subscription $row, string $tracking): Subscription
    {
        $target = (int) $row->units;

        $covered = Subscription::query()->where('complex_id', $row->complex_id)
            ->where('status', 'active')
            ->where('ends_at', '>', now())
            ->whereKey($row->covered_periods ?? [])
            ->lockForUpdate()
            ->get();

        if ($covered->isEmpty()) {
            return $this->holdForReview($row, $tracking);
        }

        foreach ($covered as $period) {
            if ((int) $period->units < $target) {
                $period->forceFill(['units' => $target])->save();
            }
        }

        $complex = Complex::query()->whereKey($row->complex_id)->lockForUpdate()->first();
        if ($complex !== null) {
            $complex->forceFill(['units_purchased' => $target])->save();
            $this->declarations->reconcile($complex);
        }

        $row->update([
            'status' => 'applied',
            'tracking_code' => $tracking,
            'paid_at' => now(),
        ]);

        Audit::log('subscription.units_increased', 'افزایش تعداد واحدهای اشتراک با پرداخت آنلاین', $row, [
            'units' => $target,
            'amount' => (int) $row->amount,
            'tracking_code' => $tracking,
            'periods' => $covered->pluck('id')->all(),
        ], $row->complex_id);

        return $row;
    }

    /** پول گرفته شد ولی دوره‌ای که برایش پرداخت شده بود پیش از تأیید خاتمه یافت (تغییرِ پلن یا پایانِ دوره) */
    private function holdForReview(Subscription $row, string $tracking): Subscription
    {
        $row->update([
            'status' => 'paid',
            'tracking_code' => $tracking,
            'paid_at' => now(),
            'review_note' => 'پرداخت افزایش واحد تأیید شد ولی دوره‌ی اشتراکش قبل از آن تمام شده بود؛ واحدی افزوده نشد — بازپرداخت لازم است.',
        ]);

        Audit::log('subscription.units_unapplied', 'پرداخت افزایش واحد اعمال نشد؛ دوره‌ی اشتراکش تمام شده بود', $row, [
            'units' => (int) $row->units,
            'amount' => (int) $row->amount,
            'tracking_code' => $tracking,
            'periods' => $row->covered_periods,
        ], $row->complex_id);

        return $row;
    }

    /** @return Collection<int, Subscription> دوره‌ی جاری و تمدیدهای صف‌شده، به ترتیب */
    private function running(Complex $complex): Collection
    {
        return Subscription::query()->where('complex_id', $complex->id)
            ->where('status', 'active')
            ->where('ends_at', '>', now())
            ->with('planRef')
            ->orderBy('starts_at')
            ->get();
    }

    /**
     * @return array{id: int, paidUnits: int, addedUnits: int, months: int, unitPrice: int, discountPercent: int,
     *     unitAmount: int, listAmount: int, amount: int, endsAt: Carbon}
     */
    private function periodCharge(Complex $complex, Subscription $period, int $target): array
    {
        $paid = (int) ($period->units ?? $complex->units_purchased ?? 0);
        $added = max(0, $target - $paid);
        $ends = Carbon::parse($period->ends_at);
        $months = $this->monthsOf($period, $ends);
        $unitPrice = $this->unitPriceOf($complex, $period);
        $discount = $this->discountOf($period);
        $list = $unitPrice * $added * $months;

        return [
            'id' => $period->id,
            'paidUnits' => $paid,
            'addedUnits' => $added,
            'months' => $months,
            'unitPrice' => $unitPrice,
            'discountPercent' => $discount,
            'unitAmount' => intdiv($unitPrice * $months * (100 - $discount), 100),
            'listAmount' => $list,
            'amount' => intdiv($list * (100 - $discount), 100),
            'endsAt' => $ends,
        ];
    }

    /** ماه‌های خریداری‌شده‌ی دوره؛ دوره‌ی بی‌ماه (فعال‌سازیِ دستی) از طولِ خودش، و دست‌کم یک ماه */
    private function monthsOf(Subscription $period, Carbon $ends): int
    {
        if ((int) $period->months > 0) {
            return (int) $period->months;
        }

        return max(1, $period->starts_at !== null ? (int) round(Carbon::parse($period->starts_at)->diffInDays($ends) / 30.4) : 1);
    }

    /** قیمتِ ماهانه‌ی هر واحد در لحظه‌ی خریدِ همان دوره؛ خریدِ بی‌ثبت با قیمتِ امروزِ همان سطح */
    private function unitPriceOf(Complex $complex, Subscription $period): int
    {
        if ((int) $period->unit_price > 0) {
            return (int) $period->unit_price;
        }

        $plan = $period->planRef;
        if ($plan instanceof Plan && (int) $plan->unit_price > 0) {
            return (int) $plan->unit_price;
        }

        $tier = $plan?->tier;
        $price = $tier !== null ? $this->pricing->plans($complex->type)->first(fn (Plan $p) => $p->tier === $tier)?->unit_price : null;

        if ((int) $price <= 0) {
            throw DomainException::invalid('پلن فعلی این مجتمع تعرفه‌ی واحدمحور ندارد؛ ابتدا پلن را تمدید یا عوض کنید.', 'subscription.invalid_plan');
        }

        return (int) $price;
    }

    private function discountOf(?Subscription $period): int
    {
        if ($period === null) {
            return 0;
        }

        return (int) ($period->discount_percent ?? UnitPricing::DISCOUNTS[(int) $period->months] ?? 0);
    }
}
