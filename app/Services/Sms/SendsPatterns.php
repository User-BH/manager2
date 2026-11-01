<?php

namespace App\Services\Sms;

/**
 * درایوری که پیامکِ پترنی می‌فرستد (امروز آی‌پی‌پنل) — همان راهِ کدِ ورود، برای هر الگوی `App\Enums\SmsTemplate`.
 */
interface SendsPatterns
{
    /** @param array<string, string> $params نامِ متغیر در پنل ← مقدار */
    public function sendPattern(string $phone, string $patternCode, array $params): bool;
}
