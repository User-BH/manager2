<?php

namespace App\Services\Backup;

/**
 * فهرستِ رسمیِ آنچه در بکاپ می‌رود — و آنچه عمداً نمی‌رود (R58).
 *
 * ─── 🔴 چرا این کلاس ساخته شد ──────────────────────────────────────────────
 * ⚠️ اندازه‌گیری نشان داد «بکاپِ کاملِ سیستم» کامل **نبود**: از ۴۶ جدولِ
 * سامانه فقط ۱۸ تا در فایل می‌رفتند و ۲۸ تا هیچ‌جا نبودند. بدترینشان:
 *
 *   `wallet_transactions` — **دفترِ کیفِ پول**
 *
 * موجودیِ کیفِ پول ستون نیست؛ `WalletService::balance()` آن را از جمعِ
 * بستانکار منهای بدهکارِ همین جدول حساب می‌کند. یعنی بازیابی از بکاپ،
 * موجودیِ **هر ساکن را صفر** می‌کرد — بی‌آنکه خطایی بدهد یا جایی قرمز شود.
 * سامانه پس از بازیابی سالم به نظر می‌رسید: مجتمع‌ها، کاربران، قبض‌ها و
 * پرداخت‌ها همه سرِ جایشان بودند و فقط پولِ مردم ناپدید شده بود.
 *
 * `payment_allocations` (کدام پرداخت کدام قبض را بست) و `message_units`
 * (پیام برای کدام واحدها فرستاده شده) هم نبودند — یعنی پرداخت‌ها بی‌قبض و
 * پیام‌ها بی‌مخاطب برمی‌گشتند.
 *
 * ─── چرا فهرستِ «حذف‌شده‌ها» هم صریح است ────────────────────────────────────
 * ⚠️ ریشه‌ی نقص این بود که فهرست فقط «آنچه هست» را می‌گفت. جدولِ تازه‌ای که
 * کسی می‌ساخت، بی‌سروصدا بیرون می‌ماند و **هیچ‌چیز اعتراض نمی‌کرد**.
 *
 * حالا هر جدولِ سامانه باید در یکی از دو فهرستِ زیر باشد. جدولِ
 * طبقه‌بندی‌نشده یعنی `BackupCoverageTest` قرمز می‌شود، و توسعه‌دهنده مجبور
 * است **تصمیم بگیرد** — نه اینکه فراموش کند.
 */
