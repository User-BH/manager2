<?php

namespace App\Console\Commands;

use App\Enums\Feature;
use App\Enums\ManagerPermission;
use App\Models\AdBooking;
use App\Models\Complex;
use App\Models\ComplexMembership;
use App\Models\ContractTerm;
use App\Models\GuardShift;
use App\Models\PeriodicService;
use App\Notifications\OperationNotification;
use App\Services\Account\ComplexMembers;
use App\Services\Operations\OperationsDesk;
use App\Services\Operations\ServiceSchedule;
use App\Services\Subscription\Entitlements;
use App\Support\Jalali;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Console\Command;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * «هشدارِ خودکارِ روزهای سرویس‌های دوره‌ای و نگهبانی» (۱۶/۱۰) — قابلیتِ پلنِ پیشرفته (سندِ «اولیه»).
 *
 *   • سرویسِ امروز ← همه‌ی اعضا.
 *   • سرویسِ سه روزِ دیگر ← مدیران («۳ روز مانده به زمانِ سرویس»). سرویسی که زودتر از آن هم نوبت دارد (مثلاً هرروزه) این
 *     هشدار را نمی‌سازد؛ وگرنه هر روز یکی می‌آمد.
 *   • شیفت‌های امروز ← مدیران، یک خبر برای هر مجتمع.
 *   • پایانِ قراردادِ افراد (۳۰ و ۷ روز مانده) و پایانِ رزروِ فضای تبلیغاتی (۷ روز مانده) ← مدیرِ اصلی (۱۶/۱۱). تمدید تاریخِ تازه
 *     است و آستانه‌ها را از نو می‌سازد.
 *
 * ردیفِ یکتای `operation_notices` پیش از فرستادن: اجرای دوباره یا هم‌زمان اعلانِ تکراری نمی‌سازد.
 */
class SendOperationAlerts extends Command
{
    protected $signature = 'operations:alerts';

    protected $description = 'هشدارِ سرویس‌های امروز و سه روزِ دیگر، شیفت‌های نگهبانیِ امروز، و قرارداد و تبلیغِ رو به پایان';

    private int $sent = 0;

    public function handle(ServiceSchedule $schedule, OperationsDesk $desk, Entitlements $entitlements): int
    {
        $today = ServiceSchedule::today();

        Complex::query()->where('is_active', true)->chunkById(100, function ($complexes) use ($schedule, $desk, $entitlements, $today): void {
            foreach ($complexes as $complex) {
                if ($entitlements->allows($complex, Feature::AutomaticAlerts)) {
                    $this->services($complex, $schedule, $desk, $today);
                    $this->guards($complex, $desk, $today);
                    $this->endings($complex, $desk, $entitlements, $today);
                }
            }
        });

        if ($this->sent > 0) {
            $this->info("{$this->sent} هشدار فرستاده شد.");
        }

        return self::SUCCESS;
    }

    private function services(Complex $complex, ServiceSchedule $schedule, OperationsDesk $desk, CarbonImmutable $today): void
    {
        $services = PeriodicService::withoutGlobalScopes()->where('complex_id', $complex->id)->where('status', PeriodicService::ACTIVE)
            ->whereDate('start_date', '<=', $today->addDays(3)->toDateString())->get();

        foreach ($services as $service) {
            if ($schedule->occursOn($service, $today) && $this->claim('service_today', $service->id, $today)) {
                $desk->notify(
                    ComplexMembers::query($complex->id, ComplexMembership::ROLES)->where('users.is_active', true)->get(),
                    new OperationNotification($complex->id, 'service_today', 'برنامه‌ی امروز: '.$service->title.' ساعت '.$service->start_time, '/services/list'),
                );
            }

            $soon = $today->addDays(3);
            $sooner = $schedule->occursOn($service, $today->addDay()) || $schedule->occursOn($service, $today->addDays(2));
            if (! $sooner && $schedule->occursOn($service, $soon) && $this->claim('service_upcoming', $service->id, $soon)) {
                $desk->notify(
                    $desk->managers($complex, ManagerPermission::PeriodicServices),
                    new OperationNotification($complex->id, 'service_upcoming', 'سه روز تا «'.$service->title.'»: '.Jalali::date($soon->toDateString()).' ساعت '.$service->start_time, '/services/list'),
                );
            }
        }
    }

