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
use App\Support\PlatformMoney;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * «ویرایشِ تعدادِ واحدها» (مرحلهٔ ۱۶ · فاز ۳؛ سندِ مدیر، تنظیماتِ اشتراک «پ»؛ تصمیمِ ت-۲).
 *
 *   افزایش (سندِ «جزئیات ۶»، بندِ ۵؛ جایگزینِ «جزئیات ۱» و «جزئیات ۳»):
 *           مبلغِ بی تخفیف = واحدهای افزوده × قیمتِ امروزِ هر واحد در ماه برای همین پلن و همین نوعِ مجتمع × روزِ مانده ÷ ۳۰
 *           مبلغِ پرداختی = همان × (۱۰۰ − درصدِ تخفیفِ مدتِ مانده) ÷ ۱۰۰
 *           تا ۳۰ روز درصدِ یک‌ماهه، تا ۶۰ روز دوماهه، تا ۹۰، ۱۸۰ و ۲۷۰ روز سه، شش و نُه‌ماهه و بیشتر یک‌ساله — همان درصدهای
 *           زنده‌ی «تنظیمات حساب» (`UnitPricing::discounts`). مثالِ سند: ۴ واحدِ پیشرفته‌ی تجاری، ۳۹۵ روز = ۱۰۵٬۳۳۳٬۳۳۳ ریال
 *           ← ۵۲٬۶۶۶٬۶۶۶ ریال. مدتِ اشتراک عوض نمی‌شود.
 *   کاهش:  بی پرداخت و بی بازپرداخت؛ ظرفیت فوراً با تعدادِ تازه سنجیده می‌شود.
 *   هر دو: تمدیدِ بعدی با تعدادِ تازه حساب می‌شود (`UnitPricing::renewalUnits`).
 *
 * روزِ مانده تا **آخرِ آخرین تمدیدِ خریده‌شده** است (همان عددِ کارتِ پلن) و یک تخفیف دارد. دوره‌های پشتِ هم که تعدادِ
 * پرداخت‌شده‌شان یکی است یک سطرند؛ دوره‌ای که از قبل برای تعدادِ بیشتری خریده شده فقط کمبودِ خودش را می‌پردازد.
 * حساب به ریال و صحیح است؛ ستون‌ها تومان‌اند و ریالِ آخر رقمِ اعشارِ آن‌هاست.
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

    /** ماهِ حساب («جزئیات ۶»، بندِ ۵): ۳۹۵ روز یعنی ۳۹۵ ÷ ۳۰ ماه */
    private const MONTH_DAYS = 30;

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
     * پیش‌نمایشِ دقیقِ تغییر — همان که فرم نشان می‌دهد و همان که هنگامِ پرداخت از نو حساب می‌شود. مبلغ‌ها تومان‌اند.
     *
     * @return array{current: int, target: int, registered: int, direction: string, amount: int|float, listAmount: int|float,
     *     discountPercent: int, days: int, coverageEnds: Carbon|null, covered: list<int>, tiers: list<array{months: int, percent: int, applied: bool}>,
     *     periods: list<array{ids: list<int>, paidUnits: int, addedUnits: int, days: int, unitPrice: int, listAmount: int|float, endsAt: Carbon}>}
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

        $running = $target > $current ? $this->running($complex) : collect();
        $lines = $this->lines($complex, $running, $current, $target);
        $days = $running->isEmpty() ? 0 : (int) $running->max(fn (Subscription $p) => self::daysUntil(Carbon::parse($p->ends_at)));
        $discounts = $this->pricing->discounts();
        $tier = $this->tierFor($days, $discounts);
        $list = array_sum(array_column($lines, 'rials'));
        $discount = $lines === [] ? 0 : $discounts[$tier];

        return [
            'current' => $current,
            'target' => $target,
            'registered' => $this->gate->occupiedUnits($complex),
            'direction' => $target > $current ? 'increase' : 'decrease',
            'amount' => self::toman(intdiv($list * (100 - $discount), 100)),
            'listAmount' => self::toman($list),
            'discountPercent' => $discount,
            'days' => $days,
            'coverageEnds' => $lines === [] ? null : $lines[array_key_last($lines)]['endsAt'],
            // پوششِ پرداخت — همان دوره‌هایی که مبلغشان حساب شد
            'covered' => array_merge(...array_column($lines, 'ids')),
            'tiers' => array_map(fn (int $months) => ['months' => $months, 'percent' => $discounts[$months], 'applied' => $months === $tier], array_keys($discounts)),
            'periods' => array_map(function (array $line): array {
                $line['listAmount'] = self::toman($line['rials']);
                unset($line['rials']);

                return $line;
            }, $lines),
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

            // دوره‌ی بی‌ثبتِ تعداد (فعال‌سازیِ دستی) همان تعدادِ پرداخت‌شده‌اش را نگه می‌دارد: کاهش و افزایشِ دوباره پولی نیست
            Subscription::query()->where('complex_id', $locked->id)->where('status', 'active')->whereNull('units')
                ->where('ends_at', '>', now())->update(['units' => $quote['current']]);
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
            'covered_periods' => $quote['covered'],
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
            'amount' => (float) $row->amount,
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
            'amount' => (float) $row->amount,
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
     * سطرهای صورت‌حساب: دوره‌های پشتِ هم با همان تعدادِ پرداخت‌شده و همان قیمت یکی می‌شوند، پس روزِ اشتراکِ تمدیدشده یک عدد است.
     *
     * @param  Collection<int, Subscription>  $running
     * @return list<array{ids: list<int>, paidUnits: int, addedUnits: int, days: int, unitPrice: int, rials: int, endsAt: Carbon}>
     */
    private function lines(Complex $complex, Collection $running, int $current, int $target): array
    {
        $lines = [];
        foreach ($running as $period) {
            // دوره‌ای که تعدادش ثبت نشده (فعال‌سازیِ دستی، پیش از ۱۶/۱) با همان واحدهای فعلی خریده شده؛ صفر گرفتنش پولِ واحدهای
            // قبلی را دوباره می‌گرفت («جزئیات ۵»، بندِ ۲)
            $paid = (int) ($period->units ?? $current);
            $ends = Carbon::parse($period->ends_at);
            // تفاضلِ دو شمارشِ از امروز، نه شمارشِ جدا: جمعِ سطرها همیشه همان روزِ مانده‌ی کارتِ پلن است
            $days = self::daysUntil($ends) - ($period->starts_at !== null ? self::daysUntil(Carbon::parse($period->starts_at)) : 0);
            if ($paid >= $target || $days <= 0) {
                continue;
            }

            $price = $this->unitPriceOf($complex, $period);
            $last = array_key_last($lines);
            if ($last !== null && $lines[$last]['paidUnits'] === $paid && $lines[$last]['unitPrice'] === $price) {
                $lines[$last]['ids'][] = $period->id;
                $lines[$last]['days'] += $days;
                $lines[$last]['endsAt'] = $ends;
            } else {
                $lines[] = ['ids' => [$period->id], 'paidUnits' => $paid, 'addedUnits' => $target - $paid, 'days' => $days, 'unitPrice' => $price, 'rials' => 0, 'endsAt' => $ends];
            }
        }

        return array_map(fn (array $line): array => [
            ...$line,
            'rials' => intdiv($line['addedUnits'] * $line['unitPrice'] * PlatformMoney::RIALS * $line['days'], self::MONTH_DAYS),
        ], $lines);
    }

    /** روز از همین حالا تا آن لحظه؛ روزِ ناقص یک روز است */
    private static function daysUntil(Carbon $moment): int
    {
        return max(0, (int) ceil(now()->diffInSeconds($moment, false) / 86400));
    }

    /** ریالِ صحیح ← تومانِ ستون‌ها؛ عددِ گرد `int` می‌ماند */
    private static function toman(int $rials): int|float
    {
        return $rials % PlatformMoney::RIALS === 0 ? intdiv($rials, PlatformMoney::RIALS) : $rials / PlatformMoney::RIALS;
    }

    /**
     * کوچک‌ترین مدتی که روزهای مانده را می‌پوشاند؛ بیش از ۹ ماه همان مدتِ یک‌ساله.
     *
     * @param  array<int, int>  $discounts  ماه ← درصد
     */
    private function tierFor(int $days, array $discounts): int
    {
        foreach (array_keys($discounts) as $months) {
            if ($days <= $months * self::MONTH_DAYS) {
                return $months;
            }
        }

        return (int) array_key_last($discounts);
    }

    /** قیمتِ امروزِ هر واحد در ماه برای پلن و نوعِ همین مجتمع؛ پلنی که دیگر فروخته نمی‌شود با قیمتِ خریدِ همان دوره */
    private function unitPriceOf(Complex $complex, Subscription $period): int
    {
        $plan = $period->planRef;
        $tier = $plan?->tier;
        $today = $tier !== null ? $this->pricing->plans($complex->type)->first(fn (Plan $p) => $p->tier === $tier)?->unit_price : null;

        foreach ([$today, $plan?->unit_price, $period->unit_price] as $price) {
            if ((int) $price > 0) {
                return (int) $price;
            }
        }

        throw DomainException::invalid('پلن فعلی این مجتمع تعرفه‌ی واحدمحور ندارد؛ ابتدا پلن را تمدید یا عوض کنید.', 'subscription.invalid_plan');
    }
}