final class BackupManifest
{
    /**
     * جدول‌هایی که در بکاپ ذخیره می‌شوند.
     *
     * ترتیب از والد به فرزند است. بازیابی کلیدهای خارجی را موقتاً خاموش
     * می‌کند، پس ترتیب امروز لازمِ مطلق نیست — ولی نگه‌داشتنش یعنی اگر روزی
     * آن خاموش‌کردن برداشته شود، درج همچنان کار می‌کند.
     *
     * @var list<string>
     */
    public const TABLES = [
        'plans',
        // قیمتِ هر مدتِ هر پلن (۱۳/۶) — بازنشسته از ۱۶/۱۲، داده‌اش مانده
        'plan_prices',
        // درصدِ تخفیفِ مدت‌ها (۱۶/۱۲) — بی آن، پس از بازیابی تخفیف‌ها به مقدارِ سند برمی‌گردند
        'term_discounts',
        'complexes',
        'users',
        'buildings',
        'units',
        'unit_user',
        // نوشته‌ی خودِ ساکن درباره‌ی واحدش (۱۶/۵) — پس از مجتمع، حساب و واحد
        'unit_declarations',
        'complex_invitations',
        // عضویت‌ها و تاریخچه‌شان (مرحلهٔ ۱۰ · فاز ۲) — پس از حساب، مجتمع و دعوت
        'complex_memberships',
        // واگذاری‌های مدیریتِ اصلی (۱۴/۱، پ۵) — سابقه‌ی تأییدِ دوطرفه؛ پس از عضویت و حساب
        // درخواست‌های بازیابیِ حساب و تصمیمِ ادمینِ کل — سابقه‌ی امنیتی (مرحلهٔ ۹)
        'account_recovery_requests',
        'charge_rules',
        // سرویسِ دوره‌ای (۱۴/۶) — پیش از هزینه که به آن اشاره می‌کند
        'periodic_services',
        'expenses',
        'incomes',
        // اجاره‌بهای هر واحد، صدورِ خودکار و دفترِ خودِ واحدها (۱۶/۹)
        'unit_rents',
        'rent_schedules',
        'unit_ledger_entries',
        // قبضِ صادرشده‌ی مدیر (۱۶/۸) — پیش از سهم‌هایش
        'bill_batches',
        'bill_files',
        'bills',
        'payments',
        'payment_files',
        // تاریخچه‌ی تغییراتِ قبض (۱۴/۲) — پس از قبض
        'bill_events',
        'payment_allocations',
        // شبای تسهیمِ هر مجتمع و تصمیمِ بررسی (۲۰۲۶-۱۰-۳۱) — پس از مجتمع و حساب؛ بی آن درگاهِ قبض پس از بازیابی بسته می‌ماند
        'settlement_accounts',
        'wallet_transactions',
        // بازپرداخت‌های معوق (۲۰۲۶-۱۰-۳۱، جایگزینِ کیف) — پس از پرداخت و قبض
        'refunds',
        // ردیف‌های دستیِ صندوق (۱۴/۳) — مانده‌ی صندوق بی آن‌ها پس از بازیابی غلط است
        'fund_entries',
        // مخاطبانِ غیرِ عضوِ دفترچه‌ی تلفن (۱۴/۵)
        'phone_book_contacts',
        // عملیاتِ مجتمع (۱۴/۶) — پدر پیش از فرزند؛ `periodic_services` پیش از `expenses` است
        'service_ratings',
        // بی این، بازگردانی هشدارِ امروز را دوباره می‌فرستد
        'operation_notices',
        'complex_guards',
        'guard_people',
        'guard_ratings',
        'guard_shifts',
        'operation_reports',
        'incidents',
        'incident_units',
        'incident_related_units',
        'incident_assignees',
        'incident_people',
        'incident_messages',
        'incident_attachments',
        'operation_events',
        // آیین‌نامه، مشاعات و فایل‌هایشان (۱۶/۱۰)
        'rule_entries',
        'amenities',
        'amenity_bookings',
        // قراردادها و فضاهای تبلیغاتی (۱۶/۱۱) — پوشه پیش از فایلی که در آن است
        'contract_terms',
        'document_folders',
        'ad_spaces',
        'ad_bookings',
        'ad_payments',
        'ad_reservations',
        'ad_orders',
        'complex_files',
        // اسنادِ ۱۴/۷ — بازنشسته از ۱۶/۱۱، داده‌اش مانده
        'meeting_minutes',
        'meeting_minute_units',
        'meeting_minute_signers',
        'meeting_minute_versions',
        'meeting_minute_confirmations',
        'contracts',
        'contract_parties',
        'contract_versions',
        'contract_notices',
        'document_attachments',
        'discounts',
        'announcements',
        'announcement_reads',
        'notification_marks',
        // اطلاع‌رسانی (۱۴/۸)
        'announcement_units',
        'announcement_people',
        'platform_announcements',
        'platform_announcement_reads',
        'platform_sms_texts',
        'platform_sms_campaigns',
        'platform_sms_recipients',
        // پنلِ سوپر ادمین (۱۴/۹)
        'plan_card_versions',
        'platform_events',
        'platform_event_reads',
        'blog_post_views',
        'site_visits',
        // گفت‌وگو پیش از پیام: پیام به آن اشاره می‌کند (مرحلهٔ ۶ · فاز ۱۲)
        'conversations',
        'conversation_units',
        'conversation_people',
        'conversation_tops',
        // ناظرِ گروه و سنجاق‌ها (۱۰/۱۰)
        'conversation_moderators',
        'conversation_pins',
        'messages',
        'message_units',
        'message_reads',
        // غنی‌سازی (فاز ۱۴): واکنش و گزارش پس از پیام
        'message_reactions',
        'message_reports',
        'message_polls',
        'poll_options',
        'poll_votes',
        'service_requests',
        'service_request_comments',
        'settings',
        'subscriptions',
        // یادآورِ تمدیدِ اشتراک (۱۶/۳) پس از اشتراک — مثلِ `contract_notices`: بی آن، بازگردانی یادآورِ امروز را دوباره می‌فرستاد
        'subscription_reminders',
        // قصدِ خرید پیش از وجودِ مجتمع (مرحلهٔ ۹ · فاز ۴) — سابقه‌ی مالی
        'checkout_intents',
        'sms_campaigns',
        'advertisements',
        // بلاگ (مرحلهٔ ۶ · فاز ۱۱) — دسته و برچسب پیش از مقاله، جدولِ واسط پس از آن
        'blog_categories',
        'blog_tags',
        'blog_posts',
        'blog_post_tag',
        // بازخوردِ صفحه‌ی پشتیبانی (مرحلهٔ ۷ · فاز ۴)؛ نوشته‌ی کاربر است، نه تله‌متری
        'feedback',
        // پاسخِ ادمینِ کل به بازخورد (مرحلهٔ ۸ · فاز ۶)؛ همان‌قدر داده‌ی کاربر است
        'feedback_replies',
        // تیکتِ پشتیبانی و گفت‌وگویش (۱۴/۴) — نوشته‌ی کاربر و تیم؛ پیام پس از تیکت
        'support_tickets',
        'support_ticket_messages',
        'support_ticket_files',
        'notification_settings',
        'notifications',
        // یادآورهای تقویم (۱۳/۷) — نوشته‌ی کاربر
        'reminders',
        'reminder_skips',
        // چینش و تمِ داشبوردِ هر حساب (۱۶/۵)
        'dashboard_preferences',
        'audit_logs',
    ];

