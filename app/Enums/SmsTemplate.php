<?php

namespace App\Enums;

/**
 * الگوهای پیامکِ ساکنا (مرحلهٔ ۱۴؛ تصمیمِ د-۸ و پرسشِ ۱۰) — هر کدام یک «پترن» ِ جدا در پنلِ پیامک، دقیقاً مثلِ پیامکِ ورود.
 *
 * ─── چرا پترن ─────────────────────────────────────────────────────────────
 * پیامکِ پترنی از خطِ خدماتی، بی صفِ تأییدِ متن و بی فیلترِ تبلیغاتی، همان لحظه می‌رسد. متنِ ثابت یک بار در پنل
 * ثبت و تأیید می‌شود و هر ارسال فقط مقدارِ متغیرها را می‌فرستد. مدیرِ مجتمع متنِ آزاد ندارد (د-۸): فقط یکی از همین
 * الگوها را برمی‌گزیند و متغیرهایش را پر می‌کند.
 *
 * ─── راه‌اندازی در پنل ──────────────────────────────────────────────────────
 * سوپر ادمین برای هر الگو متنِ `body()` را عیناً در پنلِ پیامک (آی‌پی‌پنل) به‌عنوانِ پترن ثبت می‌کند — متغیرها با
 * `%نام%` — و پس از تأییدِ پنل، کدِ پترن را در «پنل پیامک ← الگوها» می‌نویسد. اگر نامِ متغیری را در پنل جورِ دیگری
 * گذاشته، همان‌جا نامِ پنل را کنارِ نامِ ما می‌نویسد؛ درست مثلِ «کد پترن» و «نام متغیر» ِ پیامکِ ورود.
 *
 * ─── بی پترن ────────────────────────────────────────────────────────────────
 * درایورِ بی پترن (کاوه‌نگار، ملی‌پیامک، لاگ) یا الگوی بی کدِ پترن همان متن را با متغیرهای پرشده، پیامکِ معمولی
 * می‌فرستد — همان رفتارِ کدِ ورود (`SendsOtpAsMessage`).
 *
 * `manager` = مدیر برای گروهی از ساکنان می‌فرستد (۱۴/۸)؛ `event` = سامانه با رخدادی خودکار می‌فرستد.
 */
enum SmsTemplate: string
{
    /* ── مدیر به ساکنان (د-۸) ─────────────────────────────────────────────── */
    case ChargeReminder = 'charge_reminder';
    case BillIssued = 'bill_issued';
    case OverdueNotice = 'overdue_notice';
    case Meeting = 'meeting';
    case Outage = 'outage';
    case Elevator = 'elevator';
    case Maintenance = 'maintenance';
    case Announcement = 'announcement';
    case Poll = 'poll';
    case UnitInformation = 'unit_information';

    /* ── رخدادِ سامانه ─────────────────────────────────────────────────────── */
    case PaymentConfirmed = 'payment_confirmed';
    case ReceiptRejected = 'receipt_rejected';
    case RefundPaid = 'refund_paid';
    case RequestStatus = 'request_status';
    case Welcome = 'welcome';
    case Invitation = 'invitation';
    case ExpensePending = 'expense_pending';
    case ManagerTransfer = 'manager_transfer';
    case SubscriptionExpiring = 'subscription_expiring';
    case SubscriptionRenewed = 'subscription_renewed';
    case NewDevice = 'new_device';

    /** بیشترین طولِ مقدارِ هر متغیر — پنل‌ها مقدارِ بلند را رد می‌کنند و متنِ آزادِ بلند همان چیزی است که د-۸ نمی‌خواهد */
    public const MAX_VALUE = 30;

    public function title(): string
    {
        return match ($this) {
            self::ChargeReminder => 'یادآوریِ بدهیِ شارژ',
            self::BillIssued => 'صدورِ قبضِ دوره',
            self::OverdueNotice => 'گذشتنِ مهلتِ پرداخت',
            self::Meeting => 'دعوت به جلسه',
            self::Outage => 'قطعیِ آب، برق یا گاز',
            self::Elevator => 'ازکارافتادنِ آسانسور',
            self::Maintenance => 'تعمیر، نظافت یا سرویسِ دوره‌ای',
            self::Announcement => 'اطلاعیه‌ی تازه',
            self::Poll => 'نظرسنجیِ باز',
            self::UnitInformation => 'تکمیلِ اطلاعاتِ واحد',
            self::PaymentConfirmed => 'تأییدِ پرداخت',
            self::ReceiptRejected => 'ردِ رسیدِ پرداخت',
            self::RefundPaid => 'بازپرداختِ مبلغ',
            self::RequestStatus => 'وضعیتِ درخواست',
            self::Welcome => 'خوش‌آمدِ عضوِ تازه',
            self::Invitation => 'دعوت به مجتمع',
            self::ExpensePending => 'هزینه‌ی منتظرِ تأیید (به مدیرِ اصلی)',
            self::ManagerTransfer => 'واگذاریِ مدیریتِ اصلی',
            self::SubscriptionExpiring => 'پایانِ نزدیکِ اشتراک (به مدیر)',
            self::SubscriptionRenewed => 'تمدیدِ اشتراک (به مدیر)',
            self::NewDevice => 'ورود از دستگاهِ تازه',
        };
    }

    public function kind(): string
    {
        return match ($this) {
            self::ChargeReminder, self::BillIssued, self::OverdueNotice, self::Meeting, self::Outage, self::Elevator,
            self::Maintenance, self::Announcement, self::Poll, self::UnitInformation => 'manager',
            default => 'event',
        };
    }

