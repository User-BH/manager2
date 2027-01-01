# گزارشِ نهاییِ مرحلهٔ ۱۶ — چهار داشبوردِ مسکونی و تجاری (۱۶/۱۳)

**منبع:** پوشه‌ی «ساختار» (نُه سند) و [STAGE16_ROADMAP.md](STAGE16_ROADMAP.md). ترتیبِ این گزارش بندِ ۷۷ ِ «فایلِ اجرایی» است.
وجودِ هر آزمونی که این‌جا نام برده شده را `DashboardsDocumentTest` می‌سنجد؛ نتیجه‌ی اجراها در بخشِ ۵ است.

## ۱. سه سطحِ آمادگی

| سطح                      | تصمیم         | دلیل                                                                                                              |
| ------------------------ | ------------- | ----------------------------------------------------------------------------------------------------------------- |
| **CODE READY**           | اعلام می‌شود  | کد و آزمون‌ها آماده‌اند و CI ِ `0d20194` در هر سیزده کار سبز است؛ موردهای OPEN ِ بخشِ ۲ منتظرِ سندِ کارفرما هستند |
| **ENVIRONMENT VERIFIED** | اعلام نمی‌شود | درگاهِ واقعی، فرستنده‌ی ایمیل، سرورِ آزمایشی، Safari و گوشیِ واقعی سنجیده نشده‌اند                                |
| **PRODUCTION READY**     | اعلام نمی‌شود | پیش‌شرطش ENVIRONMENT VERIFIED و تأییدِ صریحِ کارفرماست                                                            |

## ۲. قابلیت‌ها، وضعیت و شاهد

«آماده» = `IMPLEMENTATION READY — ENVIRONMENT VERIFICATION REQUIRED`: کد و آزمون هست و یک سرویسِ بیرونی مانده است.

