<?php

namespace App\Console\Commands;

use App\Enums\Feature;
use App\Enums\ManagerPermission;
use App\Models\Complex;
use App\Models\ComplexMembership;
use App\Models\GuardShift;
use App\Models\PeriodicService;
use App\Notifications\OperationNotification;
use App\Services\Account\ComplexMembers;
use App\Services\Operations\OperationsDesk;
use App\Services\Operations\ServiceSchedule;
use App\Services\Subscription\Entitlements;
use App\Support\Jalali;
use Carbon\CarbonImmutable;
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
 *
 * ردیفِ یکتای `operation_notices` پیش از فرستادن: اجرای دوباره یا هم‌زمان اعلانِ تکراری نمی‌سازد.
 */
class SendOperationAlerts extends Command
{
    protected $signature = 'operations:alerts';

    protected $description = 'هشدارِ سرویس‌های امروز و سه روزِ دیگر، و شیفت‌های نگهبانیِ امروز';

    private int $sent = 0;

    public function handle(ServiceSchedule $schedule, OperationsDesk $desk, Entitlements $entitlements): int
    {
        $today = ServiceSchedule::today();

        Complex::query()->where('is_active', true)->chunkById(100, function ($complexes) use ($schedule, $desk, $entitlements, $today): void {
            foreach ($complexes as $complex) {
                if ($entitlements->allows($complex, Feature::AutomaticAlerts)) {
                    $this->services($complex, $schedule, $desk, $today);
                    $this->guards($complex, $desk, $today);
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
