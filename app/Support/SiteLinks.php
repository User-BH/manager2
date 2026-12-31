<?php

namespace App\Support;

use App\Services\Features\FeatureFlags;

/**
 * صفحه‌های اصلیِ سایت با نام و شرحِ کوتاه («جزئیات ۷»، بندِ ۱۰) — یک فهرست برای پیوندهای HTML ِ سرور، داده‌ی
 * `SiteNavigationElement` و `llms.txt`.
 */
class SiteLinks
{
    /** @return list<array{path: string, title: string, description: string}> */
    public static function all(): array
    {
        $links = [
            ['path' => '/', 'title' => 'صفحه‌ی اصلی ساکنا', 'description' => 'معرفی سامانه‌ی مدیریت مجتمع مسکونی و تجاری'],
            ['path' => '/auth', 'title' => 'ورود به ساکنا', 'description' => 'ورود مدیر، مالک و مستأجر با شماره موبایل'],
            ['path' => '/auth/register', 'title' => 'ثبت‌نام در ساکنا', 'description' => 'ساخت حساب رایگان با شماره موبایل'],
            ['path' => '/demo', 'title' => 'دموی ساکنا', 'description' => 'همه‌ی بخش‌های داشبورد با عکس واقعی'],
            ['path' => '/support', 'title' => 'پشتیبانی و سوالات متداول', 'description' => 'پاسخ پرسش‌ها، قوانین، حریم خصوصی و راه‌های تماس'],
        ];

        if (app(FeatureFlags::class)->enabled('blog')) {
            $links[] = ['path' => '/blog', 'title' => 'بلاگ ساکنا', 'description' => 'راهنمای مدیریت ساختمان مسکونی و تجاری و آموزش کار با داشبورد'];
        }

        return $links;
    }
}
