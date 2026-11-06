<?php

namespace App\Http\Controllers\Api\System;

use App\Enums\SmsTemplate;
use App\Http\Controllers\Controller;
use App\Http\Requests\TestSmsRequest;
use App\Http\Requests\UpdateSmsPatternsRequest;
use App\Http\Requests\UpdateSmsSettingsRequest;
use App\Services\Sms\SmsManager;
use App\Support\Audit;
use App\Support\Phone;
use App\Support\SystemSettings;
use Illuminate\Http\JsonResponse;

class SmsController extends Controller
{
    public function show(): JsonResponse
    {
        $config = SystemSettings::getJson('sms_config', []);

        return response()->json([
            'settings' => [
                'sms_driver' => SystemSettings::get('sms_driver', 'log'),
                'apikey' => $config['apikey'] ?? '',
                'sender' => $config['sender'] ?? '',
                // خطِ جدای پیامکِ عمومی (۱۴/۸، د-۸)، نه خطِ خدماتی
                'campaign_sender' => $config['campaign_sender'] ?? '',
                'username' => $config['username'] ?? '',
                // کدِ پترن و نامِ متغیرِ آن، برای ارسالِ OTP با پترن (ایپ‌پنل).
                'pattern_code' => $config['pattern_code'] ?? '',
                'pattern_variable' => $config['pattern_variable'] ?? '',
                // شناسه‌ی دفترچه تلفن؛ با تنظیم‌بودن، شماره‌ی گیرنده در آن ذخیره می‌شود.
                'phonebook_id' => $config['phonebook_id'] ?? '',
                // رمز وب‌سرویس برنمی‌گردد؛ فقط اینکه تنظیم شده یا نه.
                'password_set' => filled($config['password'] ?? null),
            ],
            // الگوهای پیامک (۱۴، د-۸): متنِ پترن برای ثبت در پنل، متغیرها و کدِ پترنِ ذخیره‌شده‌ی هر کدام
            'templates' => collect(SmsTemplate::cases())->map(function (SmsTemplate $t) {
                $pattern = SmsManager::patternFor($t);

                return [
                    'key' => $t->value,
                    'title' => $t->title(),
                    'kind' => $t->kind(),
                    'body' => $t->body(),
                    'patternCode' => $pattern['code'],
                    'variables' => collect($t->variables())->map(fn (string $label, string $name) => [
                        'name' => $name, 'label' => $label, 'panelName' => $pattern['variables'][$name],
                    ])->values(),
                ];
            })->values(),
            'drivers' => collect(SmsManager::DRIVERS)
                ->map(fn ($label, $value) => ['value' => $value, 'label' => $label])
                ->values(),
        ]);
    }

    public function update(UpdateSmsSettingsRequest $request): JsonResponse
    {
        $data = $request->validated();

        $existing = SystemSettings::getJson('sms_config', []);

        SystemSettings::set('sms_driver', $data['sms_driver']);
        SystemSettings::set('sms_config', [
            'apikey' => $data['apikey'] ?? '',
            'sender' => $data['sender'] ?? '',
            'campaign_sender' => $data['campaign_sender'] ?? '',
            'username' => $data['username'] ?? '',
            'pattern_code' => $data['pattern_code'] ?? '',
            'pattern_variable' => $data['pattern_variable'] ?? '',
            'phonebook_id' => $data['phonebook_id'] ?? '',
            // خالی گذاشتن رمز یعنی «تغییرش نده»، چون فرم هرگز مقدار فعلی را
            // نمایش نمی‌دهد.
            'password' => filled($data['password'] ?? null)
                ? $data['password']
                : ($existing['password'] ?? ''),
        ]);

        return response()->json(['message' => 'تنظیمات پنل پیامک ذخیره شد.']);
    }

    /**
     * کدِ پترن و نامِ پنلیِ متغیرهای هر الگو — جدا از اعتبارنامه‌ها، تا ذخیره‌ی الگوها رمزِ وب‌سرویس را دست نزند.
     * کلیدِ ناشناخته و متغیرِ ناشناخته نادیده می‌ماند؛ نامِ پنلیِ خالی یعنی همان نامِ ما.
     */
    public function patterns(UpdateSmsPatternsRequest $request): JsonResponse
    {
        $input = $request->validated('templates') ?? [];
        $stored = [];

        foreach (SmsTemplate::cases() as $template) {
            $row = $input[$template->value] ?? null;
            if (! is_array($row)) {
                continue;
            }
            $variables = [];
            foreach ($template->variables() as $name => $_) {
                $mapped = trim((string) ($row['variables'][$name] ?? ''));
                if ($mapped !== '' && $mapped !== $name) {
                    $variables[$name] = $mapped;
                }
            }
            $stored[$template->value] = ['code' => trim((string) ($row['code'] ?? '')), 'variables' => $variables];
        }

        SystemSettings::set('sms_patterns', $stored);
        Audit::log('sms.patterns_updated', 'به‌روزرسانیِ پترن‌های پیامک', null, [
            'with_code' => array_keys(array_filter($stored, fn (array $r) => $r['code'] !== '')),
        ]);

        return response()->json(['message' => 'پترن‌های پیامک ذخیره شد.']);
    }

    public function test(TestSmsRequest $request, SmsManager $sms): JsonResponse
    {
        $request->validated();

        $phone = Phone::normalize($request->input('phone'));

        if (! Phone::isValidMobile($phone)) {
            return response()->json(['message' => 'شماره تلفن معتبر نیست.'], 422);
        }

        $ok = $sms->send($phone, 'پیام آزمایشی سامانه مدیریت ساختمان. اتصال پنل پیامک برقرار است.');
        $error = $ok ? null : $sms->lastError();

        return response()->json([
            'ok' => $ok,
            'message' => $ok
                ? 'پیام آزمایشی ارسال شد (در حالت تست، در فایل لاگ ثبت می‌شود).'
                : 'ارسال پیام آزمایشی ناموفق بود.'.($error ? ' جزئیات خطا: '.$error : ''),
            // جزئیاتِ کاملِ خطا برای دیدن در همان صفحه (علاوه بر لاگ).
            'error' => $error,
        ], $ok ? 200 : 422);
    }
}
