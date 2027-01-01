<?php

use App\Http\Controllers\Api\AccountContextController;
use App\Http\Controllers\Api\AdContractController;
use App\Http\Controllers\Api\AdReservationController;
use App\Http\Controllers\Api\AdSpaceController;
use App\Http\Controllers\Api\AdvertisementController;
use App\Http\Controllers\Api\AmenityController;
use App\Http\Controllers\Api\AnnouncementController;
use App\Http\Controllers\Api\AssistantController;
use App\Http\Controllers\Api\AudienceController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\AvatarController;
use App\Http\Controllers\Api\BackupController;
use App\Http\Controllers\Api\BillBatchController;
use App\Http\Controllers\Api\BillController;
use App\Http\Controllers\Api\BillReportController;
use App\Http\Controllers\Api\BlogController as PublicBlogController;
use App\Http\Controllers\Api\ClientErrorController;
use App\Http\Controllers\Api\CommunityCalendarController;
use App\Http\Controllers\Api\ComplaintController;
use App\Http\Controllers\Api\ComplexInformationController;
use App\Http\Controllers\Api\ContractController;
use App\Http\Controllers\Api\ConversationController;
use App\Http\Controllers\Api\CredentialsController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\DashboardOverviewController;
use App\Http\Controllers\Api\DashboardPreferenceController;
use App\Http\Controllers\Api\DocumentController;
use App\Http\Controllers\Api\FeatureFlagController;
use App\Http\Controllers\Api\FeedbackController;
use App\Http\Controllers\Api\GuardController;
use App\Http\Controllers\Api\IncidentController;
use App\Http\Controllers\Api\InvitationController;
use App\Http\Controllers\Api\JoinLinkController;
use App\Http\Controllers\Api\JoinRequestController;
use App\Http\Controllers\Api\LedgerController;
use App\Http\Controllers\Api\ManagerController;
use App\Http\Controllers\Api\MessageActionController;
use App\Http\Controllers\Api\MessageReportController;
use App\Http\Controllers\Api\MessengerController;
use App\Http\Controllers\Api\MyAdSpaceController;
use App\Http\Controllers\Api\MyBillController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\OperationReportController;
use App\Http\Controllers\Api\PaymentController;
use App\Http\Controllers\Api\PaymentReviewController;
use App\Http\Controllers\Api\PeriodicServiceController;
use App\Http\Controllers\Api\PhoneBookController;
use App\Http\Controllers\Api\PhoneChangeController;
use App\Http\Controllers\Api\PresenceController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\ReceivedRequestController;
use App\Http\Controllers\Api\ReminderController;
use App\Http\Controllers\Api\RentController;
use App\Http\Controllers\Api\ResidentController;
use App\Http\Controllers\Api\RetiredEndpointController;
use App\Http\Controllers\Api\RuleController;
use App\Http\Controllers\Api\SearchController;
use App\Http\Controllers\Api\SecurityController;
use App\Http\Controllers\Api\SentInvitationController;
use App\Http\Controllers\Api\SettingController;
use App\Http\Controllers\Api\SettlementAccountController;
use App\Http\Controllers\Api\SiteContentController;
use App\Http\Controllers\Api\SmsCampaignController;
use App\Http\Controllers\Api\SubscriptionController;
use App\Http\Controllers\Api\SupportChatController;
use App\Http\Controllers\Api\SupportTicketController;
use App\Http\Controllers\Api\System\AccountDetailController;
use App\Http\Controllers\Api\System\AdvertisementController as SystemAdvertisementController;
use App\Http\Controllers\Api\System\AuditLogController;
use App\Http\Controllers\Api\System\BackupController as SystemBackupController;
use App\Http\Controllers\Api\System\BlogCategoryController;
use App\Http\Controllers\Api\System\BlogPostController;
use App\Http\Controllers\Api\System\ComplexController as SystemComplexController;
use App\Http\Controllers\Api\System\DeletionHistoryController;
use App\Http\Controllers\Api\System\FeedbackController as SystemFeedbackController;
use App\Http\Controllers\Api\System\MemberController;
use App\Http\Controllers\Api\System\ObservabilityController;
use App\Http\Controllers\Api\System\PlanController;
use App\Http\Controllers\Api\System\PlatformAnnouncementController;
use App\Http\Controllers\Api\System\PlatformExportController;
use App\Http\Controllers\Api\System\PlatformPanelController;
use App\Http\Controllers\Api\System\PlatformSmsController;
use App\Http\Controllers\Api\System\PlatformStatsController;
use App\Http\Controllers\Api\System\PricingController;
use App\Http\Controllers\Api\System\PurchaseController;
use App\Http\Controllers\Api\System\SettlementAccountController as SystemSettlementAccountController;
use App\Http\Controllers\Api\System\SiteSettingsController;
use App\Http\Controllers\Api\System\SmsController;
use App\Http\Controllers\Api\System\SupportTicketController as SystemSupportTicketController;
use App\Http\Controllers\Api\TwoFactorController;
use App\Http\Controllers\Api\UnitController;
use App\Http\Controllers\Api\UnitExportController;
use App\Http\Controllers\Api\UnitInformationController;
use App\Http\Controllers\Api\WebVitalsController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API اپلیکیشن React
|--------------------------------------------------------------------------
|
| این مسیرها در bootstrap/app.php با پیشوند /api و روی گروه میدل‌ور «web»
| ثبت می‌شوند. یعنی نشست و کوکی و حفاظت CSRF همان لاراول است و نیازی به
| توکن bearer نیست، چون SPA از همین دامنه سرو می‌شود.
|
*/

// --- مهمان ---
// محدودیت نرخ (تعریف در AppServiceProvider) جلوی حدس‌زدن رمز و کد، و
// مصرف بی‌رویه‌ی اعتبار پیامک را می‌گیرد.
// گام ۱ ورود: شماره (کدِ پیامکی، بی رمز — ۲۰۲۶-۱۰-۳۰) یا نام کاربری + رمز («جزئیات ۸»، بندِ ۶)
// (دستگاهِ مورداعتماد گامِ کد را رد می‌کند).
Route::post('login', [AuthController::class, 'login'])
    ->middleware('throttle:login')->name('login');
// گام ۲ ورود: تایید کد پیامکی
Route::post('login/verify', [AuthController::class, 'loginVerify'])
    ->middleware('throttle:otp-verify')->name('login.verify');
Route::post('login/resend', [AuthController::class, 'loginResend'])
    ->middleware('throttle:otp-request')->name('login.resend');
// گام ۲ ِ سوپر ادمین با TOTP (۲۰۲۶-۱۰-۲۵): کدِ برنامه یا کدِ بازیابی؛ قفلِ هر حساب در خودِ کنترلر
Route::post('login/two-factor', [AuthController::class, 'loginTwoFactor'])
    ->middleware('throttle:two-factor-login')->name('login.two-factor');

// ورودِ دو مدیرِ سامانه (۲۰۲۶-۱۰-۳۰): نام کاربری + رمز ← کدِ Authenticator (`login/two-factor`). «فراموشیِ رمز» دیگر نیست:
// کاربران رمز ندارند و رمزِ مدیر فقط از شل ِ سرور (`admin:password`) عوض می‌شود.
Route::post('admin/login', [AuthController::class, 'adminLogin'])
    ->middleware('throttle:login')->name('admin.login');

/*
| ⚠️ پرچمِ `public_registration` سمتِ سرور اعمال می‌شود، نه فقط با پنهان‌کردنِ
| دکمه. تبِ بازِ کاربر، اسکریپت، و نسخه‌ی کش‌شده‌ی فرانت هر سه بدونِ دیدنِ
| دکمه به همین مسیر می‌رسند.
*/
Route::post('register', [AuthController::class, 'register'])
    ->middleware(['throttle:register', 'feature:public_registration'])->name('register');
Route::post('register/verify', [AuthController::class, 'registerVerify'])
    ->middleware(['throttle:otp-verify', 'feature:public_registration'])->name('register.verify');

/*
| پیش‌نمایشِ پیوندِ دعوت (مرحلهٔ ۹ · فاز ۶) — برای مهمان هم، چون دارنده‌ی پیوند
| شاید هنوز حساب ندارد. فقط نامِ مجتمع، نقش، واحد و دو رقمِ آخرِ شماره؛ هیچ
| دسترسی‌ای نمی‌دهد. سقفِ نرخ جلوی پیمودنِ توکن را می‌گیرد (توکن ۲۵۶ بیتی است).
|
| ⚠️ POST و توکن در بدنه، نه در مسیر: نشانیِ درخواست در لاگِ دسترسیِ وب‌سرور
| می‌ماند. در پیوند هم توکن پس از `#` است (`/invite#…`) که نه به سرور می‌رود و
| نه در بازدیدِ صفحه به آمار.
*/
Route::post('invitations/preview', [InvitationController::class, 'preview'])
    ->middleware('throttle:search')->name('invitations.preview');

/*
| پیش‌نمایشِ QR ِ ورودِ عمومی (مرحلهٔ ۱۰ · فاز ۵) — برای مهمان هم: فقط نامِ مجتمع. کد در بدنه، نه در مسیر،
| به همان دلیلِ پیوندِ دعوت. اسکن عضویت نیست؛ درخواست پس از ورود از `join-requests` می‌رود.
*/
Route::post('join-link/preview', [JoinLinkController::class, 'preview'])
    ->middleware('throttle:search')->name('join-link.preview');

// وضعیت کاربر برای مهمان هم قابل فراخوانی است و null برمی‌گرداند؛ کلاینت
// هنگام بالا آمدن یک‌بار صدایش می‌زند تا بفهمد نشست فعالی هست یا نه.
Route::get('me', [AuthController::class, 'me'])->name('me');
Route::get('csrf-token', [AuthController::class, 'csrfToken'])->name('csrf-token');

/*
 * گزارشِ خطای رندرِ مرورگر. عمداً برای مهمان هم باز است، چون کرشِ صفحه‌ی
 * فرود یا فرمِ ورود دقیقاً همان چیزی است که بیشتر از همه باید بدانیم.
 * محافظتش محدودیتِ نرخ است، نه احراز هویت.
 */
Route::post('client-errors', [ClientErrorController::class, 'store'])
    ->middleware('throttle:client-errors')->name('client-errors.store');

/*
| دادهٔ میدانیِ Core Web Vitals (R38).
|
| مثلِ گزارشِ خطا برای مهمان هم باز است: مهم‌ترین سنجه‌ها مالِ صفحه‌ی فرودند،
| همان صفحه‌ای که بازدیدکننده‌ی واردنشده می‌بیند.
*/
Route::post('web-vitals', [WebVitalsController::class, 'store'])
    ->middleware('throttle:web-vitals')->name('web-vitals.store');

/*
| پرچم‌های قابلیت (R44).
|
| ⚠️ عمومی است و عمداً. صفحه‌ی ثبت‌نام و صفحه‌ی فرود پیش از ورودِ کاربر رندر
| می‌شوند و باید بدانند `public_registration` روشن است یا نه. اگر پشتِ
| احراز هویت بود، دقیقاً همان صفحه‌هایی که به پرچم نیاز دارند نمی‌توانستند
| بخوانندش.
|
| فقط `{کلید: بولین}` برمی‌گردد؛ شرحِ داخلی در مسیرِ سوپرادمین است.
*/
Route::get('features', [FeatureFlagController::class, 'index'])->name('features.index');

// بنرهای صفحه‌ی فرود؛ عمومی است چون صفحه پیش از ورود کاربر دیده می‌شود.
Route::get('ads', [AdvertisementController::class, 'index'])->name('ads.index');

// محتوای فوترِ صفحه‌ی فرود (تماس + شبکه‌های اجتماعی)، عمومی.
Route::get('site-settings', [SiteContentController::class, 'footer'])->name('site-settings');

/*
| چت پشتیبانی صفحه‌ی فرود. مخاطبش بازدیدکننده‌ی هنوز ثبت‌نام‌نکرده است، پس
| عمومی می‌ماند؛ محدودیت نرخ جای احراز هویت را می‌گیرد.
*/
Route::get('support/starters', [SupportChatController::class, 'starters'])->name('support.starters');

