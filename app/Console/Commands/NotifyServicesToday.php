<?php

namespace App\Console\Commands;

use App\Models\Complex;
use App\Models\ComplexMembership;
use App\Models\PeriodicService;
use App\Notifications\OperationNotification;
use App\Services\Account\ComplexMembers;
use App\Services\Operations\ServiceSchedule;
use Illuminate\Console\Command;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * اعلانِ سرویس‌های امروز به اعضای مجتمع (۱۴/۶؛ سندِ مدیر ۱۸.۲). ردیفِ یکتای `service_notices` پیش از فرستادن: اجرای دوباره یا
 * هم‌زمان اعلانِ تکراری نمی‌سازد.
 */
class NotifyServicesToday extends Command
{
    protected $signature = 'services:notify-today';

    protected $description = 'اعلانِ سرویس‌های دوره‌ایِ امروز به اعضای هر مجتمع';

    public function handle(ServiceSchedule $schedule): int
    {
        $today = ServiceSchedule::today();
        $sent = 0;

        PeriodicService::withoutGlobalScopes()->where('status', PeriodicService::ACTIVE)->whereDate('start_date', '<=', $today->toDateString())
            ->chunkById(200, function ($services) use ($schedule, $today, &$sent): void {
                foreach ($services as $service) {
                    if (! $schedule->occursOn($service, $today)) {
                        continue;
                    }

                    try {
                        DB::table('service_notices')->insert(['periodic_service_id' => $service->id, 'occurs_on' => $today->toDateString(), 'created_at' => now(), 'updated_at' => now()]);
                    } catch (UniqueConstraintViolationException) {
                        continue;
                    }

                    $complex = Complex::query()->find($service->complex_id);
                    if ($complex === null || ! $complex->is_active) {
                        continue;
                    }
                    $members = ComplexMembers::query($complex->id, ComplexMembership::ROLES)->where('users.is_active', true)->get();
                    Notification::send($members, new OperationNotification($complex->id, 'service_today', 'برنامه‌ی امروز: '.$service->title.' ساعت '.$service->start_time, '/services'));
                    $sent++;
                }
            });

        if ($sent > 0) {
            $this->info("{$sent} اعلانِ سرویس فرستاده شد.");
        }

        return self::SUCCESS;
    }
}
