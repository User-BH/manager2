# گزارشِ نهاییِ مرحلهٔ ۱۵ — داشبوردِ ثبت‌نامِ اولیه (۱۵/۷)

**منبع:** «مشخصات اجرایی داشبورد ثبت‌نام اولیه Sakena» و ماتریس و بخش‌های اجرای [STAGE15_ROADMAP.md](STAGE15_ROADMAP.md). هر
وضعیت یکی از پنج وضعیتِ بخشِ ۲۱ ِ سند است و فقط با شاهدِ اجراشده.

## ۱. سه سطحِ آمادگی (سند ۲۲)

| سطح                      | تصمیم         | دلیل                                                                                                               |
| ------------------------ | ------------- | ------------------------------------------------------------------------------------------------------------------ |
| **CODE READY**           | اعلام می‌شود  | هیچ ردیفِ OPEN در جدولِ بخشِ ۲ نیست؛ نقص‌های پیداشده بسته شدند؛ مجموعه‌ی کامل، E2E و CI در بخشِ ۴                  |
| **ENVIRONMENT VERIFIED** | اعلام نمی‌شود | Preview و سایتِ اصلی سنجیده نشده‌اند (`deploy.yml` راز و سرورِ آزمایشی ندارد)؛ درگاهِ واقعی و Safari ِ واقعی هم نه |
| **PRODUCTION READY**     | اعلام نمی‌شود | پیش‌شرطش ENVIRONMENT VERIFIED و تأییدِ صریحِ کارفرما برای انتقال به سایتِ اصلی است (سند ۱۷.۲)                      |

## ۲. جدولِ بخشِ ۲۴ ِ سند

| بخش                           | وضعیت                                                    | شاهد                                                                                                   | محدودیت یا وابستگی                                                    |
| ----------------------------- | -------------------------------------------------------- | ------------------------------------------------------------------------------------------------------ | --------------------------------------------------------------------- |
| Right Sidebar                 | VERIFIED                                                 | `registrantExperience.test` (فهرستِ صریحِ پنج گزینه)، `initial-dashboard`، `registrant-journey`        | —                                                                     |
| Help Main Page                | VERIFIED                                                 | `registrantGuide.test`، `registrant-journey`                                                           | ویدئوی Demo هنوز نرسیده؛ جایش رزرو است                                |
| Manager Guide                 | VERIFIED                                                 | همان؛ ده مرحله از جریانِ واقعی در `guideContent.ts`                                                    | ویدئوی اختصاصی هنوز نرسیده                                            |
| Unit Guide                    | VERIFIED                                                 | همان؛ سه روش، QR جدا از دعوتِ مستقیم                                                                   | ویدئوی اختصاصی هنوز نرسیده                                            |
| Help Accordions               | VERIFIED                                                 | `registrantGuide.test` (نُه پرسش، `aria-expanded`، `inert`)                                            | —                                                                     |
| Create Community — Type       | VERIFIED                                                 | `registrantPurchase.test`، `test_plans_are_checked_on_the_server`                                      | —                                                                     |
| Create Community — Plan       | VERIFIED                                                 | همان؛ امکانات از کاتالوگ و `Entitlements` ِ سرور                                                       | —                                                                     |
| Create Community — Duration   | VERIFIED                                                 | `test_the_new_two_and_thirty_month_durations_are_bought_at_the_table_price`، `registrantPurchase.test` | ۲ و ۳۰ ماه تا قیمت‌گذاریِ سوپر ادمین «قیمت تعیین نشده» می‌مانند       |
| Create Community — Payment    | IMPLEMENTATION READY — ENVIRONMENT VERIFICATION REQUIRED | `CheckoutIntentTest`، `checkout-journey` با درگاهِ آزمایشی                                             | درگاهِ واقعی سنجیده نشده ([NOT_VERIFIED.md](NOT_VERIFIED.md) بخشِ ۱۰) |
| Community Creation            | VERIFIED                                                 | `CheckoutConcurrencyTest` (پردازه‌های هم‌زمان)، `MemberComplexPurchaseTest`                            | MySQL فقط در CI                                                       |
| Membership Request Submission | VERIFIED                                                 | `JoinRequestTest`، `joinByManagerPhone.test`                                                           | نامِ مجتمع پیش از ارسال عمداً نشان داده می‌شود (۴.۵ ِ نقشه‌ی راه)     |
| 72-Hour Cooldown              | VERIFIED                                                 | پنج آزمونِ `JoinRequestTest`، `JoinRequestConcurrencyTest` (پردازه‌های هم‌زمان)                        | —                                                                     |
| Incoming Requests             | VERIFIED                                                 | دعوت‌های دریافتی و `test_the_applicant_sees_only_their_own_request_history` (تصمیمِ ت-۲)               | —                                                                     |
| Request Acceptance            | VERIFIED                                                 | `JoinRequestTest`، `InvitationConcurrencyTest`                                                         | —                                                                     |
| Request Rejection             | VERIFIED                                                 | `test_rejecting_leaves_the_applicant_alone`، `test_a_rejected_request_keeps_its_history_…`             | —                                                                     |
| Notifications                 | VERIFIED                                                 | `ComplexCommunicationsTest`، `registrantExperience.test`                                               | —                                                                     |
| Notification Deletion         | VERIFIED                                                 | `test_clearing_the_history_keeps_every_source_…` (حذفِ دوباره بی‌اثر)                                  | —                                                                     |
| Support Ticket Submission     | VERIFIED                                                 | `SupportTicketTest`، `ticketDraft.test`                                                                | —                                                                     |
| My Tickets                    | VERIFIED                                                 | `test_the_owners_list_shows_the_last_public_message_and_never_an_internal_note`                        | —                                                                     |
| Authorization                 | VERIFIED                                                 | `BolaSweepTest` (۱۴/۱۲، جهانِ واقعی)، `AuthorizationAttackTest`، `InitialAccountTest`                  | —                                                                     |
| Database Integrity            | VERIFIED                                                 | `live_key` ِ یکتا، قفلِ ردیف و تلاشِ دوباره در بن‌بست (`ConcurrencyTest`)، `SchemaConstraintTest`      | MySQL فقط در CI                                                       |
| Adversarial Tests             | VERIFIED                                                 | بخشِ ۳                                                                                                 | —                                                                     |
| Regression                    | VERIFIED                                                 | بخشِ ۴                                                                                                 | Firefox فقط در CI                                                     |
| Environment Verification      | BLOCKED BY EXTERNAL ENVIRONMENT                          | —                                                                                                      | Preview و سایتِ اصلی، درگاه، Safari ِ واقعی                           |