/*
| فرمِ بازخوردِ صفحه‌ی پشتیبانی (مرحلهٔ ۷ · فاز ۴). عمومی است چون فرستنده
| ممکن است حساب نداشته باشد؛ محافظتش در `FeedbackController` شرح داده شده.
*/
Route::post('feedback', [FeedbackController::class, 'store'])
    ->middleware('throttle:feedback')->name('feedback.store');
Route::post('support/chat', [SupportChatController::class, 'reply'])
    ->middleware(['throttle:support-chat', 'feature:support_bot'])->name('support.chat');

/*
| بلاگِ عمومی (مرحلهٔ ۷ · فاز ۷): جست‌وجو، صفحه‌بندی و بازکردنِ مقاله بدونِ
| بارگذاریِ دوباره‌ی سند. عمومی است چون خودِ بلاگ عمومی است؛ سقفِ نرخ جای
| احراز هویت را می‌گیرد و پرچمِ `blog` همان پرچمِ صفحه‌هاست. جزئیات در
| `Api\BlogController`.
*/
Route::middleware(['throttle:blog', 'feature:blog'])->group(function () {
    Route::get('blog', [PublicBlogController::class, 'index'])->name('public-blog.index');
    Route::get('blog/posts/{slug}', [PublicBlogController::class, 'show'])
        ->where('slug', '[^/]{1,190}')->name('public-blog.show');
});

