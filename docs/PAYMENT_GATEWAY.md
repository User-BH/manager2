# درگاهِ پرداختِ سامان (SEP) و تسهیمِ وجوه

تصمیمِ کارفرما (۲۰۲۶-۱۰-۳۱):

- **خرید و تمدیدِ پلن** با درگاهِ سکو، پول **مستقیم به حسابِ ساکنا** (`SUBSCRIPTION_GATEWAY=saman`، بی تسهیم).
- **قبض و شارژِ واحدها** با درگاهِ سامان از **ترمینالِ سکو** و **تسهیم**: سامان کلِ مبلغ را مستقیم به **شبای تأییدشده‌ی
  مدیرِ مجتمع** می‌ریزد. ساکنا پولِ ساکنان را نگه نمی‌دارد.
- پرداختِ اینترنتیِ قبض فقط برای پلنِ **حرفه‌ای** و **پیشرفته**، و فقط پس از تأییدِ حسابِ بانکیِ مدیر. تا آن زمان
  ساکنان کارت‌به‌کارت می‌کنند و رسید را بارگذاری می‌کنند (یا از پیام‌رسان می‌فرستند) و مدیر دستی تأیید می‌کند.
- مدیرِ مجتمع دیگر ترمینالِ بانکیِ خودش (ملت/سامان) را وارد نمی‌کند؛ اعتبارنامه‌های قدیمی در migration ِ
  `2026_10_31_000001` پاک شدند.
- کیف پول برای همه‌ی کاربران برداشته شد (۲۰۲۶-۱۱-۰۱، [STAGE14_ROADMAP.md](STAGE14_ROADMAP.md) ۱۴/۲-پ۶). بازپرداختِ معوق جایگزینِ کیف است: مازادِ پرداخت و کاهشِ قبضِ پرداخت‌شده طلبِ پرداخت‌کننده ثبت می‌شود، مدیر دستی به کارتش برمی‌گرداند و «بازپرداخت شد» را با مرجع می‌زند (`RefundLedgerTest`)؛ مانده‌ی کیف‌های موجود هنگامِ مهاجرت به همین طلب تبدیل شد و دفترِ کیف فقط سابقه‌ی خواندنی است.

منبع: بسته‌ی `IPG_Doc.zip` ِ کارفرما — «راهنمای استفاده از درگاه پرداخت اینترنتی» نگارشِ **۳.۶** (دی ۱۴۰۴)، «تراکنشِ
تسویه به چند حساب» (MultiSettle)، «خریدِ دولتی با شناسه» (Government)، «neo-pg»، و مجموعه‌ی Postman.

## کال‌بکِ یکتا (۲۰۲۶-۱۲-۳۱)

همه‌ی خریدها — قبض و شارژ، جای تبلیغ، تمدید و افزایشِ واحد، مجتمعِ تازه — با **یک** نشانی از بانک برمی‌گردند:

```
https://sakena.ir/payment/callback
```

همین نزدِ درگاه ثبت می‌شود و روی Production از `APP_URL` ساخته می‌شود، نه از دامنه‌ی درخواست (`GatewayReturns::url`). نوعِ خرید
در `ResNum` است: `B` قبض، `A` تبلیغ، `S` تمدید/افزایشِ واحد، `C` مجتمعِ تازه؛ سپس شماره، زمان و امضا
(`B42-mjv0k3x9-…`). پس قبضِ ۴۲ و اشتراکِ ۴۲ حتی روی یک ترمینال به هم نمی‌چسبند، و شماره‌ی ساختگی هیچ سفارشی را پیدا
نمی‌کند (`GatewayReturnTest`، `GatewayForgeryTest`). زرین‌پال با `Authority`، ملت با `RefId` و سندباکس با `ref` پیدا می‌شوند.

سامان با POST ِ بین‌سایتی برمی‌گردد و کوکیِ `SameSite=Lax` در آن نمی‌آید؛ پاسخِ این نشانی به مهمان هیچ کوکی‌ای نمی‌گذارد تا
نشستِ واردشده‌ی کاربر عوض نشود (`GuestReadsKeepTheSession`).

### آنچه باید نزدِ سامان انجام شود

1. نشانیِ بازگشتِ بالا و دامنه‌ی `sakena.ir`.
2. IP ِ واقعیِ **سرور** (نه ابر آروان) در مشخصاتِ پذیرنده — توکن و تأیید هر دو آن را می‌سنجند (کدهای ۸ و -۱۰۶).
3. «تسویه به چند حساب» برای ترمینالِ قبض، و اینکه ترمینالِ خریدِ پلن جداست یا همان؛ اگر همان است، تراکنشِ بی
   `SettlementIbanInfo` باید به حسابِ ساکنا تسویه شود.