| قابلیت                                            | وضعیت                           | شاهد                                                                                      | محدودیت                             |
| ------------------------------------------------- | ------------------------------- | ----------------------------------------------------------------------------------------- | ----------------------------------- |
| منوی پنج داشبورد از سرور، عینِ اسناد              | VERIFIED                        | `DashboardMenuTest`، `DashboardsDocumentTest`، `dashboardMenu.test`                       | —                                   |
| ترتیبِ قفل‌ها                                     | VERIFIED                        | `DashboardLockTest`، `CompletionLockTest`، `dashboardLockGate.test`                       | —                                   |
| قابلیت به تفکیکِ نوع و پلن                        | VERIFIED                        | `EntitlementTest::test_the_matrix_is_exactly_the_document`                                | —                                   |
| قیمتِ واحدمحور و جادوی پنج‌مرحله‌ایِ خرید         | VERIFIED                        | `UnitPricingTest`، `registrantPurchase.test`، `checkout-journey.spec`                     | با درگاهِ آزمایشی                   |
| تمدید، تغییرِ پلن، افزایش و کاهشِ واحد، یادآور    | VERIFIED                        | `SubscriptionSettingsTest`، `SubscriptionRenewalTest`، `accountSettings.test`             | با درگاهِ آزمایشی                   |
| ورود با موبایل و ثبت‌نام                          | VERIFIED                        | `PhoneLoginTest`، `authSchemas.test`                                                      | پیامکِ واقعی به سرویس‌دهنده بند است |
| ورود با ایمیل + رمز + کد                          | برداشته شد («جزئیات ۸»، بندِ ۶) | جایش «ورود با رمز عبور»: `PasswordLoginTest`، `passwordLogin.test`، `password-login.spec` | —                                   |
| اطلاعاتِ کاربری، تغییرِ شماره، ایمیل و رمز        | VERIFIED                        | `PhoneChangeTest`، `PasswordLoginTest`، `profileAndInformation.test`                      | —                                   |
| فرمِ مجتمع و واحد، مسکونی و تجاری                 | VERIFIED                        | `CommunityAndUnitInformationTest`، `UnitDeclarationTest`                                  | —                                   |
| تنظیماتِ داشبورد: چینش، پنهان‌کردن و تم           | VERIFIED                        | `DashboardPreferenceTest`، `dashboardSettings.test`                                       | —                                   |
| دعوت با QR، لینک، شماره و Excel؛ ظرفیت            | VERIFIED                        | `InvitationsAndResidentsTest`، `invitations.spec`، `public-join.spec`                     | —                                   |
| ساکنین و دفترچه‌ی تلفن                            | VERIFIED                        | `InvitationsAndResidentsTest`، `CommunityContactsTest`، `invitationsAndResidents.test`    | —                                   |
| چند مدیرِ اصلی و مدیرِ فرعی با هفت مجوز           | VERIFIED                        | `PrimaryManagerTest`، `managers.spec`، `management-journey.spec`                          | —                                   |
| صدور و تقسیمِ قبض، جریمه، ویرایش و حذف            | VERIFIED                        | `BillIssueTest`، `bills.test`، `bills-journey.spec`                                       | —                                   |
| بررسیِ پرداخت‌ها، پرداختِ یک‌جا، تاریخچه          | VERIFIED                        | `BillPaymentTest`، `RefundLedgerTest`، `PaymentStateMachineTest`                          | درگاهِ واقعی سنجیده نشده            |
| گزارش با نمودار، PDF و Excel                      | VERIFIED                        | `BillPaymentTest`، `LedgerTest`، `commercial-finance-journey.spec`                        | —                                   |
| اجاره‌بها، دستی و خودکار (تجاری)                  | VERIFIED                        | `RentTest`، `ledgerRent.test`                                                             | —                                   |
| هزینه‌ها و درآمدهای مدیر و، جدا، واحد (تجاری)     | VERIFIED                        | `LedgerTest`                                                                              | —                                   |
| آیین‌نامه، سرویس‌های دوره‌ای، نگهبانی             | VERIFIED                        | `RulesBoardTest`، `ComplexOperationsTest`، `operations-journey.spec`                      | —                                   |
| اطلاعیه، خسارات و حوادث، شکایات                   | VERIFIED                        | `CommunityCasesTest`، `ComplexCommunicationsTest`، `community-journey.spec`               | —                                   |
| رزروِ مشاعات                                      | VERIFIED                        | `AmenityBookingTest`، `AmenityConcurrencyTest`                                            | —                                   |
| پیام‌رسان و نظرسنجی                               | VERIFIED                        | `MessengerAudienceTest`، `PollRulesTest`، `messenger-journey.spec`                        | —                                   |
| قراردادها با پوشه (تجاری)                         | VERIFIED                        | `ContractsTest`، `contractsPages.test`، `contracts-journey.spec`                          | —                                   |
| فضاهای تبلیغاتی (تجاری)                           | VERIFIED                        | `AdSpacesTest`                                                                            | —                                   |
| سوپر ادمین: تنظیماتِ حساب، خریدها، نمای کلی       | VERIFIED                        | `PricingAndPurchasesTest`، `systemBilling.test`، `platform-panel.spec`                    | —                                   |
| پیامکِ یادآوریِ مدیر                              | آماده                           | `SmsCampaignTest`                                                                         | ارسالِ واقعی به سرویس‌دهنده بند است |
| ریسپانسیو در شش اندازه، راست‌به‌چپ                | VERIFIED                        | `dashboard-sizes.spec`، `responsive.spec`                                                 | شبیه‌سازی است، نه گوشیِ واقعی       |
| PWA                                               | VERIFIED                        | `PwaTest`، `CachePolicyTest`، `serviceWorkerPolicy.test`، `offline.spec`                  | نصب روی گوشیِ واقعی سنجیده نشده     |
| «اطلاعات بانکی» ِ مجتمع                           | OPEN                            | آیتمِ منو با «به‌زودی»                                                                    | سند: «بعداً می‌گویم» (ع-۵)          |
| پیامک در داشبوردِ واحد                            | OPEN                            | آیتمِ منو با «به‌زودی»                                                                    | جزئیاتی در اسناد نیست (ع-۱۱)        |
| جزئیاتِ تازه‌ی «حساب‌های تسهیم»                   | OPEN                            | صفحه‌ی پیشین دست نخورد                                                                    | سند: «بعداً می‌گویم» (ع-۶)          |
| Mixed-Use                                         | INTENTIONALLY NOT BUILT         | [COMPLEX_TYPES.md](COMPLEX_TYPES.md)                                                      | تصمیمِ کارفرما (ع-۴)                |
| درگاهِ واقعی، سرورِ آزمایشی، Safari و گوشیِ واقعی | BLOCKED BY EXTERNAL ENVIRONMENT | [NOT_VERIFIED.md](NOT_VERIFIED.md) بخش‌های ۱، ۳، ۱۰ و ۱۳                                  | —                                   |

