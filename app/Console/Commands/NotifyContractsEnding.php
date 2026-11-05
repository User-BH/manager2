<?php

namespace App\Console\Commands;

use App\Enums\Feature;
use App\Enums\ManagerPermission;
use App\Models\Complex;
use App\Models\Contract;
use App\Models\User;
use App\Notifications\OperationNotification;
use App\Services\Operations\OperationsDesk;
use App\Services\Operations\ServiceSchedule;
use App\Services\Subscription\Entitlements;
use App\Support\Jalali;
use Illuminate\Console\Command;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * هشدارِ نزدیکیِ پایانِ قرارداد (۱۴/۷؛ سندِ مدیر ۲۲.۳): از تاریخِ واقعیِ قرارداد، در آستانه‌ی انتخابیِ مدیر و هفت روز مانده. ردیفِ یکتای
 * `contract_notices` اجرای دوباره را بی‌اثر می‌کند و تمدید (تاریخِ تازه) آستانه‌ها را از نو می‌سازد. گیرنده: مدیران و طرفین؛ خصوصی فقط
 * طرفین. پلنِ تمام‌شده هشدار نمی‌گیرد و داده‌اش می‌ماند.
 */
class NotifyContractsEnding extends Command
{
    private const FINAL_DAYS = 7;

    protected $signature = 'contracts:notify-ending';

    protected $description = 'هشدارِ قراردادهای نزدیک به پایان به مدیران و طرفین';

    public function handle(OperationsDesk $operations, Entitlements $entitlements): int
    {
        $today = ServiceSchedule::today();
        $sent = 0;

        Contract::withoutGlobalScopes()->where('status', Contract::ACTIVE)->whereNotNull('ends_on')
            ->whereDate('ends_on', '>=', $today->toDateString())->with('parties')
            ->chunkById(200, function ($contracts) use ($operations, $entitlements, $today, &$sent): void {
                foreach ($contracts as $contract) {
                    $ends = $contract->ends_on->toDateString();
                    $left = (int) $today->diffInDays($ends);
                    $threshold = collect([$contract->alert_days, self::FINAL_DAYS])->filter(fn ($d) => $d !== null && $left <= $d)->min();
                    if ($threshold === null) {
                        continue;
                    }

                    $complex = Complex::query()->find($contract->complex_id);
                    if ($complex === null || ! $complex->is_active || ! $entitlements->allows($complex, Feature::Contracts)) {
                        continue;
                    }

                    try {
                        DB::table('contract_notices')->insert(['contract_id' => $contract->id, 'ends_on' => $ends, 'days_before' => $threshold, 'created_at' => now(), 'updated_at' => now()]);
                    } catch (UniqueConstraintViolationException) {
                        continue;
                    }

                    $parties = User::query()->whereIn('id', $contract->parties->pluck('user_id')->filter())->get();
                    $users = $contract->is_private ? $parties : $operations->managers($complex, ManagerPermission::Documents)->concat($parties)->unique('id');
                    Notification::send($users, new OperationNotification($complex->id, 'contract_ending', 'پایانِ قرارداد در '.Jalali::date($ends).': '.$contract->title, '/contracts/'.$contract->id));
                    $sent++;
                }
            });

        if ($sent > 0) {
            $this->info("{$sent} هشدارِ قرارداد فرستاده شد.");
        }

        return self::SUCCESS;
    }
}