    /** متنِ پترن برای ثبت در پنل — متغیرها با `%نام%` (قالبِ آی‌پی‌پنل) */
    public function body(): string
    {
        return match ($this) {
            self::ChargeReminder => "ساکنا | %complex%\nواحد %unit%: بدهی %amount% تومان. لطفاً پرداخت کنید.",
            self::BillIssued => "ساکنا | %complex%\nقبض %period% واحد %unit% به مبلغ %amount% تومان صادر شد. مهلت پرداخت: %due%",
            self::OverdueNotice => "ساکنا | %complex%\nمهلت پرداخت قبض %period% واحد %unit% گذشته است. مانده: %amount% تومان.",
            self::Meeting => "ساکنا | %complex%\nجلسه %topic% روز %date% ساعت %time% در %place% برگزار می‌شود. حضور شما مهم است.",
            self::Outage => "ساکنا | %complex%\n%service% ساختمان روز %date% از ساعت %from% تا %to% قطع است.",
            self::Elevator => "ساکنا | %complex%\nآسانسور %place% تا %until% در دسترس نیست. از شکیبایی شما سپاسگزاریم.",
            self::Maintenance => "ساکنا | %complex%\n%work% روز %date% از ساعت %from% انجام می‌شود. لطفاً همکاری کنید.",
            self::Announcement => "ساکنا | %complex%\nاطلاعیه تازه: %title%\nمتن کامل در ساکنا.",
            self::Poll => "ساکنا | %complex%\nنظرسنجی «%title%» تا %date% باز است. در ساکنا رأی دهید.",
            self::UnitInformation => "ساکنا | %complex%\nلطفاً اطلاعات واحد %unit% را در ساکنا تکمیل کنید.",
            self::PaymentConfirmed => "ساکنا | %complex%\nپرداخت %amount% تومان برای واحد %unit% ثبت شد. سپاس از همراهی شما.",
            self::ReceiptRejected => "ساکنا | %complex%\nرسید پرداخت واحد %unit% تأیید نشد. دلیل: %reason%",
            self::RefundPaid => "ساکنا | %complex%\n%amount% تومان به حساب شما بازگردانده شد. شماره پیگیری: %ref%",
            self::RequestStatus => "ساکنا | %complex%\nدرخواست «%title%» شما: %status%",
            self::Welcome => "ساکنا | %complex%\n%name% عزیز، عضویت شما فعال شد. به ساکنا خوش آمدید.",
            self::Invitation => "ساکنا | %complex%\nبه مجتمع دعوت شده‌اید. برای پذیرش: %link%",
            self::ExpensePending => "ساکنا | %complex%\n%manager% هزینه %amount% تومانی ثبت کرد که منتظر تأیید شماست.",
            self::ManagerTransfer => "ساکنا | %complex%\n%from% می‌خواهد مدیریت اصلی را به شما بسپارد. برای تأیید وارد ساکنا شوید.",
            self::SubscriptionExpiring => "ساکنا | %complex%\nاشتراک ساکنا %days% روز دیگر (%date%) پایان می‌یابد. برای تمدید وارد ساکنا شوید.",
            self::SubscriptionRenewed => "ساکنا | %complex%\nاشتراک %plan% تا %date% فعال شد. سپاس از اعتماد شما.",
            self::NewDevice => "ساکنا\nورود تازه به حساب شما از %device%. اگر شما نبودید، نشست‌ها را در پروفایل ببندید.",
        };
    }

    /** @return array<string, string> نامِ متغیر ← توضیح (به ترتیبِ متن) */
    public function variables(): array
    {
        $labels = [
            'complex' => 'نامِ مجتمع', 'unit' => 'شماره‌ی واحد', 'amount' => 'مبلغ', 'period' => 'دوره',
            'due' => 'مهلتِ پرداخت', 'topic' => 'موضوعِ جلسه', 'date' => 'تاریخ', 'time' => 'ساعت', 'place' => 'محل',
            'service' => 'آب، برق یا گاز', 'from' => 'از ساعت / فرستنده', 'to' => 'تا ساعت', 'until' => 'تا زمانِ',
            'work' => 'کار', 'title' => 'عنوان', 'reason' => 'دلیل', 'ref' => 'شماره‌ی پیگیری', 'status' => 'وضعیت',
            'name' => 'نامِ عضو', 'link' => 'پیوند', 'manager' => 'نامِ مدیرِ فرعی', 'days' => 'روزِ مانده',
            'plan' => 'نامِ پلن', 'device' => 'دستگاه',
        ];
        preg_match_all('/%([a-z]+)%/', $this->body(), $found);

        return collect(array_unique($found[1]))->mapWithKeys(fn (string $v) => [$v => $labels[$v] ?? $v])->all();
    }

    /** متنِ پرشده — برای ارسالِ بی پترن و پیش‌نمایش @param array<string, string|int|float> $values */
    public function render(array $values): string
    {
        $text = $this->body();
        foreach ($this->variables() as $name => $_) {
            $text = str_replace('%'.$name.'%', self::clip((string) ($values[$name] ?? '')), $text);
        }

        return $text;
    }

    public static function clip(string $value): string
    {
        $value = trim(preg_replace('/\s+/u', ' ', $value) ?? '');

        return mb_strlen($value) > self::MAX_VALUE ? mb_substr($value, 0, self::MAX_VALUE - 1).'…' : $value;
    }
}