## ۳. خرابکاریِ عمدی

پانزده جهش روی قاعده‌های این مرحله. هر فایل پیش از جهش پشتیبان گرفته و پس از آن از همان بایت‌ها برگردانده شد (نه git)؛ پس
از اجرا همه با پشتیبان برابر بودند.

| نتیجه                 | تعداد | جهش‌ها                                                                                                                                                                                                                                                                                                                          |
| --------------------- | ----- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| کشته                  | ۱۳    | برداشتنِ محدودیتِ ۷۲ ساعت؛ نرمال‌نکردنِ شماره؛ تاریخچه‌ی دیگران؛ نبستنِ درخواستِ قدیمی؛ شماره‌ی مدیر در تاریخچه؛ یادداشتِ داخلی در خلاصه‌ی تیکت؛ برگشت به شش مدت؛ مدتِ بی‌قیمت خریدنی؛ پنهان‌شدنِ مدتِ بی‌قیمت؛ محدودیت مثلِ موفقیت؛ گزینه‌ی ششمِ سایدبار؛ پیوندِ دمو به‌جای ویدئو؛ پیش‌نویسِ تیکت                              |
| زنده، معادل           | ۱     | «تغییرِ نوع پلنِ ناسازگار را پاک نکند»: پلن و مدت از کاتالوگِ همان نوع مشتق می‌شوند، پس انتخابِ ناسازگار نه نمایش داده می‌شود نه به پرداخت می‌رسد                                                                                                                                                                               |
| سنجیده‌نشده روی MySQL | ۱     | «برداشتنِ قفلِ ردیفِ حساب»: روی SQLite زنده است، چون SQLite خودش نویسنده‌ها را پشتِ سرِ هم می‌گذارد و دومی «database is locked» می‌گیرد. قفل فقط روی MySQL معنا دارد؛ `JoinRequestConcurrencyTest` به کارِ MySQL ِ CI افزوده شد و با قفل آن‌جا اجرا می‌شود، ولی خودِ جهش روی MySQL اجرا نشد (Docker روی ماشینِ توسعه خاموش بود) |

دو شکافِ آزمون در دورِ اول پیدا و بسته شد: هم‌زمانیِ ارسالِ درخواست اصلاً آزمون نداشت (حالا `JoinRequestConcurrencyTest` با
پردازه‌های هم‌زمان و دستورِ `race:join-request`)، و «گزینه‌ی ششم» در آزمونِ واحد با خودِ پیکربندی مقایسه می‌شد (حالا با فهرستِ صریحِ سند).

## ۴. اجراها

| اجرا                       | نتیجه                                                                                                                               |
| -------------------------- | ----------------------------------------------------------------------------------------------------------------------------------- |
| مجموعه‌ی کامل و E2E ِ محلی | در پیامِ گزارشِ همین commit                                                                                                         |
| CI ِ گیت‌هاب               | هر فاز push و دنبال شد؛ نتیجه‌ی آخر در پیامِ گزارش                                                                                  |
| نقص‌های پیداشده و بسته     | ۵۰۰ ِ فهرستِ تیکت (ستونِ دوپهلو در `ofMany`)؛ تراکنشِ قفل‌دار بی تلاشِ دوباره در بن‌بست (`ConcurrencyTest`)؛ دو شکافِ آزمونِ بخشِ ۳ |
| ناپایداری                  | یک بار `initial-dashboard` در Chromium ِ محلی در انتظارِ `/me` timeout خورد و در اجرای بعدی و CI گذشت                               |

## ۵. آنچه باز است

| مورد                                              | وضعیت                                                        |
| ------------------------------------------------- | ------------------------------------------------------------ |
| سه ویدئوی راهنما                                  | جایشان رزرو است؛ با رسیدنِ فایل و زیرنویس فقط `GUIDE_VIDEOS` |
| تصویرِ نهاییِ دو کارتِ مسیر (ت-۴)                 | تصویرسازیِ برداریِ موقت                                      |
| قیمتِ ۲ و ۳۰ ماه                                  | با سوپر ادمین                                                |
| Preview، سایتِ اصلی، درگاهِ واقعی، Safari ِ واقعی | BLOCKED BY EXTERNAL ENVIRONMENT                              |
