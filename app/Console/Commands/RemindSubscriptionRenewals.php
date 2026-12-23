<?php

namespace App\Console\Commands;

use App\Models\Complex;
use App\Models\Subscription;
use App\Notifications\SubscriptionRenewalReminder;
use App\Services\Operations\OperationsDesk;
use App\Services\Operations\ServiceSchedule;
use App\Support\Jalali;
use Illuminate\Console\Command;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * یادآورِ تمدیدِ اشتراک (مرحلهٔ ۱۶ · فاز ۳؛ سندِ مدیر، تنظیماتِ اشتراک؛ فایلِ اجرایی، «یادآوری تمدید»).
 *
 *   - پنج روز مانده به پایانِ **پرداخت‌شده** (دوره‌ی جاری و هر تمدیدِ صف‌شده): نخستین یادآور؛
 *   - هر روزِ کمتر از پنج روز، تا وقتی تمدید یا پلنِ تازه خریده نشده: یک یادآور در روز؛
 *   - تمدید یا پلنِ تازه پایان را دور می‌کند (یا دوره‌ی جاری را `replaced`)، پس یادآور خودش متوقف می‌شود.
 *
 * 🔴 یکتا برای هر (اشتراک، روز) با ردیفِ `subscription_reminders`: اجرای دوباره یا دو اجرای هم‌زمان اعلانِ تکراری
 * نمی‌سازد — ردیف پیش از فرستادن درج می‌شود و نقضِ یکتایی یعنی «امروز فرستاده شده». گیرنده فقط مدیرِ اصلی است، چون
 * خرید و تمدید فقط با اوست (`SubscriptionPolicy::purchase`).
 */
class RemindSubscriptionRenewals extends Command
{
    public const FIRST_NOTICE_DAYS = 5;

    protected $signature = 'subscriptions:remind-renewal';

    protected $description = 'یادآورِ تمدیدِ اشتراک از پنج روز مانده به پایان، روزی یک بار';

    public function handle(OperationsDesk $operations): int
    {
        $today = ServiceSchedule::today();
        $sent = 0;

        // آخرین دوره‌ی پرداخت‌شده‌ی هر مجتمع: پایانش همان «تا کی پرداخت شده» است
        $latest = Subscription::query()->where('status', 'active')->where('ends_at', '>', now())
            ->select('complex_id', DB::raw('MAX(ends_at) as paid_until'))->groupBy('complex_id');

        Subscription::query()->joinSub($latest, 'latest', fn ($join) => $join
            ->on('subscriptions.complex_id', '=', 'latest.complex_id')->on('subscriptions.ends_at', '=', 'latest.paid_until'))
            ->where('subscriptions.status', 'active')
            ->select('subscriptions.*')
            ->orderBy('subscriptions.id')
            ->chunk(200, function ($rows) use ($operations, $today, &$sent): void {
                foreach ($rows->unique('complex_id') as $subscription) {
                    $endsOn = Carbon::parse($subscription->ends_at)->timezone($today->getTimezone())->startOfDay();
                    $daysLeft = (int) $today->copy()->startOfDay()->diffInDays($endsOn, false);
                    if ($daysLeft < 0 || $daysLeft > self::FIRST_NOTICE_DAYS) {
                        continue;
                    }

                    $complex = Complex::query()->find($subscription->complex_id);
                    if ($complex === null || ! $complex->is_active) {
                        continue;
                    }

                    try {
                        DB::table('subscription_reminders')->insert([
                            'subscription_id' => $subscription->id,
                            'sent_on' => $today->toDateString(),
                            'days_left' => $daysLeft,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    } catch (UniqueConstraintViolationException) {
                        continue;
                    }

                    $when = $daysLeft === 0 ? 'امروز' : Jalali::digits($daysLeft).' روزِ دیگر';
                    $title = "اشتراکِ «{$complex->name}» {$when} تمام می‌شود (".Jalali::date($subscription->ends_at).'). برای ادامه، پلنِ فعلی را تمدید کنید یا پلنِ جدید بخرید.';

                    Notification::send(
                        $operations->managers($complex),
                        new SubscriptionRenewalReminder($complex->id, $subscription->id, $daysLeft, $title),
                    );
                    $sent++;
                }
            });

        if ($sent > 0) {
            $this->info("{$sent} یادآورِ تمدید فرستاده شد.");
        }

        return self::SUCCESS;
    }
}