## ۳. چه عوض شد

### فایل‌ها

پایه‌ی مقایسه `090d595` (پیش از فاز ۰) است. فهرستِ کامل و دقیق از خودِ مخزن:

```
git diff --name-status 090d595..HEAD
```

| بخش                   | تازه | تغییرکرده | حذف‌شده |
| --------------------- | ---- | --------- | ------- |
| سرور (`app`)          | ۱۳۵  | ۱۴۵       | ۷۷      |
| پایگاه‌داده           | ۱۵   | ۶         | ۰       |
| مسیرها                | ۰    | ۳         | ۰       |
| رابط (`resources/js`) | ۹۷   | ۶۹        | ۵۴      |
| محتوا                 | ۰    | ۱۴        | ۰       |
| آزمون‌ها              | ۴۹   | ۱۲۴       | ۱۱      |
| مستندات               | ۳    | ۱۹        | ۰       |
| بقیه                  | ۴    | ۱۹        | ۲       |

### مهاجرت‌ها (۱۵)

| مهاجرت                                                           | کار                                                |
| ---------------------------------------------------------------- | -------------------------------------------------- |
| `2026_12_22_000001_drop_legacy_entitlements_from_subscriptions`  | برداشتنِ دسترسیِ پیشینه                            |
| `2026_12_22_000002_add_purchase_terms`                           | شرایطِ هر خرید: واحد، مبلغِ اصلی، درصد             |
| `2026_12_22_000003_narrow_sub_manager_permissions`               | هفت مجوزِ مدیرِ فرعی                               |
| `2026_12_23_000001_add_unit_pricing_to_plans`                    | قیمتِ هر واحد و شش پلن                             |
| `2026_12_23_000002_create_subscription_reminders`                | یادآورِ تمدید                                      |
| `2026_12_23_000003_add_covered_periods_to_subscriptions`         | دوره‌های زیرِ پوششِ افزایشِ واحد                   |
| `2026_12_24_000001_create_email_login_tables`                    | ورود با ایمیل                                      |
| `2026_12_24_000002_create_information_and_preferences_tables`    | فرم‌های مجتمع و واحد، تنظیماتِ داشبورد             |
| `2026_12_25_000001_add_direct_link_and_private_contacts`         | لینکِ مستقیم و مخاطبِ شخصی                         |
| `2026_12_26_000001_equal_primary_managers_and_unit_sub_managers` | مدیرانِ اصلیِ هم‌رده؛ مدیرِ فرعی روی داشبوردِ واحد |
| `2026_12_27_000001_create_bill_batches`                          | صدورِ قبض و سهمِ واحدها                            |
| `2026_12_28_000001_create_commercial_finance`                    | اجاره‌بها، هزینه و درآمد                           |
| `2026_12_29_000001_create_general_operations`                    | آیین‌نامه، شکایت، مشاعات، نگهبانی                  |
| `2026_12_30_000001_create_contracts_and_ad_spaces`               | قرارداد، پوشه و فضای تبلیغاتی                      |
| `2026_12_31_000001_create_term_discounts_table`                  | تخفیفِ مدت‌ها                                      |

### API ها

سطحِ عمومی از ۳۸۸ عملیات به ۴۲۶ رسید: ۱۲۸ تازه، ۹۰ برداشته. منبعِ دقیق `public/openapi.json` و جدولِ مجوزها
[ENDPOINT_AUTHZ_INVENTORY.md](ENDPOINT_AUTHZ_INVENTORY.md).

| حوزه            | مسیرهای تازه (شمار)                                                                                                                                  |
| --------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------- |
| اشتراک و سکو    | `subscription` (۴)، `system/pricing` (۲)، `system/purchases` (۲)، `system/complexes` (۱)                                                             |
| ورود و حساب     | `login` (۱)، `profile` (۲)، `dashboard` (۲)، `my-unit` (۲)                                                                                           |
| دعوت و عضویت    | `invite-link` (۴)، `join-link` (۱)، `sent-invitations` (۲)، `residents` (۱)، `managers` (۵)، `audience` (۱)                                          |
| مالی            | `bill-batches` (۸)، `bill-files` (۲)، `payments` (۱)، `my-payments` (۲)، `reports` (۱)، `my-reports` (۱)، `rents` (۷)، `ledger` (۵)، `my-ledger` (۵) |
| عملیات          | `rules` (۹)، `services` (۱)، `guards` (۵)، `incidents` (۷)، `complaints` (۹)، `amenities` (۱۲)                                                       |
| تجاری           | `contracts` (۱۱)، `ad-spaces` (۱۲)                                                                                                                   |
| **برداشته‌شده** | قوانینِ شارژ، تخفیف، صندوق، خوش‌حساب‌ها، «درخواست‌ها»، صورت‌جلسات، انتقالِ مدیریت، مرکزِ گزارشِ قدیم، بازیابیِ دستیِ حساب، ساخت و حذفِ پلن           |