    private function guards(Complex $complex, OperationsDesk $desk, CarbonImmutable $today): void
    {
        $shifts = GuardShift::withoutGlobalScopes()->where('complex_id', $complex->id)->where('status', GuardShift::SCHEDULED)
            ->where('starts_at', '>=', ServiceSchedule::stored($today))->where('starts_at', '<', ServiceSchedule::stored($today->addDay()))
            ->with(['guardMember' => fn ($q) => $q->withoutGlobalScopes()->select(['id', 'name'])])->orderBy('starts_at')->get();

        if ($shifts->isEmpty() || ! $this->claim('guard_today', $complex->id, $today)) {
            return;
        }

        $names = $shifts->take(4)->map(fn (GuardShift $s) => ($s->guardMember->name ?? '—').' '.ServiceSchedule::local($s->starts_at)->format('H:i'))->implode('، ');
        $desk->notify(
            $desk->managers($complex, ManagerPermission::Guards),
            new OperationNotification($complex->id, 'guard_today', 'نگهبانیِ امروز: '.$names, '/guards/list'),
        );
    }

    private function endings(Complex $complex, OperationsDesk $desk, Entitlements $entitlements, CarbonImmutable $today): void
    {
        $left = fn (CarbonInterface $ends): int => (int) $today->diffInDays(CarbonImmutable::parse($ends->toDateString(), $today->getTimezone()));

        if ($entitlements->allows($complex, Feature::Contracts)) {
            $terms = ContractTerm::withoutGlobalScopes()->where('complex_id', $complex->id)->with('user:id,name')
                ->whereDate('ends_on', '>=', $today->toDateString())->whereDate('ends_on', '<=', $today->addDays(30)->toDateString())->get();
            foreach ($terms as $term) {
                $ends = $term->ends_on;
                if ($ends !== null && $this->claim($left($ends) <= 7 ? 'contract_end_7' : 'contract_end_30', $term->id, CarbonImmutable::parse($ends->toDateString()))) {
                    $desk->notify($desk->managers($complex), new OperationNotification($complex->id, 'contract_ending', 'پایانِ قراردادِ '.($term->user->name ?? '—').': '.Jalali::date($ends->toDateString()), '/contracts/people/'.$term->user_id));
                }
            }
        }

        if ($entitlements->allows($complex, Feature::AdSpaces)) {
            $bookings = AdBooking::withoutGlobalScopes()->where('complex_id', $complex->id)->whereNull('cancelled_at')->with(['space' => fn ($q) => $q->withoutGlobalScopes()])
                ->whereDate('ends_on', '>=', $today->toDateString())->whereDate('ends_on', '<=', $today->addDays(7)->toDateString())->get();
            foreach ($bookings as $booking) {
                if ($this->claim('ad_end', $booking->id, CarbonImmutable::parse($booking->ends_on->toDateString()))) {
                    $desk->notify($desk->managers($complex), new OperationNotification($complex->id, 'ad_ending', 'پایانِ تبلیغِ «'.$booking->brand.'» در '.($booking->space->name ?? '—').': '.Jalali::date($booking->ends_on->toDateString()), '/ad-spaces/'.$booking->ad_space_id));
                }
            }
        }
    }

    private function claim(string $kind, int $subject, CarbonImmutable $day): bool
    {
        try {
            DB::table('operation_notices')->insert(['kind' => $kind, 'subject_id' => $subject, 'occurs_on' => $day->toDateString(), 'created_at' => now(), 'updated_at' => now()]);
        } catch (UniqueConstraintViolationException) {
            return false;
        }
        $this->sent++;

        return true;
    }
}