    /**
     * جدول‌هایی که در بکاپ **نمی‌روند** — هرکدام با دلیلش.
     *
     * ⚠️ دلیل اجباری است. فهرستی که فقط نام دارد، شش ماه بعد کسی نمی‌داند
     * عمدی بوده یا فراموشی.
     *
     * @var array<string, string>
     */
    public const EXCLUDED = [
        'migrations' => 'وضعیت schema است و با `php artisan migrate` بازساخته می‌شود؛ بازگرداندنش یعنی لاراول فکر کند مهاجرتی اجرا شده که نشده.',
        'backups' => 'فهرست خود فایل‌های بکاپ است. بازگرداندنش ردیف‌هایی می‌سازد که به فایل‌های ناموجود اشاره می‌کنند.',
        'sessions' => 'گذرا. بعد از بازیابی همه باید دوباره وارد شوند — که خودش درست‌ترین رفتار است.',
        'cache' => 'گذرا و بازتولیدپذیر؛ بازگرداندنش یعنی سامانه با پاسخ‌های کهنه‌ی قبل از حادثه بالا بیاید.',
        'cache_locks' => 'گذرا. بازگرداندن یک قفل کهنه یعنی کاری که هرگز آزاد نمی‌شود.',
        'jobs' => 'صف. کار نیمه‌تمام دیروز نباید بعد از بازیابی دوباره اجرا شود.',
        'job_batches' => 'صف؛ همان دلیل بالا — دسته‌ی نیمه‌تمام دیروز بعد از بازیابی معنایی ندارد.',
        'failed_jobs' => 'صف؛ سابقه‌ی خطاست نه داده‌ی کسب‌وکار.',
        'otp_codes' => 'کدهای چنددقیقه‌ای. هفت روز نگه‌داری می‌شوند و بازگرداندنشان بی‌معنی است.',
        'password_reset_tokens' => 'گذرا و امنیتی؛ بازگرداندن توکن کهنه فقط سطح حمله است.',
        'email_codes' => 'کدهای ایمیلی چنددقیقه‌ای (۱۶/۴) — همان دلیل `otp_codes`.',
        'email_login_requests' => 'ایمیل و رمز تأییدنشده با عمر ۱۵ دقیقه (۱۶/۴)؛ ایمیل تأییدشده در `users` است.',
        'phone_change_requests' => 'تغییر شماره‌ی تأییدنشده با عمر ۱۵ دقیقه؛ بازگرداندنش کد کهنه را دوباره زنده می‌کرد (مرحلهٔ ۹).',
        'trusted_devices' => 'توکن «مرا به خاطر بسپار». از دست رفتنشان فقط یعنی یک بار تأیید دوباره — جهت امن خرابی.',
        'login_events' => 'تاریخچه‌ی ورود (فاز ۱۰). تله‌متری امنیتی شش‌ماهه است نه داده‌ی کسب‌وکار؛ بعد از بازیابی از نو پر می‌شود و از دست رفتنش فقط یعنی یک هشدار «دستگاه جدید» برای ورود بعدی.',
        'generated_documents' => 'PDFهای تولیدشده. پارامترشان ذخیره است و بازتولید می‌شوند؛ خودشان هم هر دو هفته هرس می‌شوند.',
        'web_vitals' => 'سنجه‌ی کارایی. حجیم، ۹۰ روزه، و از دست رفتنش هیچ کار کاربری را نمی‌شکند.',
        'error_events' => 'سیاهه‌ی خطا. تشخیصی است نه داده‌ی کسب‌وکار.',
        'unit_exports' => 'سابقه‌ی خروجی‌های هفت‌روزه‌ی شخصی واحد؛ قابل ساخت دوباره',
        'platform_exports' => 'سابقه‌ی خروجی‌های هفت‌روزه‌ی پلتفرم (۱۴/۹)؛ فایلش بازساختنی و جزو بکاپ نیست.',
        'assistant_messages' => 'گفت‌وگوی دستیار (۱۳/۸): ۳۰ روزه و هر پاسخ از داده‌ی زنده دوباره ساخته می‌شود؛ هیچ کاری به آن بند نیست، و نسخه‌ی دوم پرسش‌های کاربران در بکاپ فقط سطح افشا را بزرگ می‌کرد.',
    ];