جدول‌ها و داده‌ی قابلیت‌های برداشته‌شده پاک نشده‌اند.

## ۴. امنیت

### سناریوهای بندِ ۷۰ — هرکدام با حمله‌ی واقعی در آزمون

| سناریو                                     | شاهد                                                                                                                                                                                     |
| ------------------------------------------ | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| کاربرِ مجتمعِ الف به مجتمعِ ب              | `BolaSweepTest::test_no_attacker_reaches_another_tenants_or_accounts_resources` (همه‌ی مسیرهای پارامتردار)، `TenantIsolationTest`                                                        |
| مستأجر به اطلاعاتِ خصوصیِ مالکِ دیگر       | `AuthorizationAttackTest::test_a_resident_cannot_reach_another_residents_record`، `CommunityContactsTest::test_the_manager_sees_every_unit_in_order_and_a_unit_sees_only_its_other_side` |
| مدیرِ فرعی به قابلیتِ غیرمجاز              | `PrimaryManagerTest::test_a_sub_manager_never_reaches_money_settings_or_managers_even_with_every_permission`                                                                             |
| کاربرِ حذف‌شده                             | `MembershipLifecycleTest::test_a_removed_resident_loses_access_to_the_complex`                                                                                                           |
| تغییرِ شناسه‌ی درخواست                     | `CrossTenantReferenceTest`، `BolaSweepTest`                                                                                                                                              |
| تغییرِ مبلغِ سفارش                         | `CheckoutIntentTest::test_starting_creates_only_an_intent_with_the_server_amount`، `AdversarialFinanceTest::test_a_client_supplied_amount_cannot_change_what_is_owed`                    |
| تراکنشِ تکراری                             | `CheckoutConcurrencyTest`، `GatewayForgeryTest::test_one_bank_transaction_never_pays_two_bills`                                                                                          |
| دعوتِ بیش از ظرفیت                         | `InvitationsAndResidentsTest::test_waiting_invitations_hold_a_seat_and_resending_does_not_take_another`                                                                                  |
| بیش از دو عضو برای یک واحد                 | `InvitationsAndResidentsTest::test_nobody_enters_past_two_people_per_unit_by_any_road_until_someone_leaves`                                                                              |
| واحدِ بیشتر از ظرفیت                       | `UnitDeclarationTest::test_units_are_never_created_beyond_the_purchased_capacity`                                                                                                        |
| تغییرِ شناسه‌ی فایل و دانلودِ فایلِ دیگران | `ContractsTest::test_each_shelf_is_closed_to_everyone_else`، `BillIssueTest::test_bill_images_are_private_to_the_manager_and_the_billed_people`، `MessengerFilesTest`                    |
| دستکاریِ وضعیتِ پرداخت                     | `PaymentStateMachineTest`، `GatewayForgeryTest`، `CheckoutIntentTest::test_client_supplied_success_parameters_are_ignored`                                                               |
| رزروِ هم‌زمان                              | `AmenityConcurrencyTest` (شش پردازه، ظرفیتِ دو)، `AmenityBookingTest::test_the_database_itself_refuses_a_second_row_for_one_seat`                                                        |
| پیام یا اعلانِ غیرمجاز                     | `MessengerAudienceTest::test_a_resident_cannot_broadcast_by_forging_the_request`، `CommunityIsolationTest`                                                                               |

### یافته‌های این مرحله، همه بسته