4. neo-pg (بلوپی) اختیاری است؛ کد نشانیِ `X-IPG-Url` را خودش می‌خواند.

## جریان

```
ساکن «پرداخت آنلاین» ── POST /pay/{bill}/online
  └─ Payment (pending، شبای مقصد روی خودِ پرداخت) ── توکن: POST sep.shaparak.ir/onlinepg/onlinepg
       {action: token, TerminalId: ترمینالِ سکو, Amount: ریال, ResNum: «B{payment}-{زمان}-{امضا}», RedirectUrl, CellNumber,
        SettlementIbanInfo: [{IBAN: شبای مدیر, Amount: کلِ مبلغ, PurchaseId: ۳۰ صفر}]}
  └─ فرمِ POST ِ مرورگر با Token ← صفحه‌ی پرداختِ سامان (یا نشانیِ X-IPG-Url ِ neo-pg)
  └─ بازگشت: GET|POST /payment/callback  (State, Status, RefNum, ResNum, TerminalId, …)
       └─ سنجشِ بازگشت ← ذخیره‌ی RefNum ← VerifyTransaction ← سنجشِ کاملِ پاسخ ← تسویه‌ی خودکارِ قبض
```

## قاعده‌ها و جای اجرا

| قاعده (بندِ مستند)                                                                                                                                                     | کد                                                            | آزمون                                                                                         |
| ---------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------- | --------------------------------------------------------------------------------------------- |
| درگاه فقط با پلنِ حرفه‌ای/پیشرفته (یا اشتراکِ قدیمیِ دارای درگاهِ واقعی تا پایانِ دوره، د-۱)، حسابِ تأییدشده و ترمینالِ سکو                                            | `GatewayManager::splitBlocker`، `PlanGate::allowsOnlineBills` | `SamanSplitGatewayTest::test_online_bill_payment_needs_…`، `test_the_gateway_stays_closed_…`  |
| توکن فقط از سرور، `TerminalId`/`Amount` ِ عدد صحیحِ ریالی، `ResNum` یکتا برای هر درخواست (بندِ ۱)                                                                      | `SamanGateway::request`                                       | `test_the_token_request_routes_the_whole_amount_…`                                            |
| `SettlementIbanInfo`: حداکثر ۹ ردیف، جمع = مبلغ، `PurchaseId` ِ ۳۰ صفر برای غیرِ دولتی (MultiSettle)                                                                   | `SamanGateway::settlementInfo`                                | `test_the_settlement_rows_always_sum_…`                                                       |
| خطای ۲۱ (محدودیت‌های مدلِ چندحسابی): پیامِ روشن، پرداخت ناموفق                                                                                                         | `SamanGateway::request`                                       | `test_a_refused_split_is_explained_…`                                                         |
| هدایت با فرمِ POST به `OnlinePG/OnlinePG`؛ neo-pg: نشانیِ `X-IPG-Url` فقط اگر https و روی `sep.ir`/`shaparak.ir`؛ CSP همان مبدأ را می‌پذیرد                            | `SamanGateway::paymentPage`، `SecurityHeaders`                | `GatewayFormActionTest`                                                                       |
| بازگشت: فقط `State=OK` و `Status=2`؛ `RefNum` ِ تهی، `ResNum` یا ترمینالِ دیگر ← ناموفق بی پرسیدن از بانک (بندهای ۵ و ۷)                                               | `SamanGateway::verify`                                        | `test_a_failed_or_foreign_return_…`، `GatewayForgeryTest`                                     |
| `RefNum` پیش از تأیید ذخیره می‌شود؛ یک `RefNum` فقط یک پرداخت را تسویه می‌کند (نکته‌ی الف)                                                                             | `GatewayOrder::rememberGatewayReceipt`، `TrackingCodes`       | `test_a_verified_split_payment_…`، `GatewayForgeryTest::test_one_bank_transaction_…`          |
| پاسخِ تأیید: کدِ ۰/۲ و `Success`؛ مبلغ، ترمینال و `RefNum` ِ پاسخ با سفارش (نکته‌ی د)                                                                                  | `SamanGateway::confirm`، `mismatch`                           | `GatewayForgeryTest`                                                                          |
| مبلغِ ناهمخوان ← `ReverseTransaction` (بندِ ۷-B)؛ اگر اصلاحیه نشد، نامعلوم برای بررسیِ دستی                                                                            | `SamanGateway::reverse`                                       | `test_a_mismatched_amount_is_reversed_…`، `test_saman_does_not_settle_…`                      |
| کدهای -۲/-۶/۵ ← قطعاً بی‌پول؛ -۱۰۴/-۱۰۵/-۱۰۶، پاسخِ خراب یا قطعی ← **نامعلوم** (نه ناموفق)                                                                             | `SamanGateway::confirm`، `call`                               | `ChaosTest`                                                                                   |
| پاسخِ تأیید نرسید ← تا ۳۰ دقیقه دوباره بپرس (بندِ ۶ ِ آدرس‌ها): `payments:reconcile` با `RefNum` ِ نگه‌داشته؛ بی `RefNum` پس از ۳۵ دقیقه ناموفق (سامان خودش برگردانده) | `SamanGateway::reverify`، `ReconcilePayments`                 | `test_reconcile_settles_…`، `test_reconcile_waits_for_the_banks_auto_reverse_…`               |
| حسابِ معلق‌شده میانِ رفتن و بازگشت: پولِ کسرشده باز هم تأیید و ثبت می‌شود                                                                                              | `GatewayManager::forPayment`                                  | `test_a_payment_in_flight_survives_a_suspended_account`                                       |
| شبا: قالب و رقمِ کنترلِ ISO 13616؛ تغییرِ شبا یا صاحبِ حساب ← دوباره «در انتظار»؛ ممیزی فقط با شبای پوشیده                                                             | `Iban`، `SettlementAccounts`                                  | `test_iban_validation_…`، `test_the_manager_submits_…`، `test_the_super_admin_review_cycle_…` |
| ثبتِ شبا تأییدِ دوباره می‌خواهد؛ فقط مدیرِ همان مجتمع؛ بررسی فقط سوپر ادمین (تأیید/رد با دلیل/تعلیق با دلیل)                                                           | `SettlementAccountController` (دو کنترلر)                     | `test_only_the_complex_manager_can_touch_the_account`، `BolaSweepTest`                        |
| شبای مقصدِ هر پرداخت روی خودِ پرداخت؛ تغییرِ بعدی تاریخچه را بازنویسی نمی‌کند (سندِ مدیر ۵.۴)                                                                          | `payments.settlement_iban`                                    | `test_the_token_request_routes_the_whole_amount_…`                                            |
| کارتِ کارت‌به‌کارت با ذخیره‌ی تنظیمات پاک نمی‌شود                                                                                                                      | `SettingController`                                           | `test_saving_settings_never_wipes_the_card_details`                                           |

