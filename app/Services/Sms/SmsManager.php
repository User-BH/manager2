<?php

namespace App\Services\Sms;

use App\Enums\SmsTemplate;
use App\Support\Preview;
use App\Support\SmsOutcome;
use App\Support\SystemSettings;

/**
 * Resolves the active SMS driver from system settings (configured by the
 * super-admin). Falls back to the log driver so OTP login works out of the
 * box without real credentials during development/testing.
 */
class SmsManager
{
    public const DRIVERS = [
        'log' => 'حالت تست (ثبت در لاگ)',
        'kavenegar' => 'کاوه‌نگار',
        'ippanel' => 'آی‌پی‌پنل (IPPanel)',
        'melipayamak' => 'ملی پیامک',
    ];

    /** درایورِ ساخته‌شده را نگه می‌داریم تا خطای آخرین ارسال هم در دسترس بماند. */
    protected ?SmsGateway $driver = null;

    protected ?string $lastCampaignError = null;

    public function driver(): SmsGateway
    {
        if ($this->driver !== null) {
            return $this->driver;
        }

        // Preview هرگز پیامکِ واقعی نمی‌فرستد، هرچه در تنظیماتش باشد (مرحلهٔ ۹ · فاز ۸)
        $name = Preview::active() ? 'log' : SystemSettings::get('sms_driver', 'log');
        $config = SystemSettings::getJson('sms_config', []);

        return $this->driver = match ($name) {
            'kavenegar' => new KavenegarSms($config),
            'ippanel' => new IppanelSms($config),
            'melipayamak' => new MelipayamakSms($config),
            default => new LogSms,
        };
    }

    public function send(string $phone, string $message): bool
    {
        return $this->record($this->driver()->send($phone, $message));
    }

    /**
     * پیامکِ عمومیِ سوپر ادمین (د-۸): از خطِ جدا، نه خطِ خدماتی. درایور جدا ساخته می‌شود و روی درایورِ کدِ ورود اثر نمی‌گذارد.
     */
    public function sendCampaignText(string $phone, string $message): bool
    {
        $name = Preview::active() ? 'log' : SystemSettings::get('sms_driver', 'log');
        $config = SystemSettings::getJson('sms_config', []);
        $config['sender'] = (string) ($config['campaign_sender'] ?? '');

        $this->driver = match ($name) {
            'kavenegar' => new KavenegarSms($config),
            'ippanel' => new IppanelSms($config),
            'melipayamak' => new MelipayamakSms($config),
            default => new LogSms,
        };

        try {
            return $this->record($this->driver->send($phone, $message));
        } finally {
            $campaignDriver = $this->driver;
            $this->driver = null;
            $this->lastCampaignError = method_exists($campaignDriver, 'lastError') ? $campaignDriver->lastError() : null;
        }
    }

    /** خطِ جدا تنظیم شده است؟ درایورِ لاگ و Preview پیامکِ واقعی نمی‌فرستند */
    public function campaignLineReady(): bool
    {
        return $this->isLogDriver() || filled(SystemSettings::getJson('sms_config', [])['campaign_sender'] ?? null);
    }

    /** جزئیاتِ خطای آخرین ارسال (اگر درایور آن را نگه دارد)، برای «ارسال آزمایشی». */
    public function lastError(): ?string
    {
        if ($this->lastCampaignError !== null) {
            return $this->lastCampaignError;
        }
        $driver = $this->driver();

        return method_exists($driver, 'lastError') ? $driver->lastError() : null;
    }

    /** ارسالِ کدِ یک‌بارمصرف (تنها پیامکِ سامانه) — با پترن اگر درایور پشتیبانی کند. */
    public function sendOtp(string $phone, string $code): bool
    {
        return $this->record($this->driver()->sendOtp($phone, $code));
    }

    /**
     * یکی از الگوهای ساکنا (`SmsTemplate`) — دقیقاً مثلِ کدِ ورود: با پترنِ همان الگو اگر درایور پترن دارد و سوپر ادمین
     * کدش را گذاشته، وگرنه همان متن با متغیرهای پرشده، پیامکِ معمولی. نامِ هر متغیر در پنل از تنظیمات (پیش‌فرض: نامِ
     * خودِ ما)؛ مقدار کوتاه و یک‌خطی (`SmsTemplate::clip`).
     *
     * @param  array<string, string|int|float>  $values
     */
    public function sendTemplate(string $phone, SmsTemplate $template, array $values): bool
    {
        $driver = $this->driver();
        $pattern = self::patternFor($template);

        if ($driver instanceof SendsPatterns && $pattern['code'] !== '') {
            $params = [];
            foreach ($template->variables() as $name => $_) {
                $params[$pattern['variables'][$name] ?? $name] = SmsTemplate::clip((string) ($values[$name] ?? ''));
            }

            return $this->record($driver->sendPattern($phone, $pattern['code'], $params));
        }

        return $this->record($driver->send($phone, $template->render($values)));
    }

    /** @return array{code: string, variables: array<string, string>} کدِ پترن و نامِ پنلیِ هر متغیرِ این الگو */
    public static function patternFor(SmsTemplate $template): array
    {
        $all = SystemSettings::getJson('sms_patterns', []);
        $row = is_array($all[$template->value] ?? null) ? $all[$template->value] : [];
        $variables = [];
        foreach ($template->variables() as $name => $_) {
            $mapped = trim((string) ($row['variables'][$name] ?? ''));
            $variables[$name] = $mapped !== '' ? $mapped : $name;
        }

        return ['code' => trim((string) ($row['code'] ?? '')), 'variables' => $variables];
    }

    public function isLogDriver(): bool
    {
        return Preview::active() || SystemSettings::get('sms_driver', 'log') === 'log';
    }

    /**
     * شمارشِ نتیجه، برای هشدارِ «پیامک کار نمی‌کند» (R64).
     *
     * ⚠️ **اینجا** و نه در محلِ فراخوانی — دقیقاً همان استدلالِ قلاب‌های صف
     * در R63: چهار جای مختلف پیامک می‌فرستند و اولین جای پنجم که کسی
     * اضافه کند، از قلم می‌افتد. تستِ ساختاری هم می‌سنجد که هیچ‌کس درایور
     * را مستقیم نسازد و این لایه را دور نزند.
     *
     * 🔴 چرا این مهم‌ترین هشدارِ R64 است: پیامکِ این سامانه فقط کدِ ورود
     * است. قطعیِ کاملش یعنی هیچ‌کس نمی‌تواند وارد شود، در حالی که `/up`
     * سبز می‌ماند و هیچ استثنایی هیچ‌جا ثبت نمی‌شود.
     */
    private function record(bool $delivered): bool
    {
        SmsOutcome::record($delivered, $delivered ? null : $this->lastError());

        return $delivered;
    }
}
