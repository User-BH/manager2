<?php

use App\Exceptions\ApiExceptionRenderer;
use App\Http\Middleware\ApiCacheHeaders;
use App\Http\Middleware\AppBuildHeader;
use App\Http\Middleware\AssignRequestId;
use App\Http\Middleware\AuthenticateTrustedDevice;
use App\Http\Middleware\EnforceSessionLifetime;
use App\Http\Middleware\EnsureActive;
use App\Http\Middleware\EnsureAdminTwoFactor;
use App\Http\Middleware\EnsureComplexActive;
use App\Http\Middleware\EnsureComplexComplete;
use App\Http\Middleware\EnsureDashboardUnlocked;
use App\Http\Middleware\EnsureEntitled;
use App\Http\Middleware\EnsureFeatureEnabled;
use App\Http\Middleware\EnsureManagerPermission;
use App\Http\Middleware\EnsureNotInMaintenance;
use App\Http\Middleware\EnsurePreviewSafety;
use App\Http\Middleware\EnsureRole;
use App\Http\Middleware\GuestReadsKeepTheSession;
use App\Http\Middleware\LockInitialAccount;
use App\Http\Middleware\RecordSiteVisit;
use App\Http\Middleware\RecordSlowRequests;
use App\Http\Middleware\RequirePasswordConfirmation;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetCurrentComplex;
use App\Http\Middleware\TouchPresence;
use App\Services\Auth\TrustedDeviceService;
use App\Services\ErrorRecorder;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        // مسیرهای API هم روی گروه «web» سوار می‌شوند (در routes/api.php)، چون
        // اپلیکیشن React از همین دامنه سرو می‌شود و احراز هویتش با نشست و
        // کوکی است، نه توکن bearer. این‌طور نیازی به Sanctum و مدیریت توکن
        // در سمت کلاینت نیست و حفاظت CSRF هم فعال می‌ماند.
        commands: __DIR__.'/../routes/console.php',
        // ⚠️ مسیرِ سلامت عمداً اینجا نیست.
        //
        // `health:` مسیرِ پیش‌فرضِ لاراول را می‌سازد که فقط می‌گوید «فریم‌ورک
        // بوت شد» — و اندازه‌گیری شد که با دیتابیسِ کاملاً از دسترس خارج هم
        // ۲۰۰ می‌دهد. چون همین مسیر در R42 دروازه‌ی بازگشتِ استقرار است،
        // جایش `HealthController` در routes/web.php نشسته (R43).
        then: function (): void {
            /*
            | نسخه‌بندیِ API (R10).
            |
            | همان فایلِ مسیرها دو بار ثبت می‌شود:
            |
            |   /api/v1/...   ← نسخه‌ی رسمی؛ فرانت از این استفاده می‌کند
            |   /api/...      ← نامِ مستعارِ سازگاری
            |
            | چرا هر دو؟ چون نسخه‌بندی برای این است که روزی بشود `v2` را کنارِ
            | `v1` بالا آورد بی‌آنکه مصرف‌کننده‌های قدیمی بشکنند. اگر همین حالا
            | مسیرِ بدونِ نسخه را حذف می‌کردیم، هر بوکمارک، هر اسکریپت و هر
            | نسخه‌ی کش‌شده‌ی فرانت که هنوز در مرورگرِ کاربر باز است می‌شکست —
            | دقیقاً همان چیزی که نسخه‌بندی قرار بود جلویش را بگیرد.
            |
            | نام‌های مسیر فقط یک بار (روی v1) ثبت می‌شوند تا `route()` مبهم
            | نشود؛ نامِ مستعار بی‌نام می‌ماند.
            */
            /*
            | `throttle:api` سقفِ سراسری است (مرحلهٔ ۵ · فاز ۹): هر مسیرِ API،
            | حتی آن‌که فردا اضافه شود و کسی یادش نرود سقفِ ویژه بدهد.
            | ⚠️ کلیدِ آن به کاربر بسته است نه به مسیر، پس دو پیشوند یک شمارنده
            | دارند و با عوض‌کردنِ `/api` و `/api/v1` دور زده نمی‌شود.
            */
            Route::middleware(['web', 'throttle:api'])
                ->prefix('api/v1')
                ->name('api.')
                ->group(__DIR__.'/../routes/api.php');

            /*
            | ⚠️ نامِ مستعارِ بی‌نسخه پیشوندِ `legacy.` دارد: بی آن `login` ِ این گروه با `login` ِ وب (`/auth`)
            | هم‌نام بود و `route:cache` روی سرور شکست می‌خورد (Preview، ۲۰۲۶-۱۰-۲۹) — `RouteNamesTest`.
            */
            Route::middleware(['web', 'throttle:api'])
                ->prefix('api')
                ->name('legacy.')
                ->group(__DIR__.'/../routes/api.php');
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        /*
        | پشت CDN (ArvanCloud، Cloudflare و…) درخواست با HTTP به سرور می‌رسد
        | حتی وقتی کاربر HTTPS باز کرده. بدون اعتماد به پراکسی، لاراول درخواست
        | را ناامن می‌بیند و آدرس‌ها را با http:// می‌سازد؛ نتیجه‌اش mixed
        | content و بلاک‌شدن CSS/JS روی صفحه‌ی HTTPS است. IP واقعی کاربر هم
        | به‌جای IP کاربر، IP سرورهای CDN ثبت می‌شود.
        |
        | مقدار TRUSTED_PROXIES در .env تعیین می‌شود:
        |   TRUSTED_PROXIES=*                 → همه (فقط وقتی مبدأ مستقیم در
        |                                       دسترس نیست یا فایروال دارد)
        |   TRUSTED_PROXIES=1.2.3.4,5.6.7.8   → فقط همین IPها
        |   خالی                              → هیچ پراکسی‌ای معتبر نیست
        */
        $proxies = trim((string) env('TRUSTED_PROXIES'));

        $middleware->trustProxies(
            at: $proxies === '*' ? '*' : array_filter(array_map('trim', explode(',', $proxies))),
            headers: Request::HEADER_X_FORWARDED_FOR
                | Request::HEADER_X_FORWARDED_HOST
                | Request::HEADER_X_FORWARDED_PORT
                | Request::HEADER_X_FORWARDED_PROTO,
        );

        /*
        | فقط میزبان‌های خودمان (R17).
        |
        | بدون این، هدرِ `Host` (و با اعتماد به پراکسی، `X-Forwarded-Host`)
        | دستِ فرستنده‌ی درخواست است و لاراول آدرس‌های مطلق را با همان می‌سازد.
        | سنجیده شد نه فرض: درخواستی با `Host: evil.example.com` باعث می‌شد
        | `canonical` و `og:url` صفحه‌ی فرود همان دامنه را نشان بدهند — یعنی
        | اگر جایی کشِ اشتراکی باشد یا خزنده‌ای آن پاسخ را ببیند، اعتبارِ
        | سئوی سایت به دامنه‌ی مهاجم می‌رود.
        |
        | زیردامنه‌ها هم مجازند چون هر مجتمع ممکن است روی زیردامنه بیاید.
        |
        | `subdomains: true` خودش الگوی `^(.+\.)?<هاستِ APP_URL>$` را اضافه
        | می‌کند؛ پس فهرستِ صریح فقط برای دامنه‌های اضافی است (مثلاً دامنه‌ی
        | قدیمی در دوره‌ی مهاجرت) و معمولاً خالی می‌ماند.
        |
        | ⚠️ ورودی‌های `TRUSTED_HOSTS` **الگوی regex**‌اند نه نامِ ساده — این
        | قراردادِ خودِ سیمفونی است و اشتباه‌گرفتنش یعنی الگو هیچ‌وقت نمی‌خورد.
        |
        | لاراول این میان‌افزار را در `local` و هنگام تست خودبه‌خود غیرفعال
        | می‌کند، پس محیط توسعه دست‌نخورده می‌ماند.
        */
        $middleware->trustHosts(
            at: array_filter(array_map('trim', explode(',', (string) env('TRUSTED_HOSTS')))),
            subdomains: true,
        );

        /*
         * کوکیِ دستگاه مورداعتماد از رمزنگاری کوکی مستثناست. مقدارش یک توکنِ
         * تصادفیِ پرآنتروپی است که سمت سرور هش می‌شود (مثل توکن API یا recaller)،
         * پس رمزنگاری امنیت تازه‌ای اضافه نمی‌کند. httpOnly هست و جاوااسکریپت
         * نمی‌تواند بخواندش.
         */
        /*
        | گزارشِ خطای مرورگر با `navigator.sendBeacon` فرستاده می‌شود و beacon
        | نمی‌تواند هدرِ سفارشی (از جمله X-CSRF-TOKEN) بفرستد. این مسیر هیچ
        | چیزی را تغییر نمی‌دهد جز افزودنِ یک ردیفِ خطا، پس مستثنا کردنش ریسکِ
        | معناداری ندارد؛ محافظتش محدودیتِ نرخ است (throttle:client-errors).
        */
        $middleware->validateCsrfTokens(except: [
            // هر دو شکلِ مسیر، چون نامِ مستعارِ بدونِ نسخه هنوز زنده است
            'api/v1/client-errors',
            'api/client-errors',
            // سنجه‌های کارایی هم با sendBeacon می‌روند و ردیفِ تحلیلی می‌سازند
            'api/v1/web-vitals',
            'api/web-vitals',
        ]);

        $middleware->encryptCookies(except: [
            TrustedDeviceService::COOKIE,
        ]);

        /*
         * بیرونی‌ترین لایه‌ی گروهِ web، پیش از `EncryptCookies` (۱۳/۹-ج): کوکی‌هایی را که `StartSession` و
         * `VerifyCsrfToken` در بازگشت می‌گذارند فقط لایه‌ای بیرون از هر دو می‌تواند از پاسخِ خواندنیِ مهمان بردارد.
         */
        $middleware->web(prepend: [GuestReadsKeepTheSession::class]);

        $middleware->web(append: [
            /*
             * 🔴 اولین، و عمدی (R63).
             *
             * هر خطی که پس از این نوشته شود باید شناسه داشته باشد — از
             * جمله لاگِ خودِ میدل‌ورهای امنیتی. پایین‌تر بودنش یعنی همان
             * خطوطی که روزِ حادثه بیشتر لازم می‌شوند بی‌شناسه بمانند.
             */
            AssignRequestId::class,
            /*
             * 🔴 مرزِ Preview و محصول (مرحلهٔ ۹ · فاز ۸): پیش از هر کارِ دیگری —
             * نمونه‌ی وصل به پایگاه‌داده‌ی نادرست هیچ درخواستی را سرویس نمی‌دهد.
             */
            EnsurePreviewSafety::class,
            // شمارشِ درخواستِ کند (مرحلهٔ ۵ · فاز ۹)؛ زود، تا تقریباً کلِ درخواست را بسنجد
            RecordSlowRequests::class,
            /*
             * هدرهای امنیتی روی همه‌ی پاسخ‌های web (شاملِ API، چون API هم روی
             * همین گروه سوار است). عمداً در لاراول و نه nginx: کانفیگِ nginx
             * طبق قید دست‌نخورده می‌ماند، و این‌طور هدرها با کد نسخه‌بندی
             * می‌شوند و تست دارند.
             */
            SecurityHeaders::class,
            /*
             * «این پاسخ را هیچ‌جا ذخیره نکن» (R60) — لایه‌ی مستقل از
             * service worker، چون محافظتی که فقط یک لایه دارد یک فرض است.
             */
            ApiCacheHeaders::class,
            /*
             * اعلامِ نسخه‌ی فرانت روی پاسخِ API (R61) — تا تبِ بازِ کاربر
             * بفهمد از وقتی باز شده استقرار انجام شده.
             */
            AppBuildHeader::class,
            AuthenticateTrustedDevice::class,
            /*
             * سقفِ مطلقِ عمرِ نشست (مرحلهٔ ۵ · فاز ۱۰). پس از ورودِ خودکارِ
             * دستگاهِ مورداعتماد، تا نشستِ تازه‌ی آن هم ساعت بگیرد.
             */
            EnforceSessionLifetime::class,
            EnsureActive::class,
            /*
             * سوپر ادمینِ Production بی TOTP فقط تا راه‌اندازیِ آن (۲۰۲۶-۱۰-۲۵). پس از `EnsureActive` تا حسابِ
             * غیرفعال پیش‌تر بیرون رفته باشد؛ پیش از تعیینِ مجتمع تا به هیچ داده‌ای نرسد.
             */
            EnsureAdminTwoFactor::class,
            /*
             * حالتِ تعمیر از پنل (مرحلهٔ ۵ · فاز ۹). پس از `EnsureActive` تا
             * کاربرِ واردشده شناخته شده باشد و سوپرادمین رد شود.
             */
            EnsureNotInMaintenance::class,
            SetCurrentComplex::class,
            /*
             * تعلیقِ مجتمع (R29). پس از `SetCurrentComplex` می‌آید چون به
             * مجتمعِ جاری نیاز دارد، و پیش از `LockInitialAccount` تا
             * کاربرِ مجتمعِ معلق حتی به قفلِ حالتِ اولیه هم نرسد.
             */
            EnsureComplexActive::class,
            /*
             * قفلِ فقط‌خواندنیِ «حالتِ اولیه» (R21).
             *
             * پس از `SetCurrentComplex` می‌آید چون به کاربرِ واردشده نیاز
             * دارد، و پیش‌فرضش **بستن** است: هر مسیرِ نوشتنیِ تازه‌ای که فردا
             * اضافه شود خودبه‌خود قفل است، مگر صریحاً مستثنا شود.
             */
            LockInitialAccount::class,
            // شمارشِ بازدیدِ صفحه‌ها پس از رفتنِ پاسخ («جزئیات ۷»، بندِ ۶)
            RecordSiteVisit::class,
        ]);

        /*
        | ترتیب اجرا مهم است، نه ترتیب نوشتن.
        |
        | لاراول میدل‌ورها را بر اساس فهرست اولویت مرتب می‌کند و
        | SubstituteBindings ته آن فهرست است. پس با اینکه دو میدل‌ور بالا
        | «بعد» از آن نوشته شده‌اند، عملاً هم بعد از آن اجرا می‌شدند: مدل از
        | روی پارامتر مسیر خوانده می‌شد در حالی که TenantContext هنوز خالی بود
        | و ComplexScope هیچ فیلتری نمی‌گذاشت.
        |
        | نتیجه‌اش نشت واقعی بین مجتمع‌ها بود؛ مدیر یک مجتمع می‌توانست با
        | دست‌کاری شناسه در URL، واحد یا اطلاعیه یا هزینه‌ی مجتمع دیگری را
        | ویرایش و حذف کند. اینجا صراحتاً پیش از بایندینگ می‌نشینند.
        |
        | این لایه‌ی اول است؛ لایه‌ی دوم `resolveRouteBinding` در
        | BelongsToComplex است که حتی اگر این ترتیب روزی به‌هم بخورد،
        | جداسازی را نگه می‌دارد.
        */
        $middleware->prependToPriorityList(
            before: SubstituteBindings::class,
            prepend: SetCurrentComplex::class,
        );

        // و بررسی فعال بودن حساب پیش از هر دو، تا کاربر غیرفعال اصلاً به
        // مرحله‌ی خواندن داده نرسد.
        $middleware->prependToPriorityList(
            before: SetCurrentComplex::class,
            prepend: EnsureActive::class,
        );

        // و نشستِ سوپر ادمینِ بی TOTP ِ Production پیش از هر بایندینگ و خواندنِ داده بسته می‌شود
        $middleware->prependToPriorityList(
            before: SetCurrentComplex::class,
            prepend: EnsureAdminTwoFactor::class,
        );

        /*
        | تعلیقِ مجتمع باید بلافاصله پس از تعیینِ مجتمعِ جاری بررسی شود، وگرنه
        | با ترتیبِ پیش‌فرضِ لاراول بعد از بایندینگِ مدل می‌افتاد و کاربرِ
        | مجتمعِ معلق داده را می‌خواند و بعد ۴۰۳ می‌گرفت.
        */
        $middleware->prependToPriorityList(
            before: SubstituteBindings::class,
            prepend: EnsureComplexActive::class,
        );

        // ورود خودکارِ دستگاه مورداعتماد باید پیش از میدل‌ور `auth` اجرا شود،
        // وگرنه روی مسیرِ محافظت‌شده، نگهبان کاربر را رد می‌کند پیش از آنکه این
        // میدل‌ور فرصت واردکردنش را داشته باشد. StartSession در فهرست اولویت
        // جلوتر است، پس نشست تا این لحظه شروع شده.
        $middleware->prependToPriorityList(
            before: AuthenticatesRequests::class,
            prepend: AuthenticateTrustedDevice::class,
        );

        // کاربرِ واردشده‌ای که صفحه‌ی ورود را باز کند (میدل‌ورِ `guest`) — مرحلهٔ ۷ · فاز ۱
        $middleware->redirectUsersTo('/dashboard');

        $middleware->alias([
            'role' => EnsureRole::class,
            'feature' => EnsureFeatureEnabled::class,
            // قابلیتِ پلن (۱۴/۱): کاتالوگِ `App\Enums\Feature`
            'entitled' => EnsureEntitled::class,
            // مجوزِ مدیرِ فرعی و کارهای فقط-مدیرِ-اصلی (۱۴/۱): `App\Enums\ManagerPermission`
            'manager' => EnsureManagerPermission::class,
            // قفلِ مجتمعِ ناقص (۱۴/۱، د-۵): قبض، دعوت و QR، پیامک
            'complex-complete' => EnsureComplexComplete::class,
            // قفلِ واحدِ ناقص برای ساکن (۱۴/۱، د-۵؛ سندِ واحد ۱۵)
            'dashboard-lock' => EnsureDashboardUnlocked::class,
            // عملیاتِ حساس: تأییدِ تازه‌ی رمز (مرحلهٔ ۵ · فاز ۱۰)
            'reauth' => RequirePasswordConfirmation::class,
            // ضربانِ حضور در پیام‌رسان («چند نکته»، بندِ ۳)
            'presence' => TouchPresence::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        /*
        | هر استثنای گزارش‌شدنی در جدولِ خودمان هم ثبت می‌شود تا پنلِ ادمین
        | حتی وقتی Sentry وصل نیست داده‌ی واقعی داشته باشد. `ErrorRecorder`
        | خودش هرگز استثنا پرتاب نمی‌کند، پس این قلاب نمی‌تواند درخواست را
        | بترکاند.
        */
        $exceptions->report(function (Throwable $e): void {
            ErrorRecorder::fromException($e, ...ErrorRecorder::origin());
        });

        /*
        | 🔴 هدرها روی پاسخی که از استثنا ساخته می‌شود (R61).
        |
        | ⚠️ اندازه‌گیری شد و غافلگیرکننده بود: پاسخِ استثنا از «پس‌ازِ»
        | میدل‌ورها رد نمی‌شود. یعنی هر ۴۰۱، ۴۰۳، ۴۰۴، ۴۱۹ و ۵۰۰ —
        | از جمله صفحه‌های HTMLِ خطا — بدونِ هیچ هدرِ امنیتی می‌رفت:
        |
        |     GET /api/v1/my-bills (بدونِ ورود)
        |     X-Frame-Options        NULL
        |     X-Content-Type-Options NULL
        |     Cache-Control          no-cache, private   ← نه no-store
        |
        | این قلاب همان سه میدل‌ور را روی پاسخِ نهایی صدا می‌زند. منطق
        | تکرار نشده؛ هر سه یک متدِ `apply` دارند که هم `handle` و هم
        | اینجا از آن استفاده می‌کنند.
        */
        $exceptions->respond(function (SymfonyResponse $response, Throwable $e, Request $request): SymfonyResponse {
            SecurityHeaders::apply($request, $response);
            ApiCacheHeaders::apply($request, $response);
            AppBuildHeader::apply($request, $response);
            AssignRequestId::apply($response);

            return $response;
        });

        /*
        | تنها نقطه‌ی ساختِ پاسخِ خطای JSON در کلِ برنامه.
        |
        | پیش از این هر استثنا شکلِ خودش را داشت: بعضی `{message}`، بعضی
        | `{message, errors}`، محدودیتِ نرخ `{message, retryAfter}`، و ۵۰۰ در
        | محصول یک صفحه‌ی HTML که فرانت اصلاً نمی‌توانست بخواند.
        |
        | نکته‌ی ظریف: رندرهای اختصاصی (مثل آن‌که قبلاً برای throttle بود) با
        | این یکی رقابت می‌کردند و نتیجه به ترتیبِ ثبت وابسته می‌شد — که شکننده
        | است. حالا همه‌ی حالت‌ها داخلِ `ApiExceptionRenderer` تصمیم‌گیری
        | می‌شوند و ترتیب اهمیتی ندارد.
        */
        $exceptions->render(fn (Throwable $e, Request $request) => ApiExceptionRenderer::render($e, $request));
    })->create();