## راه‌اندازیِ Production

1. ترمینالِ سامانِ ساکنا با قابلیتِ **«تسویه به چند حساب»** (از واحدِ کسب‌وکارِ نوینِ سامان).
2. **IP ِ سرور** در مشخصاتِ پذیرنده نزدِ سامان (بی آن توکن و تأیید رد می‌شوند: -۱۰۶).
3. در `.env` ِ سرورِ اصلی: `SEP_SPLIT_TERMINAL_ID=<شماره‌ی ترمینال>`؛ برای خریدِ پلن: `SUBSCRIPTION_GATEWAY=saman` و
   `SUBSCRIPTION_GATEWAY_TERMINAL=<ترمینالِ حسابِ ساکنا>` (اگر همان ترمینال است، همان عدد).
4. `php artisan config:cache` پس از تغییرِ `.env`. زمان‌بندِ `payments:reconcile` (هر ۱۰ دقیقه) از قبل فعال است.
5. مدیر شبا را در «تنظیمات مجتمع ← حسابِ بانکی برای پرداختِ اینترنتی» ثبت می‌کند؛ یکی از دو مدیرِ کل پس از بررسی در
   «مدیریت ← حساب‌های تسهیم» تأیید می‌کند.

## هنوز باز (اعلامِ کارفرما)

- سرویس‌دهنده‌ی **استعلام** (کدِ ملی↔موبایل و موبایل↔شبا)، **سندِ امضاشده**، امضای ثبت‌شده‌ی ساکنا، ارسال به نهادِ
  تسهیم و کدِ پیامکیِ تأییدِ نهاییِ مدیر. تا آن زمان «تأیید» یعنی سوپر ادمین این مراحل را بیرون از سامانه دیده است.
- **کارمزدِ ساکنا** از هر پرداخت (ردیفِ دومِ `SettlementIbanInfo`) و پارامترِ `Wage`.

## وضعیت

- **CODE READY:** همه‌ی ردیف‌های جدولِ بالا با آزمونِ رفتاری؛ درگاهِ واقعی در آزمون‌ها با `Http::fake` شبیه‌سازی شده.
- **ENVIRONMENT VERIFIED — نه:** هیچ تراکنشی روی ترمینالِ واقعیِ سامان انجام نشده؛ پذیرشِ `SettlementIbanInfo`، رفتارِ
  واقعیِ بازگشت (فیلدها و قالبِ `Status`)، و تسویه به شبای مدیر فقط با ترمینالِ واقعی سنجیدنی است. وضعیت:
  IMPLEMENTATION READY — ENVIRONMENT VERIFICATION REQUIRED.
