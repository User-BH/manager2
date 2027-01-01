<?php

namespace App\Http\Middleware;

use App\Enums\AccountState;
use App\Models\User;
use App\Support\SessionContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * حسابِ «حالتِ اولیه» فقط‌خواندنی است (R21).
 *
 * ─── چرا میان‌افزار و نه بررسی در هر کنترلر ────────────────────────────────
 * قفلی که در هر کنترلر جداگانه نوشته شود، در کنترلرِ بعدی که کسی اضافه
 * می‌کند نوشته نمی‌شود. اینجا قاعده یک جاست و **پیش‌فرضش بستن** است: هر
 * مسیرِ تازه‌ای هم که فردا اضافه شود خودبه‌خود قفل است.
 *
 * ─── چرا پذیرشِ دعوت استثناست ──────────────────────────────────────────────
 * تنها نوشتنی که این کاربر باید بتواند انجام دهد، همان کاری است که او را از
 * این حالت بیرون می‌برد. بدونِ این استثنا، قفل خودش را قفل می‌کرد.
 */
class LockInitialAccount
{
    /**
     * مسیرهایی که حتی در حالتِ اولیه باز می‌مانند.
     *
     * الگوها با `Request::is()` سنجیده می‌شوند، پس هر دو پیشوندِ `api/` و
     * `api/v1/` را پوشش می‌دهند.
     */
    private const ALLOWED = [
        // بیرون‌رفتن از حالتِ اولیه — پذیرشِ دعوت، یا فرستادنِ درخواست به مدیر
        '*/invitations/*',
        '*/join-requests',
        // مدیری که در داشبوردِ اولیه‌اش است، به درخواست‌های رسیده به شماره‌ی خودش پاسخ می‌دهد
        '*/received-requests/*',
        '*/join-link/enter',
        /*
         * پیش‌نمایشِ QR ِ ورودِ عمومی (مرحلهٔ ۱۰ · فاز ۵): همان کسی که با QR آمده و تازه وارد شده — حسابِ
         * اولیه — باید نامِ مجتمع را پیش از فرستادنِ درخواست ببیند. فقط خواندن است، ولی POST (کد در بدنه).
         * فقط همین یک مسیر، نه همه‌ی `join-link`: بقیه‌اش مالِ مدیر است.
         */
        '*/join-link/preview',
        // خرید اشتراک — راهِ دوم بیرون‌رفتن
        '*/subscription/*',
        // خریدِ آنلاینِ اشتراک از مسیرِ وب (مرحلهٔ ۹ · فاز ۴): تنها راهِ مدیر شدنِ حسابِ اولیه.
        // ⚠️ `*/subscription/*` با `subscription/checkout` جور نمی‌شود — پیش از آن «/» می‌خواهد.
        'subscription/checkout',
        'payment/callback',
        '*/subscription',
        // حسابِ خودش
        '*/profile',
        '*/profile/*',
        '*/logout',
        // گزارشِ خطای مرورگر (نوشتنی است ولی داده‌ی مجتمع نیست)
        '*/client-errors',
        /*
         * سنجه‌های Web Vitals — همزادِ گزارشِ خطا و مثلِ آن برای مهمان هم باز (۱۲/۵). حسابِ اولیه ۴۰۳ می‌گرفت: سنجه‌ی
         * داشبوردِ اولیه گم می‌شد و هر بار خطایی در کنسول می‌ماند (سفرِ مرورگریِ `initial-dashboard` در WebKit).
         */
        '*/web-vitals',
        /*
         * صفحه‌ی پشتیبانی (مرحلهٔ ۷ · فاز ۴): بازخورد و پرسش از دستیار برای
         * **مهمان** باز است؛ کاربری که وارد شده ولی هنوز مجتمعی ندارد نباید
         * از مهمان کمتر بتواند. پیش از این هر دو برایش ۴۰۳ می‌دادند.
         */
        '*/feedback',
        '*/support/chat',
        // تیکتِ پشتیبانی (۱۴/۴؛ سندِ اولیه ۱۱): ثبت، پاسخ و بستنِ تیکتِ خودِ حساب — داده‌ی مجتمع نیست
        '*/support/tickets',
        '*/support/tickets/*',
        /*
         * اعلان‌های خودش (مرحلهٔ ۸ · فاز ۶): پاسخ به بازخورد به همین کاربرِ
         * بی‌مجتمع هم می‌رسد و «خوانده شد» زدنش ۴۰۳ می‌گرفت. فقط اعلانِ خودِ
         * کاربر را لمس می‌کند (`$user->notifications()`)، نه داده‌ی مجتمع.
         */
        '*/notifications/read-all',
        '*/notifications/sound',
        '*/notifications/personal/*/read',
        /*
         * بازگشت از داشبوردِ اولیه به مجتمعِ قبلی **بی خروج** (مرحلهٔ ۱۳ · فاز ۳؛ ایرادات ۱۱، بندِ ۵.۸) — برای حسابِ
         * عضوی که «ایجادِ حسابِ جدید» را زده. اجازه را عضویتِ فعالِ همان مجتمع می‌دهد (`MembershipLedger::switchTo`)؛
         * حسابِ بی‌عضویت با آن به جایی نمی‌رسد.
         */
        '*/account/context',
    ];

    /**
     * صفحه‌ی انتخابِ مجتمع (۱۳/۳؛ ایرادات ۱۰، بندِ ۳۵): تا مجتمعی برگزیده نشده، فقط گزینش و خروج. نه درخواستِ عضویت،
     * نه خرید، نه «ایجادِ حسابِ جدید» (ایرادات ۱۱، بندِ ۵.۵: این صفحه با آن جریان قاطی نمی‌شود) — نه فقط در رابط.
     */
    private const CHOOSING_ALLOWED = [
        '*/account/context',
        '*/logout',
        '*/client-errors',
        '*/web-vitals',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        if ($this->isReadOnlyRequest($request) || ! $this->isInitialAccount($request)) {
            return $next($request);
        }

        $choosing = SessionContext::detachedAs() === SessionContext::CHOOSING;

        foreach ($choosing ? self::CHOOSING_ALLOWED : self::ALLOWED as $pattern) {
            if ($request->is($pattern)) {
                return $next($request);
            }
        }

        if ($choosing) {
            return response()->json([
                'success' => false,
                'message' => 'ابتدا یکی از مجتمع‌هایتان را انتخاب کنید.',
                'code' => 'account.choose_community',
            ], 403);
        }

        return response()->json([
            'success' => false,
            'message' => 'برای این کار باید ابتدا به یک مجتمع بپیوندید یا اشتراک تهیه کنید.',
            'code' => 'account.initial_read_only',
            // فرانت با این پرچم راهنمای «چه کنم؟» را نشان می‌دهد
            'accountState' => AccountState::Initial->value,
        ], 403);
    }

    private function isReadOnlyRequest(Request $request): bool
    {
        return in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true);
    }

    private function isInitialAccount(Request $request): bool
    {
        $user = $request->user();

        return $user instanceof User && ! AccountState::of($user)->canWrite();
    }
}
