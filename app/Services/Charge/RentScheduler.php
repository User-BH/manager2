<?php

namespace App\Services\Charge;

use App\Enums\Feature;
use App\Models\Complex;
use App\Models\RentSchedule;
use App\Notifications\OperationNotification;
use App\Services\Completion\CompletionPolicy;
use App\Services\Operations\OperationsDesk;
use App\Services\Subscription\Entitlements;
use App\Services\Subscription\PlanGate;
use App\Support\Jalali;
use Carbon\CarbonImmutable;
use Morilog\Jalali\Jalalian;
use Throwable;

/**
 * صدورِ خودکارِ اجاره‌بها (۱۶/۹؛ «فلان روز از هر ماه»): روزی یک بار اجرا می‌شود و هر مجتمع در هر ماه یک بار صادر می‌کند.
 *
 * اگر سرور در آن روز خاموش بوده، همان ماه در اجرای بعدی صادر می‌شود. ماه پیش از صدور با یک `UPDATE` ِ شرطی «گرفته» می‌شود،
 * پس دو اجرای هم‌زمان دو بار صادر نمی‌کنند؛ اگر صدور شکست خورد پس داده می‌شود و فردا دوباره. مجتمعِ بی اشتراکِ فعال یا
 * با اطلاعاتِ ناقص — که صدورِ دستی‌اش هم بسته است — رد می‌شود و ماهش نمی‌سوزد.
 */
final class RentScheduler
{
    public function __construct(
        private readonly RentDesk $rents,
        private readonly OperationsDesk $desk,
        private readonly Entitlements $entitlements,
        private readonly PlanGate $plans,
        private readonly CompletionPolicy $completion,
    ) {}

    /** @return int شمارِ مجتمع‌هایی که امروز صادر شدند */
    public function run(): int
    {
        $today = Jalalian::fromDateTime(now(Jalali::zone()));
        $period = Jalali::currentPeriod();
        $done = 0;

        RentSchedule::withoutGlobalScopes()->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('last_period')->orWhere('last_period', '<', $period))
            ->orderBy('id')->each(function (RentSchedule $schedule) use ($today, $period, &$done): void {
                $complex = Complex::query()->find($schedule->complex_id);
                if ($today->getDay() < min($schedule->day, $today->getMonthDays()) || $complex === null || ! $this->isOpen($complex)) {
                    return;
                }
                $done += $this->issue($schedule, $complex, $period) ? 1 : 0;
            });

        return $done;
    }

    private function isOpen(Complex $complex): bool
    {
        return $complex->is_active && $complex->suspended_at === null && $this->plans->activeSubscription($complex) !== null
            && $this->entitlements->allows($complex, Feature::Rent) && $this->completion->complexMissing($complex) === [];
    }

    private function issue(RentSchedule $schedule, Complex $complex, string $period): bool
    {
        $previous = $schedule->last_period;
        $row = RentSchedule::withoutGlobalScopes()->whereKey($schedule->id);
        $claimed = (clone $row)->where('is_active', true)->where(fn ($q) => $q->whereNull('last_period')->orWhere('last_period', '<', $period))->update(['last_period' => $period]);
        if ($claimed === 0) {
            return false;
        }

        try {
            $result = $this->rents->issue($complex, [
                'period' => $period,
                'payer' => $schedule->payer,
                'all_units' => true,
                'due_date' => CarbonImmutable::now(Jalali::zone())->addDays($schedule->due_days)->toDateString(),
                'penalty_type' => $schedule->penalty_type,
                'penalty_value' => $schedule->penalty_value,
            ], null, $schedule->all_units ? null : $schedule->unit_ids);
        } catch (Throwable $e) {
            (clone $row)->update(['last_period' => $previous]);
            report($e);

            return false;
        }

        (clone $row)->update(['last_result' => json_encode([
            'issued' => $result['issued'], 'skipped' => array_slice($result['skipped'], 0, 100), 'at' => Jalali::dateTime(now()),
        ], JSON_UNESCAPED_UNICODE)]);

        $label = Jalali::periodLabel($period);
        $this->desk->notify($this->desk->managers($complex), new OperationNotification($complex->id, 'rent', match (true) {
            $result['issued'] === 0 => "اجاره‌ی {$label} خودکار صادر نشد؛ هیچ واحدی آماده نبود",
            $result['skipped'] !== [] => "اجاره‌ی {$label} برای ".Jalali::digits($result['issued']).' واحد صادر شد؛ '.Jalali::digits(count($result['skipped'])).' واحد آماده نبود',
            default => "اجاره‌ی {$label} برای ".Jalali::digits($result['issued']).' واحد خودکار صادر شد',
        }, '/rent/issue'));

        return true;
    }
}
