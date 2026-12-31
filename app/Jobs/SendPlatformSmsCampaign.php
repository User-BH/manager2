<?php

namespace App\Jobs;

use App\Models\PlatformSmsCampaign;
use App\Models\PlatformSmsRecipient;
use App\Services\Platform\PlatformAudience;
use App\Services\Sms\SmsManager;
use App\Support\DemoData;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * ارسالِ کمپینِ پلتفرم، دسته‌به‌دسته (۱۴/۸؛ سندِ سوپر ادمین ۳۵–۳۶).
 *
 * - گیرندگان یک بار و پیش از اولین پیامک ثبت می‌شوند؛ ردیف پیش از ارسال «در حال ارسال» می‌شود، پس تلاشِ دوباره‌ی صف هیچ‌کس را دو بار
 *   پیامک نمی‌کند. ردیفِ مانده از کارگرِ افتاده `unknown` می‌شود و دوباره نمی‌رود.
 * - شکستِ پی‌درپی (قطعیِ سرویس یا تمام‌شدنِ اعتبار) کمپین را متوقف می‌کند و بقیه‌ی گیرندگان نمی‌سوزند.
 * - شماره در لاگ و خطای خلاصه نمی‌آید.
 */
class SendPlatformSmsCampaign extends BaseJob
{
    public const MAX_RECIPIENTS = 20000;

    private const BATCH = 200;

    private const STOP_AFTER_FAILURES = 20;

    /** فاصله‌ی دو پیامک؛ سقفِ نرخِ سرویس‌دهنده */
    private const PAUSE_MICROSECONDS = 100_000;

    public function __construct(public readonly int $campaignId) {}

    public function handle(SmsManager $sms): void
    {
        $started = PlatformSmsCampaign::query()->whereKey($this->campaignId)->where('status', PlatformSmsCampaign::SCHEDULED)
            ->update(['status' => PlatformSmsCampaign::SENDING, 'started_at' => now()]);
        $campaign = PlatformSmsCampaign::query()->find($this->campaignId);

        if ($campaign === null || $campaign->status !== PlatformSmsCampaign::SENDING) {
            return;
        }
        if ($started === 1) {
            $this->enroll($campaign);
        }

        // کارگری که وسطِ ارسال افتاده: نتیجه نامعلوم است و پیامک دوباره نمی‌رود
        PlatformSmsRecipient::query()->where('platform_sms_campaign_id', $campaign->id)->where('status', PlatformSmsRecipient::SENDING)
            ->update(['status' => PlatformSmsRecipient::UNKNOWN]);

        $rows = PlatformSmsRecipient::query()->where('platform_sms_campaign_id', $campaign->id)->where('status', PlatformSmsRecipient::PENDING)
            ->with('user:id,phone')->orderBy('id')->limit(self::BATCH)->get();

        $failures = 0;
        foreach ($rows as $row) {
            $claimed = PlatformSmsRecipient::query()->whereKey($row->id)->where('status', PlatformSmsRecipient::PENDING)->update(['status' => PlatformSmsRecipient::SENDING]);
            if ($claimed !== 1) {
                continue;
            }

            $phone = $row->user?->phone;
            $ok = $phone !== null && $phone !== '' && $sms->sendCampaignText($phone, $campaign->message);
            $row->forceFill(['status' => $ok ? PlatformSmsRecipient::DELIVERED : PlatformSmsRecipient::FAILED, 'sent_at' => now()])->save();
            $campaign->increment('attempts');
            $campaign->increment($ok ? 'delivered' : 'failed');

            $failures = $ok ? 0 : $failures + 1;
            if ($failures >= self::STOP_AFTER_FAILURES) {
                $campaign->forceFill(['status' => PlatformSmsCampaign::STOPPED, 'finished_at' => now(), 'error_summary' => Str::limit('ارسال بعد از '.self::STOP_AFTER_FAILURES.' شکست پی‌درپی متوقف شد: '.($sms->lastError() ?? 'پاسخ ناموفق سرویس'), 250)])->save();

                return;
            }
            if (! $sms->isLogDriver()) {
                usleep(self::PAUSE_MICROSECONDS);
            }
        }

        $remaining = PlatformSmsRecipient::query()->where('platform_sms_campaign_id', $campaign->id)->where('status', PlatformSmsRecipient::PENDING)->exists();
        if ($remaining) {
            self::dispatch($campaign->id);

            return;
        }

        $campaign->forceFill(['status' => PlatformSmsCampaign::FINISHED, 'finished_at' => now()])->save();
    }

    private function enroll(PlatformSmsCampaign $campaign): void
    {
        PlatformAudience::smsRecipients($campaign->audience, $campaign->complex_id, $campaign->sender !== null && DemoData::seenBy($campaign->sender))->select('id')->orderBy('id')->limit(self::MAX_RECIPIENTS)
            ->chunk(1000, function ($users) use ($campaign): void {
                DB::table('platform_sms_recipients')->insertOrIgnore($users->map(fn ($user) => [
                    'platform_sms_campaign_id' => $campaign->id,
                    'user_id' => $user->id,
                    'status' => PlatformSmsRecipient::PENDING,
                ])->all());
            });

        $campaign->forceFill(['recipients' => PlatformSmsRecipient::query()->where('platform_sms_campaign_id', $campaign->id)->count()])->save();
    }
}
