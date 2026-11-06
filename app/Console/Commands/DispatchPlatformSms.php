<?php

namespace App\Console\Commands;

use App\Jobs\SendPlatformSmsCampaign;
use App\Models\PlatformSmsCampaign;
use Illuminate\Console\Command;

/**
 * کمپین‌های زمان‌بندی‌شده‌ای که وقتشان رسیده (۱۴/۸). Job خودش فقط یک بار از «زمان‌بندی‌شده» به «در حال ارسال» می‌رود، پس اجرای دوباره بی‌اثر است.
 */
class DispatchPlatformSms extends Command
{
    protected $signature = 'platform-sms:dispatch';

    protected $description = 'صف‌کردنِ کمپین‌های پیامکِ پلتفرم که زمانشان رسیده';

    public function handle(): int
    {
        PlatformSmsCampaign::query()->where('status', PlatformSmsCampaign::SCHEDULED)->where('scheduled_at', '<=', now())->pluck('id')
            ->each(fn (int $id) => SendPlatformSmsCampaign::dispatch($id));

        return self::SUCCESS;
    }
}