// --- واردشده ---
// `presence`: ضربانِ «آنلاین» روی همین درخواست‌ها، بی درخواستِ تازه («چند نکته»، بندِ ۳؛ `Presence`)
// ۱۶/۱: ترتیبِ قفل‌ها (شخصی ← انقضا ← اطلاعاتِ مجتمع/واحد ← ظرفیت) با یک سرچشمه (`DashboardLock`)
Route::middleware(['auth', 'presence', 'dashboard-lock'])->group(function () {
    Route::post('logout', [AuthController::class, 'logout'])->name('logout');
    // بستنِ صفحه: همان لحظه آفلاین (`pagehide` + keepalive)
    Route::post('presence/offline', [PresenceController::class, 'offline'])
        ->middleware('throttle:messenger')->name('presence.offline');
    // ⚠️ ۲۳ کوئری در هر فراخوانی (اندازه‌گیریِ R65)؛ دلیلِ سقف در AppServiceProvider
    Route::get('dashboard', [DashboardController::class, 'index'])
        ->middleware('throttle:dashboard')->name('dashboard');
    // کارت‌های نمای کلی (۱۴/۱۱): خطای یک کارت آمار و نمودارِ بالا را نمی‌برد
    Route::get('dashboard/overview', [DashboardOverviewController::class, 'index'])
        ->middleware('throttle:dashboard')->name('dashboard.overview');

    // چینشِ ویجت‌ها و تم‌های داشبورد، تقویم، پیام‌رسان و دستیار (۱۶/۵) — فقط مالِ خودِ حساب
    Route::get('dashboard/preferences', [DashboardPreferenceController::class, 'show'])->name('dashboard.preferences.show');
    Route::put('dashboard/preferences', [DashboardPreferenceController::class, 'update'])->name('dashboard.preferences.update');
    Route::put('dashboard/preferences/order', [DashboardPreferenceController::class, 'reorder'])->name('dashboard.preferences.order');

    // --- مشترک بین همه‌ی نقش‌ها ---
    Route::get('messenger', [MessengerController::class, 'index'])
        ->middleware(['throttle:messenger', 'feature:messenger'])->name('messenger.index');
    Route::post('messenger', [MessengerController::class, 'store'])
        ->middleware(['throttle:messenger-send', 'feature:messenger'])->name('messenger.store');
    Route::patch('messenger/{message}/toggle-hide', [MessengerController::class, 'toggleHide'])
        ->name('messenger.toggle-hide');

    /*
     * پیام‌رسانِ گفت‌وگومحور (مرحلهٔ ۶ · فاز ۱۲). دو مسیرِ بالا (`GET/POST
     * messenger`) فقط برای تب‌های بازِ نسخه‌ی قبل می‌مانند و با گامِ Contract
     * حذف می‌شوند (`API_COMPATIBILITY.md`). سقفِ نرخِ همان‌هاست.
     */
    Route::middleware('feature:messenger')->group(function () {
        Route::get('messenger/conversations', [ConversationController::class, 'index'])
            ->middleware('throttle:messenger')->name('messenger.conversations.index');
        Route::post('messenger/conversations', [ConversationController::class, 'store'])
            ->middleware('throttle:messenger-send')->name('messenger.conversations.store');
        Route::get('messenger/conversations/{conversation}/messages', [ConversationController::class, 'messages'])
            ->middleware('throttle:messenger')->name('messenger.conversations.messages');
        Route::post('messenger/conversations/{conversation}/messages', [ConversationController::class, 'send'])
            ->middleware('throttle:messenger-send')->name('messenger.conversations.send');
        Route::post('messenger/conversations/{conversation}/read', [ConversationController::class, 'read'])
            ->middleware('throttle:messenger')->name('messenger.conversations.read');
        // اطلاعاتِ گروه و «فقط مدیریت بنویسد» (مرحلهٔ ۱۰ · فاز ۹)
        Route::get('messenger/conversations/{conversation}/info', [ConversationController::class, 'info'])
            ->middleware('throttle:messenger')->name('messenger.conversations.info');
        Route::post('messenger/conversations/{conversation}/posting', [ConversationController::class, 'posting'])
            ->middleware('throttle:messenger-send')->middleware('manager:primary')->name('messenger.conversations.posting');
        // هدایت و ناظرِ گروه (مرحلهٔ ۱۰ · فاز ۱۰)
        Route::post('messenger/conversations/{conversation}/forward', [ConversationController::class, 'forward'])
            ->middleware('throttle:messenger-send')->name('messenger.conversations.forward');
        Route::post('messenger/conversations/{conversation}/moderators', [ConversationController::class, 'moderator'])
            ->middleware('throttle:messenger-send')->middleware('manager:primary')->name('messenger.conversations.moderators');

        // «جزئیات ۶»، بندِ ۲: پاک کردنِ تاریخچه (حقش در `ConversationRights`)، حذفِ گروه و سنجاقِ فهرستِ مدیر
        Route::delete('messenger/conversations/{conversation}/messages', [ConversationController::class, 'clear'])
            ->middleware('throttle:messenger-send')->name('messenger.conversations.clear');
        Route::delete('messenger/conversations/{conversation}', [ConversationController::class, 'destroy'])
            ->middleware('throttle:messenger-send')->middleware('manager:primary')->name('messenger.conversations.destroy');
        Route::post('messenger/conversations/{conversation}/top', [ConversationController::class, 'top'])
            ->middleware('throttle:messenger-send')->middleware('manager:primary')->name('messenger.conversations.top');
        Route::post('messenger/conversations/{conversation}/messages/delete', [MessageActionController::class, 'destroyMany'])
            ->middleware('throttle:messenger-send')->name('messenger.messages.destroy-many');

        /*
         * غنی‌سازی (مرحلهٔ ۶ · فاز ۱۴). `scopeBindings`: پیام فقط از **همین**
         * گفت‌وگو پیدا می‌شود؛ شناسه‌ی پیامِ گفت‌وگوی دیگر ۴۰۴ است.
         */
        Route::scopeBindings()->group(function () {
            Route::patch('messenger/conversations/{conversation}/messages/{message}', [MessageActionController::class, 'update'])
                ->middleware('throttle:messenger-send')->name('messenger.messages.update');
            Route::delete('messenger/conversations/{conversation}/messages/{message}', [MessageActionController::class, 'destroy'])
                ->middleware('throttle:messenger-send')->name('messenger.messages.destroy');
            Route::post('messenger/conversations/{conversation}/messages/{message}/reactions', [MessageActionController::class, 'react'])
                ->middleware('throttle:messenger')->name('messenger.messages.react');
            Route::post('messenger/conversations/{conversation}/messages/{message}/report', [MessageActionController::class, 'report'])
                ->middleware('throttle:messenger-send')->name('messenger.messages.report');
            Route::post('messenger/conversations/{conversation}/messages/{message}/private', [MessageActionController::class, 'privateChat'])
                ->middleware('throttle:messenger-send')->name('messenger.messages.private');
        });
        Route::post('messenger/conversations/{conversation}/pin', [MessageActionController::class, 'pin'])
            // ناظرِ گروه و دو طرفِ گفت‌وگوی خصوصی هم سنجاق می‌کنند؛ حقش در `ConversationRights`
            ->middleware('throttle:messenger-send')->name('messenger.conversations.pin');
        Route::get('messenger/conversations/{conversation}/search', [MessageActionController::class, 'search'])
            ->middleware('throttle:search')->name('messenger.conversations.search');

        Route::get('messenger/reports', [MessageReportController::class, 'index'])
            ->middleware('throttle:messenger')->middleware('manager:primary')->name('messenger.reports.index');
        Route::post('messenger/reports/{report}/resolve', [MessageReportController::class, 'resolve'])
            ->middleware('throttle:messenger-send')->middleware('manager:primary')->name('messenger.reports.resolve');
    });

    /*
     * پیوست، رسیدِ خواندن و رأیِ نظرسنجی (R23b).
     *
     * هر سه از همان دامنه‌ی دیدِ `visibleTo` رد می‌شوند، پس پیوست یا
     * نظرسنجیِ گفت‌وگوی واحدِ دیگری قابل دسترسی نیست.
     */
    Route::get('messenger/{message}/attachment', [MessengerController::class, 'attachment'])
        ->name('messenger.attachment');
    Route::post('messenger/read', [MessengerController::class, 'markRead'])
        ->name('messenger.read');
    Route::post('messenger/polls/{poll}/vote', [MessengerController::class, 'vote'])
        ->middleware('feature:polls')
        ->name('messenger.poll.vote');
    Route::post('messenger/polls/{poll}/close', [MessengerController::class, 'closePoll'])
        ->name('messenger.poll.close');

    Route::get('announcements', [AnnouncementController::class, 'index'])->name('announcements.index');
    // گیرنده‌های «یک نفر، چند نفر یا همه» برای اطلاعیه، خسارت و شکایت (۱۶/۱۰)
    Route::get('audience', [AudienceController::class, 'index'])->middleware('manager:announcements|incidents|complaints')->name('audience.index');
    Route::get('announcements/files/{file}', [AnnouncementController::class, 'file'])->whereNumber('file')->name('announcements.files.show');
    Route::delete('announcements/files/{file}', [AnnouncementController::class, 'removeFile'])->whereNumber('file')->middleware('manager:announcements')->name('announcements.files.destroy');
    Route::post('announcements/{announcement}/files', [AnnouncementController::class, 'addFiles'])->middleware('manager:announcements')->name('announcements.files.store');
    Route::get('announcements/{announcement}', [AnnouncementController::class, 'show'])->whereNumber('announcement')->middleware('manager:announcements')->name('announcements.show');
    Route::post('announcements', [AnnouncementController::class, 'store'])->middleware('manager:announcements')->name('announcements.store');
    Route::put('announcements/{announcement}', [AnnouncementController::class, 'update'])
        ->middleware('manager:announcements')->name('announcements.update');
    Route::delete('announcements/{announcement}', [AnnouncementController::class, 'destroy'])
        ->middleware('manager:announcements')->name('announcements.destroy');

    // زنگوله‌ی هدر. منبعش همان اطلاعیه‌هاست، فقط با وضعیت خوانده/نخوانده.
    Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');

    /*
     * تاریخچه و تنظیماتِ اعلان (R27). هر دو برای همه‌ی نقش‌ها بازند؛
     * محتوایشان را دامنه‌ی دیدِ خودِ کاربر می‌سازد.
     */
    Route::get('notifications/history', [NotificationController::class, 'history'])
        ->name('notifications.history');
    // صدای اعلان: برای همه‌ی داشبوردهای حساب («جزئیات ۸»، بندِ ۵)
    Route::put('notifications/sound', [NotificationController::class, 'sound'])->name('notifications.sound');
    Route::post('notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
    // ۱۴/۸: حذفِ نمایشی و اطلاعیه‌ی پلتفرم؛ منبع دست نمی‌خورد
    Route::post('notifications/clear', [NotificationController::class, 'clear'])->name('notifications.clear');
    Route::post('notifications/personal/{id}/hide', [NotificationController::class, 'hidePersonal'])->name('notifications.hide-personal');
    Route::post('notifications/platform/{id}/read', [NotificationController::class, 'readPlatform'])->whereNumber('id')->name('notifications.read-platform');
    Route::post('notifications/platform/{id}/hide', [NotificationController::class, 'hidePlatform'])->whereNumber('id')->name('notifications.hide-platform');
    Route::post('notifications/{announcement}/hide', [NotificationController::class, 'hideAnnouncement'])->name('notifications.hide-announcement');
    // پیش از مسیرِ {announcement} می‌آید، وگرنه «personal» به‌عنوان شناسه‌ی
    // اطلاعیه تفسیر می‌شود و هرگز به این‌جا نمی‌رسد.
    Route::post('notifications/personal/{id}/read', [NotificationController::class, 'readPersonal'])
        ->name('notifications.read-personal');
    Route::post('notifications/{announcement}/read', [NotificationController::class, 'read'])
        ->name('notifications.read');

    // جستجوی سراسری. هر گروه داخل کنترلر همان قید نقشی صفحه‌ی خودش را دارد.
    Route::get('search', [SearchController::class, 'index'])
        ->middleware('throttle:search')->name('search');

    /*
     * دعوت به مجتمع (R21).
     *
     * تنها نوشتنی‌ای که حسابِ «حالتِ اولیه» اجازه دارد — چون همان کاری است که
     * او را از آن حالت بیرون می‌برد. `LockInitialAccount` این مسیرها را
     * صریحاً مستثنا کرده است.
     */
    /*
     * درخواستِ پیوستن از سمتِ واحد (R21b) — جهتِ برعکسِ دعوت.
     *
     * پاسخ هرگز نمی‌گوید شماره مدیر است یا نه («جزئیات ۳»، بندِ ۳).
     */
    Route::post('join-requests', [JoinRequestController::class, 'store'])
        ->middleware('throttle:search')->name('join-requests.store');
    // «لینک دعوت» (۱۶/۶): عضویتِ مستقیمِ همین حساب. کد در بدنه، با همان سقفِ نرخِ پیش‌نمایش
    Route::post('join-link/enter', [JoinLinkController::class, 'enter'])
        ->middleware('throttle:search')->name('join-link.enter');
    // تاریخچه‌ی درخواست‌های خودِ حساب (۱۵/۵)
    Route::get('join-requests/mine', [JoinRequestController::class, 'mine'])->name('join-requests.mine');

    // درخواست‌هایی که با شماره‌ی خودِ این مدیر آمده‌اند: داشبوردِ اولیه‌ی او، بی زمینه‌ی مجتمع («جزئیات ۱»، بندِ ۱۰)
    Route::get('received-requests', [ReceivedRequestController::class, 'index'])->name('received-requests.index');
    Route::post('received-requests/bulk-approve', [ReceivedRequestController::class, 'bulkApprove'])
        ->middleware('throttle:bulk-membership')->name('received-requests.bulk-approve');
    Route::post('received-requests/bulk-reject', [ReceivedRequestController::class, 'bulkReject'])
        ->middleware('throttle:bulk-membership')->name('received-requests.bulk-reject');
    Route::post('received-requests/{invitation}/approve', [ReceivedRequestController::class, 'approve'])
        ->whereNumber('invitation')->middleware('throttle:bulk-membership')->name('received-requests.approve');
    Route::post('received-requests/{invitation}/reject', [ReceivedRequestController::class, 'reject'])
        ->whereNumber('invitation')->middleware('throttle:bulk-membership')->name('received-requests.reject');

    /*
     * سمتِ مدیر: صندوقِ درخواست‌ها.
     *
     * ⚠️ این سه مسیر تا R53 **هیچ قیدِ نقشی نداشتند** و تستِ حمله نشان داد
     * چه چیزی از آن درمی‌آید:
     *
     *   POST join-requests/{invitation}/approve  → ۲۰۰ برای یک ساکنِ ساده
     *   POST join-requests/{invitation}/reject   → ۲۰۰ برای یک ساکنِ ساده
     *
     * یعنی هر ساکن می‌توانست کاربرِ دلخواهی را **عضوِ مجتمع کند و نقشش را
     * تعیین کند**، یا درخواستِ همسایه را رد کند. `index` هم نام و
     * **شماره‌ی موبایلِ** همه‌ی متقاضیان را به هر ساکنی می‌داد.
     *
     * تنها چیزی که کنترلر می‌سنجید این بود که درخواست به «مجتمعِ فعال»
     * تعلق دارد — و مجتمعِ فعالِ یک ساکن، همان مجتمعِ خودش است.
     */
    Route::middleware('role:super_admin,complex_admin')->group(function () {
        Route::get('join-requests', [JoinRequestController::class, 'index'])->middleware('manager:primary')->name('join-requests.index');
        // عملِ گروهی (۱۴/۵؛ سندِ مدیر ۸.۳) — نتیجه‌ی هر مورد جدا
        Route::post('join-requests/bulk-approve', [JoinRequestController::class, 'bulkApprove'])
            ->middleware('throttle:bulk-membership')->middleware('manager:primary')->middleware('complex-complete')->name('join-requests.bulk-approve');
        Route::post('join-requests/bulk-reject', [JoinRequestController::class, 'bulkReject'])
            ->middleware('throttle:bulk-membership')->middleware('manager:primary')->name('join-requests.bulk-reject');
        Route::post('join-requests/{invitation}/approve', [JoinRequestController::class, 'approve'])
            ->middleware('manager:primary')->middleware('complex-complete')->name('join-requests.approve');
        Route::post('join-requests/{invitation}/reject', [JoinRequestController::class, 'reject'])
            ->middleware('manager:primary')->name('join-requests.reject');
    });

    Route::get('invitations', [InvitationController::class, 'index'])->name('invitations.index');
    // پذیرش کدِ OTP ِ تازه می‌خواهد (مرحلهٔ ۹ · فاز ۶) — با همان سقف‌های نرخِ ورود
    Route::post('invitations/{invitation}/code', [InvitationController::class, 'requestCode'])
        ->middleware('throttle:otp-request')->name('invitations.code');
    Route::post('invitations/{invitation}/accept', [InvitationController::class, 'accept'])
        ->middleware('throttle:otp-verify')->name('invitations.accept');
    Route::post('invitations/{invitation}/decline', [InvitationController::class, 'decline'])
        ->name('invitations.decline');

    // پروفایل و حساب کاربری — همیشه دربارهٔ خودِ کاربر واردشده
    Route::get('profile', [ProfileController::class, 'show'])->name('profile.show');
    Route::put('profile', [ProfileController::class, 'update'])->name('profile.update');
    // تصویرِ پروفایل (مرحلهٔ ۱۰ · فاز ۷): زیرِ `profile/` تا حسابِ اولیه هم بگذاردش
    Route::post('profile/avatar', [AvatarController::class, 'store'])
        ->middleware('throttle:receipt-upload')->name('profile.avatar.store');
    Route::delete('profile/avatar', [AvatarController::class, 'destroy'])->name('profile.avatar.destroy');
    // سرو برای کسی که حقِ دیدن دارد — `ProfilePhoto::canView`
    Route::get('users/{user}/avatar', [AvatarController::class, 'show'])->name('users.avatar');
    // رمز فقط مالِ دو مدیرِ سامانه و حساب‌های نمونه‌ی Preview است (۲۰۲۶-۱۰-۳۰) — بقیه ۴۰۳ در خودِ کنترلر
    Route::put('profile/password', [ProfileController::class, 'updatePassword'])
        ->middleware('throttle:password-change')->name('profile.password');
    // تغییرِ شماره توسطِ خودِ کاربر: فقط کدِ پیامکیِ شماره‌ی تازه («جزئیات ۱»، بندِ ۲۳)؛ مدیرِ سامانه رمزش را هم می‌زند
    Route::post('profile/phone', [PhoneChangeController::class, 'start'])
        ->middleware(['throttle:phone-change', 'throttle:otp-request'])->name('profile.phone.start');
    Route::post('profile/phone/verify', [PhoneChangeController::class, 'confirm'])
        ->middleware('throttle:otp-verify')->name('profile.phone.verify');
    // نام کاربری و رمزِ «ورود با رمز عبور» («جزئیات ۸»، بندِ ۶): پشتِ تأییدِ دوباره، پس نشستِ بازمانده راهِ ورودِ همیشگی نمی‌سازد
    Route::put('profile/credentials', [CredentialsController::class, 'update'])
        ->middleware(['reauth', 'throttle:password-change'])->name('profile.credentials');
    // عضویت‌های خودِ حساب و تعویضِ مجتمعِ فعال (مرحلهٔ ۱۰ · فاز ۳)
    Route::get('account/memberships', [AccountContextController::class, 'index'])->name('account.memberships');
    Route::post('account/context', [AccountContextController::class, 'switch'])->name('account.context');
    // «ایجادِ حسابِ جدید»: همین مرورگر به داشبوردِ اولیه با همان حساب (مرحلهٔ ۱۳ · فاز ۳)
    Route::post('account/context/initial', [AccountContextController::class, 'enterInitial'])->name('account.context.initial');

    /*
     * امنیتِ حساب: نشست‌ها، دستگاه‌ها، تاریخچه‌ی ورود، تأییدِ دوباره
     * (مرحلهٔ ۵ · فاز ۱۰). زیرِ `profile/` تا قفلِ حالتِ اولیه هم بازشان
     * بگذارد — حسابِ تازه هم باید بتواند نشستِ مشکوک را ببندد.
     */
    Route::get('profile/sessions', [SecurityController::class, 'index'])->name('profile.sessions');
    Route::get('profile/login-history', [SecurityController::class, 'history'])->name('profile.login-history');
    Route::get('profile/confirm-password', [SecurityController::class, 'confirmationStatus'])
        ->name('profile.confirm-password.status');
    Route::post('profile/confirm-password', [SecurityController::class, 'confirmPassword'])
        ->middleware('throttle:reauth')->name('profile.confirm-password');
    // تأییدِ دوباره‌ی کاربرانِ بی رمز: کدِ پیامکی به شماره‌ی خودِ حساب (۲۰۲۶-۱۰-۳۰)
    Route::post('profile/confirm-code', [SecurityController::class, 'sendConfirmationCode'])
        ->middleware('throttle:otp-request')->name('profile.confirm-code');
    Route::middleware('reauth')->group(function () {
        Route::delete('profile/sessions/{session}', [SecurityController::class, 'destroySession'])
            ->name('profile.sessions.destroy');
        Route::post('profile/sessions/end-others', [SecurityController::class, 'endOthers'])
            ->name('profile.sessions.end-others');
        Route::delete('profile/devices/{device}', [SecurityController::class, 'destroyDevice'])
            ->whereNumber('device')->name('profile.devices.destroy');
    });

    /*
     * عاملِ دومِ سوپر ادمین (۲۰۲۶-۱۰-۲۵، بخشِ ۵): وضعیت آزاد؛ راه‌اندازی، تأیید و کدهای تازه پشتِ تأییدِ رمز و سقفِ
     * نرخِ هر حساب. غیرفعال‌سازی مسیرِ وب ندارد (`TwoFactorController`).
     */
    Route::get('profile/two-factor', [TwoFactorController::class, 'show'])
        ->middleware('role:super_admin')->name('profile.two-factor.show');
    Route::middleware(['role:super_admin', 'reauth', 'throttle:two-factor-manage'])->group(function () {
        Route::post('profile/two-factor/setup', [TwoFactorController::class, 'setup'])->name('profile.two-factor.setup');
        Route::post('profile/two-factor/confirm', [TwoFactorController::class, 'confirm'])->name('profile.two-factor.confirm');
        Route::post('profile/two-factor/recovery-codes', [TwoFactorController::class, 'regenerateRecoveryCodes'])
            ->name('profile.two-factor.recovery-codes');
    });

    Route::get('subscription', [SubscriptionController::class, 'show'])->name('subscription.show');
    // ۱۶/۲: کارت‌های پلن و مدتِ جادوی خرید برای یک نوع و تعدادِ واحد — مبلغ فقط از سرور (`UnitPricing`)
    Route::get('subscription/quotes', [SubscriptionController::class, 'quotes'])->middleware('throttle:60,1')->name('subscription.quotes');
    // ۱۶/۳: «تنظیماتِ اشتراک» ِ مدیر — چهار بخش؛ ویرایشِ تعدادِ واحد: پیش‌نمایش و تغییرِ بی‌پرداخت (افزایشِ پولی از درگاه)
    Route::get('subscription/manage', [SubscriptionController::class, 'manage'])->name('subscription.manage');
    Route::get('subscription/units/quote', [SubscriptionController::class, 'unitsQuote'])->middleware('throttle:60,1')->name('subscription.units.quote');
    Route::post('subscription/units', [SubscriptionController::class, 'updateUnits'])
        ->middleware(['manager:primary', 'throttle:20,1'])->name('subscription.units.update');
    // «تاریخچه‌ی پرداخت‌ها» ِ تنظیماتِ حساب (۱۳/۶، بندهای ۲۶ تا ۲۸) — مدیرِ مجتمعِ فعال یا حسابِ اولیه
    Route::get('subscription/history', [SubscriptionController::class, 'history'])->name('subscription.history');

    /*
     * تقویم و یادآورها (۱۳/۷؛ ایرادات ۱۰، بخشِ چهارم): یادآورِ شخصیِ همین حساب در همین زمینه — مجتمعِ فعال، یا سکو برای
     * سوپر ادمین؛ داشبوردِ اولیه ندارد (`ReminderController::context`).
     */
    // ۱۴/۱: تقویم قابلیتِ پلنِ حرفه‌ای ِ مجتمع است (سوپر ادمین در زمینه‌ی سکو بیرون از این قاعده — `EnsureEntitled`)
    Route::middleware('entitled:calendar_reminders')->group(function () {
        Route::get('reminders', [ReminderController::class, 'index'])->name('reminders.index');
        Route::get('reminders/history', [ReminderController::class, 'history'])->name('reminders.history');
        Route::post('reminders', [ReminderController::class, 'store'])->middleware('throttle:60,1')->name('reminders.store');
        Route::delete('reminders', [ReminderController::class, 'destroyAll'])->name('reminders.destroy-all');
        Route::get('reminders/{reminder}', [ReminderController::class, 'show'])->whereNumber('reminder')->name('reminders.show');
        Route::put('reminders/{reminder}', [ReminderController::class, 'update'])->whereNumber('reminder')->name('reminders.update');
        Route::delete('reminders/{reminder}', [ReminderController::class, 'destroy'])->whereNumber('reminder')->name('reminders.destroy');
    });

    /*
     * دستیارِ داخلیِ داشبورد (۱۳/۸؛ ایرادات ۱۱، بخشِ ۴): واحد، مدیر و سوپر ادمین؛ نه داشبوردِ اولیه و نه مجتمعِ بی پلنِ
     * پیشرفته — دروازه در `AssistantAccess`، برای هر سه مسیر. فقط خواندن؛ زمینه از نشستِ سرور.
     */
    Route::post('assistant/ask', [AssistantController::class, 'ask'])->middleware('throttle:20,1')->name('assistant.ask');
    Route::get('assistant/history', [AssistantController::class, 'history'])->name('assistant.history');
    Route::delete('assistant/history', [AssistantController::class, 'clear'])->name('assistant.clear');
    // ۱۲/۲: خرید و تمدید فقط آنلاین — رسیدِ اشتراک یک چرخه‌ی استقرار ۴۱۰ می‌دهد، بعد برداشته می‌شود
    Route::post('subscription/receipt', [RetiredEndpointController::class, 'onlineOnly'])
        ->name('subscription.receipt');
    Route::post('subscription/{subscription}/cancel', [SubscriptionController::class, 'cancel'])
        ->middleware('manager:primary')->name('subscription.cancel');

    // --- صورت‌حساب‌های خود کاربر (مدیر هم می‌تواند ببیند) ---
    Route::get('my-bills', [MyBillController::class, 'index'])->name('my-bills.index');
    // تاریخچه‌ی پرداخت، رسیدِ خودش و گزارشِ صورت‌حساب‌ها (۱۶/۸) — همه فقط مالِ خودِ حساب
    Route::get('my-payments', [MyBillController::class, 'payments'])->name('my-payments.index');
    Route::get('my-payments/{payment}/receipt', [MyBillController::class, 'receipt'])->name('my-payments.receipt');
    Route::get('my-reports/bills', [BillReportController::class, 'mine'])->middleware('role:owner,tenant')->name('my-reports.bills');
    // هزینه و درآمدِ خودِ واحدِ تجاری (۱۶/۹): همیشه دفترِ خودِ حساب؛ هیچ شناسه‌ای برای «مالِ چه کسی» نمی‌گیرد
    Route::middleware('role:owner,tenant')->whereIn('kind', ['expenses', 'incomes'])->group(function () {
        Route::get('my-ledger/{kind}', [LedgerController::class, 'index'])->name('my-ledger.index');
        Route::get('my-ledger/{kind}/form', [LedgerController::class, 'form'])->name('my-ledger.form');
        Route::get('my-ledger/{kind}/{entry}', [LedgerController::class, 'show'])->whereNumber('entry')->name('my-ledger.show');
        Route::get('my-ledger/{kind}/report', [LedgerController::class, 'report'])->name('my-ledger.report');
        Route::post('my-ledger/{kind}', [LedgerController::class, 'store'])->middleware('throttle:ledger')->name('my-ledger.store');
        Route::put('my-ledger/{kind}/{entry}', [LedgerController::class, 'update'])->whereNumber('entry')->middleware('throttle:ledger')->name('my-ledger.update');
        Route::delete('my-ledger/{kind}/{entry}', [LedgerController::class, 'destroy'])->whereNumber('entry')->middleware('throttle:ledger')->name('my-ledger.destroy');
    });

    /*
     * فضاهای تبلیغاتیِ واحدِ تجاری («جزئیات ۴»، بندِ ۱۰؛ پلنِ پیشرفته): انتخابِ جا، رسید و تاریخچه‌ی خودِ حساب. پرداخت از درگاه
     * در `routes/web.php` است، چون مرورگر باید به بانک برود.
     */
    Route::middleware(['role:owner,tenant', 'entitled:ad_spaces'])->group(function () {
        Route::get('my-ad-spaces', [MyAdSpaceController::class, 'index'])->name('my-ad-spaces.index');
        Route::get('my-ad-spaces/history', [MyAdSpaceController::class, 'history'])->name('my-ad-spaces.history');
        Route::get('my-ad-spaces/files/{file}', [MyAdSpaceController::class, 'file'])->whereNumber('file')->name('my-ad-spaces.files.show');
        Route::get('my-ad-spaces/{space}', [MyAdSpaceController::class, 'show'])->whereNumber('space')->name('my-ad-spaces.show');
        Route::post('my-ad-spaces/{space}/hold', [MyAdSpaceController::class, 'hold'])->whereNumber('space')->middleware('throttle:30,1')->name('my-ad-spaces.hold');
        Route::delete('my-ad-spaces/reservations/{reservation}', [MyAdSpaceController::class, 'release'])->whereNumber('reservation')->name('my-ad-spaces.release');
        Route::post('my-ad-spaces/reservations/{reservation}/receipt', [MyAdSpaceController::class, 'receipt'])
            ->whereNumber('reservation')->middleware('throttle:receipt-upload')->name('my-ad-spaces.receipt');
    });

    /*
     * «اطلاعاتِ واحد» (مرحلهٔ ۱۰ · فاز ۷؛ بندِ ۹): مدیر یا مالک/مستأجرِ فعلیِ همان واحد — مجوز در کنترلر، و اتصالِ
     * مدلِ مسیر واحد را به مجتمعِ فعال محدود می‌کند. مشخصاتِ شارژ از این مسیر نوشته نمی‌شوند.
     */
    // «اطلاعات واحد» ِ خودِ مالک یا مستأجر (۱۶/۵): شماره، نسبت و مشخصات؛ بی واحد هم باز است چون راهِ گرفتنِ واحد همین است
    Route::get('my-unit/information', [UnitInformationController::class, 'mine'])->middleware('role:owner,tenant')->name('my-unit.show');
    Route::put('my-unit/information', [UnitInformationController::class, 'saveMine'])->middleware(['role:owner,tenant', 'throttle:unit-information'])->name('my-unit.update');
    Route::get('units/{unit}/information', [UnitInformationController::class, 'show'])->name('units.information.show');
    Route::put('units/{unit}/information', [UnitInformationController::class, 'update'])->name('units.information.update');
    Route::get('my-bills/{bill}', [MyBillController::class, 'show'])->name('my-bills.show');
    /*
     * ۱۴/۴: تیکتِ پشتیبانیِ خودِ حساب — هر نقش، حتی حسابِ اولیه و واحدِ ناقص (نام‌های `support.*` در هر دو قفل باز‌اند).
     * فقط تیکتِ خودش: شناسه‌ی دیگری ۴۰۴ (`SupportTicketController::owned`).
     */
    Route::get('support/tickets', [SupportTicketController::class, 'index'])->name('support.tickets.index');
    Route::post('support/tickets', [SupportTicketController::class, 'store'])
        ->middleware('throttle:support-tickets')->name('support.tickets.store');
    Route::get('support/tickets/{ticket}', [SupportTicketController::class, 'show'])->whereNumber('ticket')->name('support.tickets.show');
    Route::post('support/tickets/{ticket}/messages', [SupportTicketController::class, 'reply'])
        ->whereNumber('ticket')->middleware('throttle:support-ticket-replies')->name('support.tickets.reply');
    Route::post('support/tickets/{ticket}/close', [SupportTicketController::class, 'close'])->whereNumber('ticket')->name('support.tickets.close');
    Route::get('support/tickets/{ticket}/files/{file}', [SupportTicketController::class, 'file'])
        ->whereNumber(['ticket', 'file'])->name('support.tickets.file');
    Route::get('support/tickets/{ticket}/messages/{message}/attachment', [SupportTicketController::class, 'attachment'])
        ->whereNumber(['ticket', 'message'])->name('support.tickets.attachment');

    /*
     * ۱۴/۶: عملیاتِ مجتمع برای هر عضو — آنچه هر کس می‌بیند در کنترلر و `OperationsDesk` است؛ نوشتنِ مدیر پایین‌تر با
     * `manager:periodic_services`، `manager:guards` و `manager:incidents`. امتیاز و گزارشِ مشکل فقط برای ساکن.
     */
    Route::get('services', [PeriodicServiceController::class, 'index'])->name('services.index');
    Route::get('services/{service}/attachment', [PeriodicServiceController::class, 'attachment'])->whereNumber('service')->name('services.attachment');
    Route::post('services/{service}/rate', [PeriodicServiceController::class, 'rate'])
        ->middleware(['role:owner,tenant', 'throttle:ratings'])->name('services.rate');
    Route::get('guards', [GuardController::class, 'index'])->name('guards.index');
    Route::get('guards/day', [GuardController::class, 'day'])->name('guards.day');
    Route::get('guard-people/{guardPerson}/photo', [GuardController::class, 'photo'])->name('guards.photo');
    Route::post('guards/{guard}/rate', [GuardController::class, 'rate'])
        ->middleware(['role:owner,tenant', 'throttle:ratings'])->name('guards.rate');
    Route::get('operation-reports', [OperationReportController::class, 'index'])->name('operation-reports.index');
    Route::post('operation-reports', [OperationReportController::class, 'store'])
        ->middleware(['role:owner,tenant', 'throttle:service-requests'])->name('operation-reports.store');
    Route::get('operation-reports/{report}/attachment', [OperationReportController::class, 'attachment'])->name('operation-reports.attachment');
    // خسارات و شکایات یک سازوکارند (۱۶/۱۰) ولی دو قابلیت، دو مجوز و دو مجموعه‌ی مسیر
    foreach (['incidents' => IncidentController::class, 'complaints' => ComplaintController::class] as $box => $controller) {
        Route::middleware('entitled:'.$box)->prefix($box)->name($box.'.')->group(function () use ($box, $controller) {
            Route::get('/', [$controller, 'index'])->name('index');
            Route::post('/', [$controller, 'store'])->middleware('throttle:service-requests')->name('store');
            Route::get('{case}', [$controller, 'show'])->whereNumber('case')->name('show');
            Route::post('{case}/messages', [$controller, 'message'])->whereNumber('case')->middleware('throttle:case-messages')->name('messages.store');
            Route::post('{case}/attachments', [$controller, 'addAttachment'])->whereNumber('case')->middleware('throttle:service-requests')->name('attachments.store');
            Route::get('{case}/attachments/{attachment}', [$controller, 'attachment'])->whereNumber(['case', 'attachment'])->name('attachments.show');
            Route::middleware('manager:'.$box)->group(function () use ($controller) {
                Route::post('send', [$controller, 'send'])->name('send');
                Route::patch('{case}', [$controller, 'update'])->whereNumber('case')->name('update');
                Route::post('{case}/attachments/{attachment}/hide', [$controller, 'hideAttachment'])->whereNumber(['case', 'attachment'])->name('attachments.hide');
            });
        });
    }

    // آیین‌نامه (۱۶/۱۰): هر عضو می‌بیند، مدیرِ اصلی می‌نویسد
    Route::get('rules', [RuleController::class, 'index'])->name('rules.index');
    Route::get('rules/files/{file}', [RuleController::class, 'file'])->whereNumber('file')->name('rules.files.show');
    Route::middleware('manager:primary')->group(function () {
        Route::post('rules', [RuleController::class, 'store'])->name('rules.store');
        Route::put('rules/hours', [RuleController::class, 'hours'])->name('rules.hours');
        Route::delete('rules/hours', [RuleController::class, 'clearHours'])->name('rules.hours.clear');
        Route::put('rules/{entry}', [RuleController::class, 'update'])->whereNumber('entry')->name('rules.update');
        Route::delete('rules/{entry}', [RuleController::class, 'destroy'])->whereNumber('entry')->name('rules.destroy');
        Route::post('rules/{entry}/files', [RuleController::class, 'addFile'])->whereNumber('entry')->name('rules.files.store');
        Route::delete('rules/files/{file}', [RuleController::class, 'removeFile'])->whereNumber('file')->name('rules.files.destroy');
    });

    // رزروِ مشاعات (۱۶/۱۰): دیدن و رزرو برای هر عضو؛ ساختن و دیدنِ رزروکننده‌ها با مجوز
    Route::middleware('entitled:amenities')->group(function () {
        Route::get('amenities', [AmenityController::class, 'index'])->name('amenities.index');
        Route::get('amenities/bookings', [AmenityController::class, 'mine'])->name('amenities.bookings.mine');
        Route::post('amenities/bookings/{booking}/cancel', [AmenityController::class, 'cancel'])->whereNumber('booking')->name('amenities.bookings.cancel');
        Route::get('amenities/files/{file}', [AmenityController::class, 'file'])->whereNumber('file')->name('amenities.files.show');
        Route::get('amenities/{amenity}', [AmenityController::class, 'show'])->whereNumber('amenity')->name('amenities.show');
        Route::post('amenities/{amenity}/bookings', [AmenityController::class, 'book'])->whereNumber('amenity')->middleware('throttle:bookings')->name('amenities.bookings.store');
        Route::middleware('manager:amenities')->group(function () {
            Route::post('amenities', [AmenityController::class, 'store'])->name('amenities.store');
            Route::put('amenities/{amenity}', [AmenityController::class, 'update'])->whereNumber('amenity')->name('amenities.update');
            Route::delete('amenities/{amenity}', [AmenityController::class, 'destroy'])->whereNumber('amenity')->name('amenities.destroy');
            Route::get('amenities/{amenity}/bookings', [AmenityController::class, 'bookings'])->whereNumber('amenity')->name('amenities.bookings.index');
            Route::post('amenities/{amenity}/files', [AmenityController::class, 'addFile'])->whereNumber('amenity')->name('amenities.files.store');
            Route::delete('amenities/files/{file}', [AmenityController::class, 'removeFile'])->whereNumber('file')->name('amenities.files.destroy');
        });
    });
    Route::get('community-calendar', [CommunityCalendarController::class, 'index'])->name('community-calendar.index');

    /*
     * قراردادها (۱۶/۱۱) — فقط تجاری. پوشه و فایل یک مسیر برای هر سه قفسه: `mine` ِ واحد، و `general` و `person-<حساب>` ِ مدیرِ
     * اصلی؛ مجوزِ هر قفسه را `ContractShelves::open` در همان درخواست می‌سنجد.
     */
    Route::middleware('entitled:contracts')->prefix('contracts/shelves/{shelf}')->name('contracts.shelves.')->group(function () {
        Route::get('/', [ContractController::class, 'shelf'])->name('show');
        Route::post('folders', [ContractController::class, 'createFolder'])->middleware('throttle:service-requests')->name('folders.store');
        Route::put('folders/{folder}', [ContractController::class, 'renameFolder'])->whereNumber('folder')->name('folders.update');
        Route::delete('folders/{folder}', [ContractController::class, 'removeFolder'])->whereNumber('folder')->name('folders.destroy');
        Route::post('files', [ContractController::class, 'addFile'])->middleware('throttle:documents')->name('files.store');
        Route::get('files/{file}', [ContractController::class, 'file'])->whereNumber('file')->name('files.show');
        Route::put('files/{file}', [ContractController::class, 'describeFile'])->whereNumber('file')->name('files.update');
        Route::delete('files/{file}', [ContractController::class, 'removeFile'])->whereNumber('file')->name('files.destroy');
    });

    // ۱۴/۵: دفترچه‌ی تلفنِ همین مجتمع برای هر عضو (آنچه هر بیننده می‌بیند در `PhoneBook`) و مدیران برای ساکن، فقط‌خواندنی
    Route::get('phone-book', [PhoneBookController::class, 'index'])->name('phone-book.index');
    // «اضافه کردن شماره تماس» (۱۶/۶): مدیر برای مجتمع، واحد فقط برای دفترچه‌ی خودش؛ مرز در `PhoneBook::mayWrite`
    Route::post('phone-book/contacts', [PhoneBookController::class, 'store'])->name('phone-book.contacts.store');
    Route::put('phone-book/contacts/{contact}', [PhoneBookController::class, 'update'])->name('phone-book.contacts.update');
    Route::post('phone-book/contacts/{contact}/deactivate', [PhoneBookController::class, 'deactivate'])->name('phone-book.contacts.deactivate');
    // بسته‌ی خروجیِ اطلاعاتِ واحد (۱۴/۱۱): فقط مالک و مستأجر، فقط بسته‌ی خودش
    Route::middleware('role:owner,tenant')->group(function () {
        Route::get('unit-exports', [UnitExportController::class, 'index'])->name('unit-exports.index');
        Route::post('unit-exports', [UnitExportController::class, 'store'])->middleware(['reauth', 'throttle:backups'])->name('unit-exports.store');
        Route::get('unit-exports/{export}/download', [UnitExportController::class, 'download'])->whereNumber('export')->name('unit-exports.download');
    });
    // «مدیران مجتمع» برای همه‌ی اعضا یکی است (۱۶/۷)؛ تعیینِ مدیر پایین‌تر، فقط با مدیرِ اصلی
    Route::get('managers', [ManagerController::class, 'index'])->name('managers.index');

    /*
     * ۱۶/۷: کارهایی که مدیرِ اصلی به مدیرِ فرعی می‌سپارد. مدیرِ فرعی مالک یا مستأجر است، پس این مسیرها بیرون از گروهِ نقشِ
     * مدیرند و `manager:<مجوز>` خودش در است. هر نوشتنی ردی در تاریخچه دارد.
     */
    Route::middleware('manager:periodic_services')->group(function () {
        Route::post('services', [PeriodicServiceController::class, 'store'])->name('services.store');
        Route::post('services/{service}', [PeriodicServiceController::class, 'update'])->name('services.update');
        Route::delete('services/{service}', [PeriodicServiceController::class, 'destroy'])->name('services.destroy');
        Route::post('services/{service}/status', [PeriodicServiceController::class, 'status'])->name('services.status');
        Route::get('services/{service}/details', [PeriodicServiceController::class, 'details'])->name('services.details');
    });
    Route::middleware('manager:guards')->group(function () {
        Route::post('guards', [GuardController::class, 'store'])->name('guards.store');
        // POST و نه PUT: تصویر دارد و PHP بدنه‌ی چندبخشی را فقط در POST می‌خواند
        Route::post('guards/{guard}', [GuardController::class, 'update'])->name('guards.update');
        Route::delete('guards/{guard}', [GuardController::class, 'destroy'])->name('guards.destroy');
        Route::get('guards/{guard}/details', [GuardController::class, 'details'])->name('guards.details');
        Route::post('guards/{guard}/active', [GuardController::class, 'active'])->name('guards.active');
    });
    Route::post('operation-reports/{report}/respond', [OperationReportController::class, 'respond'])
        ->middleware('manager:periodic_services|guards')->name('operation-reports.respond');
    // تصویر و PDF ِ قبض برای مدیر و کسی که سهمی از همان قبض دارد (۱۶/۸؛ مجوز در کنترلر)
    // فایلِ دوم تا پنجمِ یک رسید («جزئیات ۲»، بندِ ۱۶)
    Route::get('payment-files/{paymentFile}', [PaymentController::class, 'file'])->whereNumber('paymentFile')->name('payment-files.show');
    Route::get('bill-files/{file}', [BillBatchController::class, 'file'])->whereNumber('file')->name('bill-files.show');

    // صفحه‌ی پرداخت یک قبض و ثبت رسید
    Route::get('pay/{bill}', [PaymentController::class, 'show'])->name('pay.show');
    Route::post('pay/{bill}/receipt', [PaymentController::class, 'uploadReceipt'])
        ->middleware('throttle:receipt-upload')->name('pay.receipt');

    // --- مدیریت مجتمع ---
    // همان میدل‌ور نقشی که پنل Blade استفاده می‌کند، تا سطح دسترسی در هر دو
    // مسیر یکسان بماند.
    Route::middleware('role:super_admin,complex_admin')->group(function () {
        /*
         * سهمیه‌ی ماهانه‌ی پیامکِ یادآوریِ شارژ (R27) — تنها پیامکی جز کدِ
         * ورود. محدودیتِ نرخ روی ارسال هست تا حتی با یک باگ در رابط، فشارِ
         * تکراری به درگاهِ پیامک نرود.
         */
        /*
         * سندهای سنگین در صف (R28) — دسته‌ی قبض‌های یک دوره.
         * ساختِ سند در صف است، ولی خودِ دانلود مسیرِ web است تا مرورگر
         * مستقیم بازش کند.
         */
        Route::get('documents', [DocumentController::class, 'index'])->middleware('manager:primary')->name('documents.index');
        Route::post('documents/bills-bundle', [DocumentController::class, 'billsBundle'])
            ->middleware('throttle:backups')->middleware('manager:primary')->name('documents.bills-bundle');
        Route::delete('documents/{document}', [DocumentController::class, 'destroy'])->middleware('manager:primary')->name('documents.destroy');

        Route::get('sms-campaign', [SmsCampaignController::class, 'show'])
            ->middleware(['manager:primary', 'entitled:sms'])->name('sms-campaign.show');
        Route::post('sms-campaign/preview', [SmsCampaignController::class, 'preview'])
            ->middleware(['manager:primary', 'entitled:sms'])->name('sms-campaign.preview');
        Route::post('sms-campaign', [SmsCampaignController::class, 'store'])
            ->middleware('throttle:sms-campaign')->middleware(['manager:primary', 'entitled:sms'])->middleware('complex-complete')->name('sms-campaign.store');

        // ۱۴/۱: دیدن با «مشاهده‌ی ساکنان»، ساختن و تغییر با «مدیریتِ ساکنان» (مدیرِ فرعی)
        Route::apiResource('units', UnitController::class)->only(['index', 'show'])->middleware('manager:primary');
        Route::apiResource('units', UnitController::class)->only(['store', 'update', 'destroy'])
            ->middleware('manager:primary');

        /*
         * پرونده و تاریخچه‌ی واحد (R26). انتقالِ مالکیت عملیاتِ مستقلی است
         * و نه یک `update` معمولی، چون باید مالکانِ قبلی و تازه را با هم
         * جابه‌جا کند.
         */
        Route::post('units/{unit}/transfer-ownership', [UnitController::class, 'transferOwnership'])
            ->middleware('manager:primary')->name('units.transfer-ownership');
        Route::patch('units/{unit}/tenures/{tenure}/end', [UnitController::class, 'endTenure'])
            ->middleware('manager:primary')->name('units.tenures.end');
        Route::apiResource('residents', ResidentController::class)->only(['index'])->middleware('manager:primary');
        Route::get('residents/removed', [ResidentController::class, 'removed'])->middleware('manager:primary')->name('residents.removed');
        // «نمای کلی» ِ ساکن (۱۶/۶): نوشته‌ی مالک، نوشته‌ی مستأجر و ثبت‌شده‌ی مدیر
        Route::get('residents/{resident}/overview', [ResidentController::class, 'overview'])->middleware('manager:primary')->name('residents.overview');
        Route::apiResource('residents', ResidentController::class)->only(['update', 'destroy'])
            ->middleware('manager:primary');
        // افزودنِ ساکن = دعوت: مجتمعِ ناقص دعوت نمی‌فرستد (۱۴/۱، د-۵)
        Route::apiResource('residents', ResidentController::class)->only(['store'])
            ->middleware(['manager:primary', 'complex-complete']);
        Route::patch('residents/{resident}/toggle-active', [ResidentController::class, 'toggleActive'])
            ->middleware('manager:primary')->name('residents.toggle-active');
        Route::patch('residents/{resident}/toggle-messaging', [ResidentController::class, 'toggleMessaging'])
            ->middleware('manager:primary')->name('residents.toggle-messaging');

        // دعوت‌های فرستاده‌ی همین مجتمع: دیدن و ابطال (مرحلهٔ ۹ · فاز ۶)
        Route::get('sent-invitations', [SentInvitationController::class, 'index'])->middleware('manager:primary')->name('sent-invitations.index');
        // تاریخچه و دعوتِ چندشماره (۱۴/۵؛ سندِ مدیر ۸.۴ و ۸.۸)
        Route::get('sent-invitations/history', [SentInvitationController::class, 'history'])->middleware('manager:primary')->name('sent-invitations.history');
        Route::delete('sent-invitations/history', [SentInvitationController::class, 'clearHistory'])->middleware('manager:primary')->name('sent-invitations.history.clear');
        Route::post('sent-invitations/import', [SentInvitationController::class, 'import'])
            ->middleware('throttle:bulk-membership')->middleware('manager:primary')->middleware('complex-complete')->name('sent-invitations.import');
        Route::get('sent-invitations/bulk', [SentInvitationController::class, 'bulkOptions'])->middleware('manager:primary')->name('sent-invitations.bulk-options');
        Route::post('sent-invitations/bulk', [SentInvitationController::class, 'bulk'])
            ->middleware('throttle:bulk-membership')->middleware('manager:primary')->middleware('complex-complete')->name('sent-invitations.bulk');
        Route::delete('sent-invitations/{invitation}', [SentInvitationController::class, 'destroy'])
            ->middleware('manager:primary')->name('sent-invitations.destroy');

        /*
         * QR ِ ورودِ عمومی (مرحلهٔ ۱۰ · فاز ۵؛ بندهای ۲۲ و ۲۵): جدا از دعوتِ مستقیم. `POST` کدِ موجود را
         * نگه می‌دارد (QR ِ چاپ‌شده باطل نمی‌شود)؛ فقط `rotate` کدِ تازه می‌سازد و قبلی را از کار می‌اندازد.
         */
        // «اطلاعاتِ مجتمع» (مرحلهٔ ۱۰ · فاز ۷؛ بندهای ۷ و ۱۸): نوشته‌های مدیر + شمارش‌های بیرون‌آمده از داده
        Route::get('complex/information', [ComplexInformationController::class, 'show'])->name('complex.information.show');
        Route::put('complex/information', [ComplexInformationController::class, 'update'])->middleware('manager:primary')->name('complex.information.update');

        Route::get('join-link', [JoinLinkController::class, 'show'])->middleware('manager:primary')->name('join-link.show');
        Route::post('join-link', [JoinLinkController::class, 'store'])->middleware('manager:primary')->middleware('complex-complete')->name('join-link.store');
        Route::post('join-link/rotate', [JoinLinkController::class, 'rotate'])->middleware('manager:primary')->middleware('complex-complete')->name('join-link.rotate');
        Route::delete('join-link', [JoinLinkController::class, 'destroy'])->middleware('manager:primary')->name('join-link.destroy');

        // «لینک دعوت» (۱۶/۶): همان چهار کار با کدِ جدا؛ دارنده‌اش بی تأیید عضو می‌شود
        Route::get('invite-link', [JoinLinkController::class, 'show'])->defaults('channel', 'direct')->middleware('manager:primary')->name('invite-link.show');
        Route::post('invite-link', [JoinLinkController::class, 'store'])->defaults('channel', 'direct')->middleware('manager:primary')->middleware('complex-complete')->name('invite-link.store');
        Route::post('invite-link/rotate', [JoinLinkController::class, 'rotate'])->defaults('channel', 'direct')->middleware('manager:primary')->middleware('complex-complete')->name('invite-link.rotate');
        Route::delete('invite-link', [JoinLinkController::class, 'destroy'])->defaults('channel', 'direct')->middleware('manager:primary')->name('invite-link.destroy');

        /*
         * قبوض و شارژ، و پیگیریِ پرداختِ هر قبض (۱۶/۸؛ سندِ «مدیر»، مالی ۱ و ۲). حذف تأییدِ دوباره می‌خواهد؛ صدور
         * فرمِ کاملِ مجتمع را.
         */
        Route::middleware('manager:primary')->group(function () {
            Route::get('bill-batches', [BillBatchController::class, 'index'])->name('bill-batches.index');
            Route::get('bill-batches/options', [BillBatchController::class, 'options'])->name('bill-batches.options');
            Route::post('bill-batches/preview', [BillBatchController::class, 'preview'])->name('bill-batches.preview');
            Route::post('bill-batches', [BillBatchController::class, 'store'])
                ->middleware(['throttle:bills-generate', 'complex-complete'])->name('bill-batches.store');
            Route::get('bill-batches/{batch}', [BillBatchController::class, 'show'])->whereNumber('batch')->name('bill-batches.show');
            Route::post('bill-batches/{batch}', [BillBatchController::class, 'update'])->whereNumber('batch')
                ->middleware('throttle:bills-generate')->name('bill-batches.update');
            Route::delete('bill-batches/{batch}', [BillBatchController::class, 'destroy'])->whereNumber('batch')->name('bill-batches.destroy');
            Route::get('bill-batches/{batch}/bills', [BillBatchController::class, 'bills'])->whereNumber('batch')->name('bill-batches.bills');
            Route::delete('bill-files/{file}', [BillBatchController::class, 'destroyFile'])->whereNumber('file')->name('bill-files.destroy');
            Route::get('bills/{bill}', [BillController::class, 'show'])->whereNumber('bill')->name('bills.show');
            Route::post('bills/{bill}/void', [BillController::class, 'void'])->whereNumber('bill')->middleware('reauth')->name('bills.void');
            Route::get('payments/history', [PaymentReviewController::class, 'history'])->name('payments.history');
            Route::get('reports/bills', [BillReportController::class, 'manager'])->name('reports.bills');
        });

        /*
         * اجاره‌بها (۱۶/۹؛ «تجاری - مدیر»، مالی ۱): فقط تجاری. دیدن و حذفِ اجاره‌ی صادرشده با همان `bill-batches`.
         */
        Route::middleware(['manager:primary', 'entitled:rent'])->group(function () {
            Route::get('rents', [RentController::class, 'index'])->name('rents.index');
            Route::get('rents/candidates', [RentController::class, 'candidates'])->name('rents.candidates');
            Route::get('rents/schedule', [RentController::class, 'schedule'])->name('rents.schedule');
            Route::put('rents/schedule', [RentController::class, 'saveSchedule'])->middleware('complex-complete')->name('rents.schedule.save');
            Route::post('rents/issue', [RentController::class, 'issue'])->middleware(['throttle:bills-generate', 'complex-complete'])->name('rents.issue');
            Route::post('rents/from-contracts', [RentController::class, 'applyContracts'])->middleware('throttle:ledger')->name('rents.from-contracts');
            Route::put('rents/units/{unit}', [RentController::class, 'set'])->whereNumber('unit')->name('rents.set');
            Route::put('rents/batches/{batch}', [RentController::class, 'update'])->whereNumber('batch')->middleware('throttle:bills-generate')->name('rents.update');
        });

        /*
         * هزینه‌ها و درآمدهای مجتمع (۱۶/۹؛ «تجاری - مدیر»، مالی ۴ و ۵). دروازه‌ی قابلیت در کنترلر است، چون نوع در مسیر است.
         */
        Route::middleware('manager:primary')->whereIn('kind', ['expenses', 'incomes'])->group(function () {
            Route::get('ledger/{kind}', [LedgerController::class, 'index'])->name('ledger.index');
            Route::get('ledger/{kind}/form', [LedgerController::class, 'form'])->name('ledger.form');
            Route::get('ledger/{kind}/{entry}', [LedgerController::class, 'show'])->whereNumber('entry')->name('ledger.show');
            Route::get('ledger/{kind}/report', [LedgerController::class, 'report'])->name('ledger.report');
            Route::post('ledger/{kind}', [LedgerController::class, 'store'])->middleware('throttle:ledger')->name('ledger.store');
            Route::put('ledger/{kind}/{entry}', [LedgerController::class, 'update'])->whereNumber('entry')->middleware('throttle:ledger')->name('ledger.update');
            Route::delete('ledger/{kind}/{entry}', [LedgerController::class, 'destroy'])->whereNumber('entry')->middleware('throttle:ledger')->name('ledger.destroy');
        });

        /*
         * «تعیین مدیران مجتمع» (۱۶/۷): از میانِ اعضای همین مجتمع. 🔴 دادن و گرفتنِ اختیار با تأییدِ دوباره (مرحلهٔ ۵ · فاز ۱۰).
         * دادنِ نقش قابلیتِ پلن است؛ گرفتنش هیچ‌گاه بسته نیست.
         */
        Route::middleware('manager:primary')->group(function () {
            Route::get('managers/members', [ManagerController::class, 'members'])->name('managers.members');
            Route::get('managers/unit-members', [ManagerController::class, 'unitMembers'])->name('managers.unit-members');
            Route::post('managers/{manager}/primary', [ManagerController::class, 'promote'])
                ->middleware('entitled:managers')->name('managers.promote');
            Route::delete('managers/{manager}/primary', [ManagerController::class, 'demote'])->name('managers.demote');
            Route::put('managers/{manager}/permissions', [ManagerController::class, 'permissions'])->name('managers.permissions');
            Route::put('managers/{manager}/duties', [ManagerController::class, 'duties'])->name('managers.duties');
        });

        // ۱۶/۱۱: قراردادِ افراد و فضاهای تبلیغاتی — فقط تجاری، فقط مدیرِ اصلی
        Route::middleware(['manager:primary', 'entitled:contracts'])->group(function () {
            Route::get('contracts/people', [ContractController::class, 'people'])->name('contracts.people');
            Route::get('contracts/people/{person}', [ContractController::class, 'person'])->whereNumber('person')->name('contracts.people.show');
            Route::put('contracts/people/{person}/terms', [ContractController::class, 'saveTerms'])->whereNumber('person')->name('contracts.people.terms');
        });
        Route::middleware(['manager:primary', 'entitled:ad_spaces'])->group(function () {
            Route::get('ad-spaces', [AdSpaceController::class, 'index'])->name('ad-spaces.index');
            Route::post('ad-spaces', [AdSpaceController::class, 'store'])->name('ad-spaces.store');
            Route::get('ad-spaces/contracts', [AdContractController::class, 'index'])->name('ad-spaces.contracts');
            Route::get('ad-spaces/schedule', [AdContractController::class, 'schedule'])->name('ad-spaces.schedule');
            Route::get('ad-spaces/history', [AdReservationController::class, 'history'])->name('ad-spaces.history');
            Route::post('ad-spaces/reservations/{reservation}/approve', [AdReservationController::class, 'approve'])->whereNumber('reservation')->name('ad-spaces.reservations.approve');
            Route::post('ad-spaces/reservations/{reservation}/reject', [AdReservationController::class, 'reject'])->whereNumber('reservation')->name('ad-spaces.reservations.reject');
            Route::post('ad-spaces/reservations/{reservation}/cancel', [AdReservationController::class, 'cancel'])->whereNumber('reservation')->name('ad-spaces.reservations.cancel');
            Route::delete('ad-spaces/reservations/{reservation}/card', [AdReservationController::class, 'removeCard'])->whereNumber('reservation')->name('ad-spaces.reservations.card');
            Route::post('ad-spaces/orders/{order}/refund', [AdReservationController::class, 'refund'])->name('ad-spaces.orders.refund');
            Route::get('ad-spaces/report', [AdContractController::class, 'report'])->name('ad-spaces.report');
            Route::post('ad-spaces/bookings/{booking}/payments', [AdContractController::class, 'pay'])->whereNumber('booking')->name('ad-spaces.payments.store');
            Route::post('ad-spaces/payments/{payment}/void', [AdContractController::class, 'voidPayment'])->whereNumber('payment')->name('ad-spaces.payments.void');
            Route::get('ad-spaces/files/{file}', [AdSpaceController::class, 'file'])->whereNumber('file')->name('ad-spaces.files.show');
            Route::delete('ad-spaces/files/{file}', [AdSpaceController::class, 'removeFile'])->whereNumber('file')->name('ad-spaces.files.destroy');
            Route::put('ad-spaces/bookings/{booking}', [AdSpaceController::class, 'updateBooking'])->whereNumber('booking')->name('ad-spaces.bookings.update');
            Route::post('ad-spaces/bookings/{booking}/cancel', [AdSpaceController::class, 'cancelBooking'])->whereNumber('booking')->name('ad-spaces.bookings.cancel');
            Route::delete('ad-spaces/bookings/{booking}/card', [AdSpaceController::class, 'removeBookingCard'])->whereNumber('booking')->name('ad-spaces.bookings.card');
            Route::post('ad-spaces/bookings/{booking}/files', [AdSpaceController::class, 'addBookingFile'])->whereNumber('booking')->name('ad-spaces.bookings.files.store');
            Route::get('ad-spaces/{space}', [AdSpaceController::class, 'show'])->whereNumber('space')->name('ad-spaces.show');
            Route::get('ad-spaces/{space}/contracts', [AdSpaceController::class, 'contracts'])->whereNumber('space')->name('ad-spaces.space-contracts');
            Route::get('ad-spaces/{space}/reservations', [AdSpaceController::class, 'reservations'])->whereNumber('space')->name('ad-spaces.space-reservations');
            Route::put('ad-spaces/{space}', [AdSpaceController::class, 'update'])->whereNumber('space')->name('ad-spaces.update');
            Route::delete('ad-spaces/{space}', [AdSpaceController::class, 'destroy'])->whereNumber('space')->name('ad-spaces.destroy');
            Route::post('ad-spaces/{space}/bookings', [AdSpaceController::class, 'book'])->whereNumber('space')->name('ad-spaces.bookings.store');
            Route::post('ad-spaces/{space}/files', [AdSpaceController::class, 'addFile'])->whereNumber('space')->name('ad-spaces.files.store');
        });

        Route::get('payments', [PaymentReviewController::class, 'index'])->middleware('manager:primary')->name('payments.index');
        Route::get('payments/{payment}/receipt', [PaymentReviewController::class, 'receipt'])
            ->middleware('manager:primary')->name('payments.receipt');
        Route::post('payments/{payment}/approve', [PaymentReviewController::class, 'approve'])
            ->middleware('manager:primary')->name('payments.approve');
        Route::post('payments/{payment}/reject', [PaymentReviewController::class, 'reject'])
            ->middleware('manager:primary')->name('payments.reject');
        // بازپرداختِ معوق (۲۰۲۶-۱۰-۳۱، جایگزینِ کیف): مدیر مبلغ را به کارتِ پرداخت‌کننده برگرداند
        Route::get('refunds', [PaymentReviewController::class, 'refunds'])->middleware('manager:primary')->name('refunds.index');
        Route::post('refunds/{refund}/paid', [PaymentReviewController::class, 'refundPaid'])
            ->middleware('manager:primary')->name('refunds.paid');

        // --- تنظیمات مجتمع ---
        Route::get('settings', [SettingController::class, 'show'])->name('settings.show');
        Route::put('settings', [SettingController::class, 'update'])->middleware('manager:primary')->name('settings.update');
        // حسابِ تسویه‌ی تسهیم (۲۰۲۶-۱۰-۳۱): شبای مقصدِ پرداختِ اینترنتیِ قبض؛ ذخیره تأییدِ دوباره می‌خواهد (در کنترلر)
        Route::get('settlement-account', [SettlementAccountController::class, 'show'])->middleware('manager:primary')->name('settlement-account.show');
        Route::put('settlement-account', [SettlementAccountController::class, 'update'])
            ->middleware('throttle:settlement-account')->middleware('manager:primary')->name('settlement-account.update');

        Route::get('backups', [BackupController::class, 'index'])->middleware('manager:primary')->name('backups.index');
        Route::post('backups', [BackupController::class, 'store'])
            ->middleware('throttle:backups')->middleware('manager:primary')->name('backups.store');
        // کلِ داده‌ی مجتمع در یک فایل: تأییدِ دوباره (مرحلهٔ ۵ · فاز ۱۰)
        Route::get('backups/{backup}/download', [BackupController::class, 'download'])
            ->middleware('reauth')->middleware('manager:primary')->name('backups.download');
    });

    // --- بخش سیستم: فقط ادمین کل ---
    Route::middleware('role:super_admin')->prefix('system')->name('system.')->group(function () {
        // بررسیِ حساب‌های تسویه‌ی تسهیم (۲۰۲۶-۱۰-۳۱)
        Route::get('settlement-accounts', [SystemSettlementAccountController::class, 'index'])
            ->name('settlement-accounts.index');
        Route::post('settlement-accounts/{account}/approve', [SystemSettlementAccountController::class, 'approve'])
            ->name('settlement-accounts.approve');
        Route::post('settlement-accounts/{account}/reject', [SystemSettlementAccountController::class, 'reject'])
            ->name('settlement-accounts.reject');
        Route::post('settlement-accounts/{account}/suspend', [SystemSettlementAccountController::class, 'suspend'])
            ->name('settlement-accounts.suspend');
        Route::get('complexes', [SystemComplexController::class, 'index'])->name('complexes.index');
        Route::post('complexes', [SystemComplexController::class, 'store'])->name('complexes.store');
        // 🔴 دادنِ نقشِ مدیر: تأییدِ دوباره‌ی رمز (مرحلهٔ ۵ · فاز ۱۰)
        Route::post('complexes/{complex}/manager-invitation', [SystemComplexController::class, 'inviteManager'])
            ->middleware('reauth')->name('complexes.manager-invitation');
        Route::post('complexes/{complex}/select', [SystemComplexController::class, 'select'])
            ->name('complexes.select');
        Route::post('complexes/clear', [SystemComplexController::class, 'clear'])->name('complexes.clear');

        /*
         * تعلیق و بازفعال‌سازیِ مجتمع (R29) — «مدیریتِ کنترل‌شده‌ی Tenantها».
         * تعلیق دلیلِ اجباری می‌خواهد چون همان متن به اعضای مجتمع نشان
         * داده می‌شود.
         */
        // تغییرِ نوعِ مجتمع (R67) — عمداً فقط اینجا، نه در تنظیماتِ خودِ مجتمع
        Route::patch('complexes/{complex}/type', [SystemComplexController::class, 'retype'])
            ->name('complexes.retype');
        Route::post('complexes/{complex}/suspend', [SystemComplexController::class, 'suspend'])
            ->name('complexes.suspend');
        Route::post('complexes/{complex}/activate', [SystemComplexController::class, 'activate'])
            ->name('complexes.activate');
        // حذفِ همیشگیِ مجتمع و همه‌ی داشبوردهایش («جزئیات ۶»، بندِ ۴)
        Route::delete('complexes/{complex}', [SystemComplexController::class, 'destroy'])
            ->middleware('reauth')->name('complexes.destroy');

        // ۱۴/۹: نمای کلی، گزارش، رویدادها، جزئیات، کارتِ پلن و خروجیِ کامل
        Route::get('overview', [PlatformPanelController::class, 'overviewCards'])->name('overview');
        Route::get('stats/report', [PlatformPanelController::class, 'report'])->name('stats.report');
        Route::get('stats/export', [PlatformPanelController::class, 'exportReport'])->middleware('throttle:backups')->name('stats.export');
        Route::get('events', [PlatformPanelController::class, 'events'])->name('events.index');
        Route::post('events/read-all', [PlatformPanelController::class, 'readAllEvents'])->name('events.read-all');
        Route::post('events/clear', [PlatformPanelController::class, 'clearEvents'])->name('events.clear');
        Route::post('events/{event}/read', [PlatformPanelController::class, 'readEvent'])->whereNumber('event')->name('events.read');
        Route::post('events/{event}/hide', [PlatformPanelController::class, 'hideEvent'])->whereNumber('event')->name('events.hide');
        // «حذف شده‌ها» («جزئیات ۸»، بندِ ۱)
        Route::get('complexes/deleted', [DeletionHistoryController::class, 'complexes'])->name('complexes.deleted');
        Route::get('members/deleted', [DeletionHistoryController::class, 'members'])->name('members.deleted');
        Route::get('complexes/{complex}/details', [AccountDetailController::class, 'complex'])->whereNumber('complex')->name('complexes.details');
        Route::get('complexes/{complex}/information', [AccountDetailController::class, 'complexInformation'])->whereNumber('complex')->name('complexes.information');
        Route::get('complexes/{complex}/people', [AccountDetailController::class, 'people'])->whereNumber('complex')->name('complexes.people');
        Route::get('complexes/{complex}/people/{user}/unit', [AccountDetailController::class, 'unitInformation'])->whereNumber(['complex', 'user'])->name('complexes.people.unit');
        Route::get('members/{user}/details', [AccountDetailController::class, 'member'])->whereNumber('user')->name('members.details');
        Route::get('platform-exports', [PlatformExportController::class, 'index'])->name('platform-exports.index');
        Route::post('platform-exports', [PlatformExportController::class, 'store'])->middleware(['reauth', 'throttle:backups'])->name('platform-exports.store');
        Route::get('platform-exports/{export}/download', [PlatformExportController::class, 'download'])->middleware('reauth')->name('platform-exports.download');

        // آمارِ کلِ پلتفرم (R29)
        Route::get('stats', [PlatformStatsController::class, 'index'])->name('stats');

        // پایش و تحلیل: شناسه‌ها از همین‌جا یا از .env می‌آیند (پنل مقدم است)
        Route::get('observability', [ObservabilityController::class, 'show'])->name('observability.show');
        // DSNِ Sentry و شناسه‌ی GTM: مقصدِ داده و اسکریپت روی صفحه‌ها (فاز ۱۰)
        Route::put('observability', [ObservabilityController::class, 'update'])
            ->middleware('reauth')->name('observability.update');
        Route::get('observability/errors', [ObservabilityController::class, 'errors'])
            ->name('observability.errors');
        Route::patch('observability/errors/{errorEvent}/resolve', [ObservabilityController::class, 'resolve'])
            ->name('observability.errors.resolve');

        Route::get('sms', [SmsController::class, 'show'])->name('sms.show');
        // اعتبارنامه‌ی پنلِ پیامک و خاموش‌کردنِ کدِ ورود (فاز ۱۰)
        Route::put('sms', [SmsController::class, 'update'])
            ->middleware('reauth')->name('sms.update');
        Route::post('sms/test', [SmsController::class, 'test'])
            ->middleware('throttle:sms-test')->name('sms.test');
        // پترنِ هر الگوی پیامک و نامِ متغیرهایش در پنل (۱۴، د-۸) — همان شکلِ «کد پترن» و «نام متغیر» ِ پیامکِ ورود
        Route::put('sms/patterns', [SmsController::class, 'patterns'])
            ->middleware('reauth')->name('sms.patterns');

        // ۱۴/۸ و «جزئیات ۷»: اطلاعیه‌ی تیم ساکنا؛ با ثبت فرستاده می‌شود
        Route::get('platform-announcements', [PlatformAnnouncementController::class, 'index'])->name('platform-announcements.index');
        Route::post('platform-announcements/preview', [PlatformAnnouncementController::class, 'preview'])->name('platform-announcements.preview');
        Route::post('platform-announcements', [PlatformAnnouncementController::class, 'store'])->name('platform-announcements.store');
        Route::delete('platform-announcements', [PlatformAnnouncementController::class, 'clear'])->name('platform-announcements.clear');
        Route::delete('platform-announcements/{announcement}', [PlatformAnnouncementController::class, 'destroy'])->whereNumber('announcement')->name('platform-announcements.destroy');
        // ۱۴/۸: پیامکِ عمومی از خطِ جدا (د-۸)؛ ارسال با تأییدِ دوباره
        Route::get('platform-sms', [PlatformSmsController::class, 'index'])->name('platform-sms.index');
        Route::post('platform-sms/preview', [PlatformSmsController::class, 'preview'])->name('platform-sms.preview');
        Route::post('platform-sms', [PlatformSmsController::class, 'store'])->middleware(['reauth', 'throttle:sms-campaign'])->name('platform-sms.store');
        Route::post('platform-sms/{campaign}/cancel', [PlatformSmsController::class, 'cancel'])->name('platform-sms.cancel');
        Route::post('platform-sms-texts', [PlatformSmsController::class, 'storeText'])->name('platform-sms-texts.store');
        Route::put('platform-sms-texts/{text}', [PlatformSmsController::class, 'updateText'])->name('platform-sms-texts.update');
        Route::delete('platform-sms-texts/{text}', [PlatformSmsController::class, 'destroyText'])->name('platform-sms-texts.destroy');

        // تنظیماتِ فوترِ سایت: تماس و شبکه‌های اجتماعی
        Route::get('site-settings', [SiteSettingsController::class, 'show'])->name('site-settings.show');

        // صفِ تیکت‌های پشتیبانی (۱۴/۴؛ سندِ سوپر ادمین ۶۴–۶۹)
        Route::get('tickets', [SystemSupportTicketController::class, 'index'])->name('tickets.index');
        Route::get('tickets/{ticket}', [SystemSupportTicketController::class, 'show'])->name('tickets.show');
        Route::patch('tickets/{ticket}', [SystemSupportTicketController::class, 'update'])->name('tickets.update');
        Route::post('tickets/{ticket}/replies', [SystemSupportTicketController::class, 'reply'])
            ->middleware('throttle:support-ticket-replies')->name('tickets.reply');
        Route::post('tickets/{ticket}/notes', [SystemSupportTicketController::class, 'note'])
            ->middleware('throttle:support-ticket-replies')->name('tickets.note');
        Route::get('tickets/{ticket}/files/{file}', [SystemSupportTicketController::class, 'file'])->whereNumber('file')->name('tickets.file');
        Route::get('tickets/{ticket}/messages/{message}/attachment', [SystemSupportTicketController::class, 'attachment'])
            ->whereNumber('message')->name('tickets.attachment');

        // صفِ بازخوردهای صفحه‌ی پشتیبانی (مرحلهٔ ۷ · فاز ۴)
        Route::get('feedback', [SystemFeedbackController::class, 'index'])->name('feedback.index');
        Route::patch('feedback/{feedback}', [SystemFeedbackController::class, 'update'])->name('feedback.update');
        // پاسخ به عضو (مرحلهٔ ۸ · فاز ۶) — اعلانِ شخصی، فقط برای همان کاربر
        Route::post('feedback/{feedback}/replies', [SystemFeedbackController::class, 'reply'])
            ->middleware('throttle:feedback-reply')->name('feedback.reply');
        Route::put('site-settings', [SiteSettingsController::class, 'update'])->name('site-settings.update');

        // همه‌ی اعضای ثبت‌نام‌شده: جست‌وجو، مشاهده و تغییر نقش
        Route::get('members', [MemberController::class, 'index'])->name('members.index');
        // نقش و حذفِ هر کاربرِ سامانه (فاز ۱۰)
        Route::patch('members/{user}', [MemberController::class, 'update'])
            ->middleware('reauth')->name('members.update');
        Route::get('members/{user}/erasure', [MemberController::class, 'erasure'])->whereNumber('user')->name('members.erasure');
        Route::delete('members/{user}', [MemberController::class, 'destroy'])
            ->middleware('reauth')->name('members.destroy');

        // «تنظیمات حساب» (۱۶/۱۲): قیمتِ هر واحد و تخفیفِ مدت‌ها؛ شش پلن ثابت‌اند و فقط روشن و خاموش می‌شوند
        Route::get('pricing', [PricingController::class, 'show'])->name('pricing.show');
        Route::put('pricing', [PricingController::class, 'update'])->middleware('reauth')->name('pricing.update');
        Route::get('plans', [PlanController::class, 'index'])->name('plans.index');
        Route::post('plans/grant', [PlanController::class, 'grant'])->name('plans.grant');
        Route::patch('plans/{plan}/toggle', [PlanController::class, 'toggle'])->name('plans.toggle');

        // «خریدها» (۱۶/۱۲): جمعِ ماهانه و سالانه با جزئیات — فقط دیدن
        Route::get('purchases', [PurchaseController::class, 'index'])->name('purchases.index');
        Route::get('purchases/overview', [PurchaseController::class, 'overview'])->name('purchases.overview');
        Route::get('subscriptions/{subscription}/receipt', [PurchaseController::class, 'receipt'])
            ->name('subscriptions.receipt');
        // ۱۲/۲: تأیید و ردِ دستی برداشته شد — هیچ اشتراکی جز با تأییدِ درگاه فعال نمی‌شود؛ یک چرخه ۴۱۰
        Route::post('subscriptions/{subscription}/approve', [RetiredEndpointController::class, 'onlineOnly'])
            ->whereNumber('subscription')->name('subscriptions.approve');
        Route::post('subscriptions/{subscription}/reject', [RetiredEndpointController::class, 'onlineOnly'])
            ->whereNumber('subscription')->name('subscriptions.reject');
        // ۱۲/۲: «پرداخت شد ولی مجتمع ساخته نشد» ← ثبتِ بازپرداختِ بانکی، با تأییدِ تازه‌ی رمز؛ فعال‌سازی نیست
        Route::post('checkouts/{intent}/refund', [PurchaseController::class, 'refund'])
            ->middleware('reauth')->name('checkouts.refund');

        // تبلیغات صفحه‌ی فرود سطح پلتفرم‌اند (نه متعلق به یک مجتمع)
        Route::get('ads', [SystemAdvertisementController::class, 'index'])->name('ads.index');
        Route::post('ads', [SystemAdvertisementController::class, 'store'])->name('ads.store');
        // POST و نه PUT: آپلود فایل با multipart از PUT در PHP خوانده نمی‌شود
        Route::post('ads/{advertisement}', [SystemAdvertisementController::class, 'update'])->name('ads.update');
        Route::patch('ads/{advertisement}/toggle', [SystemAdvertisementController::class, 'toggle'])
            ->name('ads.toggle');
        Route::delete('ads/{advertisement}', [SystemAdvertisementController::class, 'destroy'])
            ->name('ads.destroy');

        /*
         * بلاگ (مرحلهٔ ۶ · فاز ۱۱). `images` پیش از `{post}` تا شناسه‌ی عددی
         * جایش را نگیرد. پیش‌نمایش مسیرِ جدا ندارد: سوپرادمین صفحه‌ی واقعیِ
         * پیش‌نویس را می‌بیند (`/blog/{slug}`، noindex) — دقیقاً همان که
         * منتشر خواهد شد، بی‌آنکه رابط HTML را خودش در DOM بنویسد.
         */
        Route::get('blog/posts', [BlogPostController::class, 'index'])->name('blog.posts.index');
        Route::post('blog/posts', [BlogPostController::class, 'store'])->name('blog.posts.store');
        Route::post('blog/images', [BlogPostController::class, 'image'])
            ->middleware('throttle:blog-images')->name('blog.images');
        Route::get('blog/posts/{post}', [BlogPostController::class, 'show'])->name('blog.posts.show');
        Route::put('blog/posts/{post}', [BlogPostController::class, 'update'])->name('blog.posts.update');
        Route::delete('blog/posts/{post}', [BlogPostController::class, 'destroy'])->name('blog.posts.destroy');
        Route::get('blog/categories', [BlogCategoryController::class, 'index'])->name('blog.categories.index');
        Route::post('blog/categories', [BlogCategoryController::class, 'store'])->name('blog.categories.store');
        Route::put('blog/categories/{category}', [BlogCategoryController::class, 'update'])
            ->name('blog.categories.update');
        Route::delete('blog/categories/{category}', [BlogCategoryController::class, 'destroy'])
            ->name('blog.categories.destroy');

        // لاگ فعالیت فقط خواندنی است؛ رویداد ثبت‌شده نباید از رابط کاربری
        // قابل حذف باشد، وگرنه ارزش ردیابی‌اش را از دست می‌دهد.
        Route::get('audit-logs', [AuditLogController::class, 'index'])->name('audit-logs.index');

        Route::get('backups', [SystemBackupController::class, 'index'])->name('backups.index');
        Route::post('backups', [SystemBackupController::class, 'store'])
            ->middleware('throttle:backups')->name('backups.store');
        Route::get('backups/{backup}/download', [SystemBackupController::class, 'download'])
            ->middleware('reauth')->name('backups.download');
        // مخرب‌ترین عملیات سامانه؛ حتی برای ادمین کل هم سقف داشته باشد
        Route::post('backups/restore', [SystemBackupController::class, 'restore'])
            ->middleware(['reauth', 'throttle:system-restore'])->name('backups.restore');

        /*
         * ⚠️ تغییرِ پرچم فقط از این مسیر ممکن است و کلید باید در
         * `config/features.php` تعریف شده باشد. بدونِ آن، یک غلطِ تایپی
         * بی‌صدا در `settings` ذخیره می‌شد و کسی نمی‌فهمید چرا پرچم اثر
         * ندارد.
         */
        Route::get('features', [FeatureFlagController::class, 'catalogue'])->name('features.index');
        // حالتِ تعمیر، ثبت‌نامِ عمومی و بقیه‌ی کلیدها (فاز ۱۰)
        Route::put('features/{flag}', [FeatureFlagController::class, 'update'])
            ->middleware('reauth')->name('features.update');
    });
});