| یافته                                                                                                                                          | رفع                                                                                                                                                    |
| ---------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------ |
| PDF و Excel ِ خصوصیِ بیرون از `/api` (صورت‌حسابِ واحد، پرونده) در کشِ مرورگر و service worker می‌ماند و پس از خروج روی دستگاهِ مشترک باز می‌شد | `no-store` برای هر مسیرِ واردشده؛ service worker فایلِ خصوصی را نگه نمی‌دارد و نسخه‌ی تازه کشِ پیشین را پاک می‌کند (`CachePolicyTest`، `offline.spec`) |
| خبرِ خروج گاهی به تبِ دیگرِ همان مرورگر نمی‌رسید و داده روی صفحه می‌ماند                                                                       | خبر پیش از ترکِ صفحه و پاک‌سازیِ کش فرستاده می‌شود (`logoutCacheCleanup.test`)                                                                         |
| پرداختِ افزایشِ واحد می‌توانست دوره‌ای را بپوشاند که برایش حساب نشده بود                                                                       | شناسه‌ی دوره‌های حساب‌شده روی خودِ خرید (`SubscriptionSettingsTest`)                                                                                   |
| هشدارهای تازه‌ی وابستگی‌ها (axios، react-router، vite و دیگران)                                                                                | به‌روزرسانی؛ کارِ «امنیت» ِ CI                                                                                                                         |

## ۵. آزمون‌ها و نتیجه‌ی واقعی

| اجرا                                      | نتیجه                                                                                                                                                     |
| ----------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------- |
| PHPUnit، کامل، محلی                       | ۳۳۸۵ آزمون، بی شکست                                                                                                                                       |
| PHPStan، Pint، ESLint، TypeScript         | بی خطا                                                                                                                                                    |
| Vitest، کامل                              | ۱۱۲۹ آزمون، بی شکست                                                                                                                                       |
| سرتاسریِ Chromium، محلی، پنج بخشِ هم‌زمان | ۱۳۳ گذشته، ۶ ردشده‌ی عمدی، ۱ شکست: `community-journey.spec` زیرِ بارِ پنج سرورِ هم‌زمان از ۵ ثانیه گذشت و تنها، دو بارِ پیاپی، گذشت                       |
| CI ِ گیت‌هاب، `0d20194` (run 51419112080) | هر سیزده کار سبز: بک‌اند، فرانت، MySQL، امنیت، بیلد و هشت بخشِ سرتاسری در Chromium، Firefox و WebKit — ۴۵۹ گذشته، ۳۶ ردشده‌ی عمدی، بی شکست و بی ناپایداری |

### شکست‌های این فاز و علتشان

- آزمونِ سرتاسریِ «ورود با ایمیل» (Chromium، CI ِ `91923e7`) و `platform-panel.spec` (WebKit، CI ِ `2c48bbd`): هر دو خطای خودِ آزمون که پیش از رسیدنِ
  پاسخِ سرور صفحه را ترک می‌کرد؛ حالا منتظرِ همان پاسخ می‌مانند.
- `managers.spec` و `calendar.spec` (WebKit، CI ِ `2c48bbd`): رقابتِ دو ناوبری، و سقفِ ۳۰ ثانیه‌ای که برای سه تعویضِ مجتمع کم بود.
- `contracts-journey.spec` (WebKit، همان اجرا): **ایرادِ واقعیِ رابط** — کارتِ «نصب اپ» روی دکمه‌های ته‌ی صفحه می‌نشست و هیچ
  اسکرولی بیرونشان نمی‌آورد. حالا ته‌ی صفحه جای کارت را دارد؛ `install-prompt.spec` در ۳۲۰ پیکسل می‌سنجد و بی این اصلاح قرمز است.
- `security-journey.spec` (Chromium، CI ِ `99f7e5a`): **ایرادِ واقعی** — خبرِ خروج پشتِ پاک‌سازیِ کش می‌ماند و اگر صفحه زودتر می‌رفت،
  تبِ دیگر داده‌ی حسابِ خارج‌شده را نشان می‌داد. حالا پیش از هر چیز فرستاده می‌شود (`logoutCacheCleanup.test`).
- نیمه‌ی اولِ WebKit در همان اجرا به سقفِ ۳۰ دقیقه خورد؛ حالا WebKit چهار بخش و Chromium و Firefox دو بخش دارند.
- «لاگ فعالیت» ِ سوپر ادمین در موبایل از لبه بیرون می‌زد: خرابیِ واقعی که `dashboard-sizes.spec` پیدا کرد و اصلاح شد.
- نسخه‌ی اولِ همان آزمون سرریز را نمی‌دید (پوسته‌ی داشبورد محتوای پهن را می‌بُرد). با خراب‌کردنِ عمدیِ یک صفحه معلوم شد و سنجه عوض شد.