    /**
     * جدول‌هایی که در فایلِ بکاپ **هستند** ولی هنگام بازیابی خالی نمی‌شوند.
     *
     * `audit_logs` عمداً اینجاست: اگر بازیابی سیاهه‌ی ممیزی را هم برگرداند،
     * هرکس می‌تواند با یک بازیابی ردِ پای خودش را بشوید.
     *
     * @var list<string>
     */
    public const RESTORE_EXCLUDED = ['audit_logs'];

    /**
     * پوشه‌هایی از دیسکِ خصوصی که در آرشیوِ فایل‌ها می‌روند.
     *
     * @var array<string, string>
     */
    public const FILE_ROOTS = [
        'receipts' => 'رسید پرداخت ساکنین',
        'subscription-receipts' => 'رسید پرداخت اشتراک مجتمع‌ها',
        'messages' => 'پیوست پیام‌ها',
        'requests' => 'پیوست درخواست‌های خدمات',
        'bills' => 'سند قبض‌ها (۱۴/۲)',
        'ads' => 'تصویر آگهی‌ها',
        'blog' => 'تصویرهای بلاگ',
        // مرحلهٔ ۱۰ · فاز ۷: تصویرِ پروفایلِ حساب‌ها (بی‌آن، هرسِ فایل‌های بی‌صاحب پاکشان می‌کرد)
        'avatars' => 'تصویر پروفایل حساب‌ها',
        'tickets' => 'تصویر پیوست تیکت‌های پشتیبانی (۱۴/۴)',
        'operations' => 'پیوست سرویس‌ها، نگهبان‌ها، گزارش‌ها، حوادث و شکایات، آیین‌نامه، مشاعات، قراردادها و تبلیغات (۱۴/۶، ۱۶/۱۰، ۱۶/۱۱)',
        'records' => 'فایل و پیوست صورت‌جلسات و قراردادها (۱۴/۷)',
        'announcements' => 'پیوست اطلاعیه‌ها (۱۴/۸)',
    ];