### مرورگر و دستگاه

| محیط                                       | وضعیت                                                   |
| ------------------------------------------ | ------------------------------------------------------- |
| Chromium                                   | خودکار، محلی و CI                                       |
| Firefox، WebKit                            | خودکار، فقط CI                                          |
| نمایه‌ی Pixel، iPhone و iPad               | **شبیه‌سازی** در Playwright؛ آزمونِ دستگاهِ واقعی نیست  |
| Safari ِ واقعی، Chrome Android، Safari iOS | BLOCKED BY EXTERNAL ENVIRONMENT — دستگاهی در دسترس نبود |

## ۶. PWA و آفلاین

مانیفست، آیکون، نصب، صفحه‌ی آفلاین و اعلامِ نسخه‌ی تازه در `PwaTest`؛ سیاستِ کش در `serviceWorkerPolicy.test`. در مرورگرِ واقعی
(`offline.spec`): پس از گشت در داشبورد و گرفتنِ PDF هیچ پاسخ یا فایلِ خصوصی در کش نیست؛ انتشارِ اطلاعیه در قطعی موفق نشان داده
نمی‌شود و متن در فرم می‌ماند؛ پس از وصل‌شدن چیزی خودبه‌خود فرستاده نمی‌شود، چون صفی وجود ندارد ([OFFLINE.md](OFFLINE.md)).

## ۷. ریسپانسیو

همه‌ی صفحه‌های منوی پنج داشبورد در ۳۲۰، ۴۳۰، ۷۶۸، ۱۲۸۰، ۱۵۳۶ و ۲۵۶۰ پیکسل (`dashboard-sizes.spec`): هیچ عنصری از لبه بیرون
نمی‌زند مگر درونِ قابی که خودش اسکرول می‌شود. مسیرها از منوی واقعی خوانده می‌شوند، پس صفحه‌ی تازه خودبه‌خود سنجیده می‌شود. مودال‌ها
و صفحه‌های جزئیات در این گشت باز نمی‌شوند.

## ۸. چهار داشبورد، سوپر ادمین، خرید و پرداخت

- **ارتباطِ مدیر و واحد:** جدولِ بخشِ ۴ ِ [DASHBOARDS.md](DASHBOARDS.md)؛ سفرهای `bills-journey.spec`، `community-journey.spec`،
  `commercial-finance-journey.spec` و `contracts-journey.spec` هر دو طرف را با دو حسابِ هم‌زمان می‌سنجند.
- **سوپر ادمین:** قیمتِ تازه به خریدار می‌رسد و خریدش در «خریدها» جمع می‌شود (`platform-panel.spec`).
- **خرید، تمدید و تغییرِ پلن:** بخشِ ۵ ِ [DASHBOARDS.md](DASHBOARDS.md)؛ با درگاهِ آزمایشی.
- **پرداخت و تاریخچه:** پرداخت و بازپرداخت مسیرِ حذف ندارند (`BillPaymentTest::test_no_one_can_erase_a_payment`،
  `RefundLedgerTest::test_a_refund_can_never_be_deleted`، `PricingAndPurchasesTest::test_no_route_deletes_or_edits_a_purchase`).

## ۹. آنچه مانده

| مورد                                                    | با چه کسی                                                     |
| ------------------------------------------------------- | ------------------------------------------------------------- |
| مشخصاتِ فرستنده‌ی ایمیل (ع-۱۲)                          | کارفرما؛ تا آن موقع «ورود با ایمیل» در محیطِ اصلی بسته است    |
| جزئیاتِ «اطلاعات بانکی»، «حساب‌های تسهیم» و پیامکِ واحد | کارفرما                                                       |
| درگاهِ واقعی، سرورِ آزمایشی، Safari و گوشیِ واقعی       | محیطِ بیرونی                                                  |
| تصویرهای بلاگ                                           | ظاهرِ پیش از مرحلهٔ ۱۶ را نشان می‌دهند؛ متن‌ها به‌روز شده‌اند |
| مقاله‌هایی که از قبل در پایگاه‌داده‌اند                 | فقط با `php artisan blog:import --force` متنِ تازه می‌گیرند   |