    /**
     * پوشه‌هایی که عمداً آرشیو نمی‌شوند.
     *
     * @var array<string, string>
     */
    public const EXCLUDED_ROOTS = [
        'backups' => 'خود فایل‌های بکاپ. آرشیوکردنشان یعنی هر بکاپ، بکاپ قبلی را در خود ببرد و حجم نمایی شود.',
        'unit-exports' => 'خروجی‌های هفت‌روزه‌ی شخصی واحد، قابل ساخت دوباره',
        'platform-exports' => 'خروجی‌های هفت‌روزه‌ی پلتفرم (۱۴/۹)؛ خودشان رونوشت داده‌اند و بازساختنی.',
        'documents' => 'PDFهای بازتولیدپذیر که هر دو هفته هرس می‌شوند.',
    ];

    /**
     * ستون‌هایی که مسیرِ فایل نگه می‌دارند → پوشه‌ی متناظرشان.
     *
     * ⚠️ این نگاشت پایه‌ی محافظِ «هر مسیرِ ذخیره‌شده باید بکاپ شود» است.
     * `web_vitals.path` عمداً اینجا نیست: مسیرِ URL است نه فایل — و دقیقاً
     * همان دامی که یک تستِ ساده‌لوحانه‌ی «هر ستونی به نامِ path» در آن
     * می‌افتد.
     *
     * @var array<string, string>
     */
    public const PATH_COLUMNS = [
        'payments.receipt_path' => 'receipts',
        'payment_files.path' => 'receipts',
        'subscriptions.receipt_path' => 'subscription-receipts',
        'messages.attachment_path' => 'messages',
        'service_requests.attachment_path' => 'requests',
        // سندِ قبض (۱۴/۲؛ سندِ مدیر ۱۱.۱۰)
        'bill_files.path' => 'bills',
        'advertisements.image_path' => 'ads',
        'blog_posts.cover_path' => 'blog',
        'users.avatar_path' => 'avatars',
        'support_ticket_messages.attachment_path' => 'tickets',
        'support_ticket_files.path' => 'tickets',
        'periodic_services.attachment_path' => 'operations',
        'complex_guards.photo_path' => 'operations',
        'guard_people.photo_path' => 'operations',
        'complex_files.path' => 'operations',
        'operation_reports.attachment_path' => 'operations',
        'incident_attachments.attachment_path' => 'operations',
        'meeting_minute_versions.file_path' => 'records',
        'contract_versions.file_path' => 'records',
        'document_attachments.attachment_path' => 'records',
        'announcements.attachment_path' => 'announcements',
        'generated_documents.path' => 'documents',
        'backups.path' => 'backups',
    ];

    /**
     * ستون‌هایی که **شبیهِ** مسیرِ فایل‌اند ولی نیستند.
     *
     * ⚠️ بدونِ این فهرست، محافظِ «هر ستونِ مسیر باید بکاپ شود» یا
     * `web_vitals.path` را اشتباه علامت می‌زد، یا — بدتر — کسی برای ساکت
     * کردنش الگو را شل می‌کرد و آن‌وقت ستونِ فایلِ واقعیِ بعدی هم از تور
     * رد می‌شد.
     *
     * @var array<string, string>
     */
    public const NON_FILE_PATH_COLUMNS = [
        'unit_exports.path' => 'خروجی هفت‌روزه‌ی شخصی واحد؛ قابل ساخت دوباره',
        'platform_exports.path' => 'خروجی هفت‌روزه‌ی پلتفرم (۱۴/۹)؛ فایل است ولی بازساختنی و عمداً بیرون بکاپ.',
        'web_vitals.path' => 'مسیر URLی صفحه است که سنجه روی آن ثبت شده، نه فایلی روی دیسک.',
    ];

    /**
     * جدول‌هایی که هنگام بازیابی خالی و دوباره پر می‌شوند.
     *
     * @return list<string>
     */
    public static function restoreTables(): array
    {
        return array_values(array_diff(self::TABLES, self::RESTORE_EXCLUDED));
    }

    /**
     * هر جدولی که تصمیمی درباره‌اش گرفته شده — چه در بکاپ، چه بیرونِ آن.
     *
     * @return list<string>
     */
    public static function classified(): array
    {
        return array_merge(self::TABLES, array_keys(self::EXCLUDED));
    }
}
