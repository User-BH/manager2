<?php

namespace App\Enums;

/**
 * کاتالوگِ canonical ِ قابلیت‌های پلن (مرحلهٔ ۱۴/۱؛ سندِ داشبوردِ ثبت‌نامِ اولیه ۷.۱ تا ۷.۵).
 *
 * هر قابلیت یک کلیدِ ثابت و یک سطح دارد و سیاست سلسله‌مراتبی است: پایه ⊂ حرفه‌ای ⊂ پیشرفته. دسترسی از همین کلید و
 * سطحِ اشتراکِ فعالِ **همان مجتمع** حساب می‌شود (`Entitlements`)، نه از نامِ پلن، نه از شرطِ پراکنده در رابط و نه از
 * عددی که کلاینت بفرستد.
 *
 * قابلیتِ «ساخته‌نشده» (`phase()` ≠ null) در کاتالوگ هست تا کلیدش از امروز ثابت بماند، ولی روی کارتِ پلن «فعال» نشان
 * داده نمی‌شود (۷.۱: «نمایشِ قابلیت نباید ادعا کند فعال است در حالی که ساخته نشده»). هر فاز که بسازدش، همان کلید را
 * سمتِ سرور اعمال می‌کند.
 */
enum Feature: string
{
    /* ── پایه ─────────────────────────────────────────────────────────────── */
    case Residents = 'residents';
    case Bills = 'bills';
    case Expenses = 'expenses';
    case PaymentReview = 'payment_review';
    case Announcements = 'announcements';
    case Messenger = 'messenger';
    case Polls = 'polls';
    case ServiceRequests = 'service_requests';
    case PhoneBook = 'phone_book';
    case PeriodicServices = 'periodic_services';
    case Guard = 'guard';
    case Incidents = 'incidents';
    case Calculator = 'calculator';

    /* ── حرفه‌ای ──────────────────────────────────────────────────────────── */
    case CalendarReminders = 'calendar_reminders';
    case ManagerAccounts = 'manager_accounts';
    case Incomes = 'incomes';
    case OnlineBillPayment = 'online_bill_payment';
    case BuildingFund = 'building_fund';
    case PdfReports = 'pdf_reports';

    /* ── پیشرفته ──────────────────────────────────────────────────────────── */
    case AiAssistant = 'ai_assistant';
    case ExcelReports = 'excel_reports';
    case MeetingMinutes = 'meeting_minutes';
    case Contracts = 'contracts';

    public function tier(): PlanTier
    {
        return match ($this) {
            self::CalendarReminders, self::ManagerAccounts, self::Incomes, self::OnlineBillPayment,
            self::BuildingFund, self::PdfReports => PlanTier::Professional,
            self::AiAssistant, self::ExcelReports, self::MeetingMinutes, self::Contracts => PlanTier::Advanced,
            default => PlanTier::Basic,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Residents => 'مدیریتِ اطلاعاتِ ساکنان',
            self::Bills => 'ثبتِ قبض و شارژ',
            self::Expenses => 'ثبت و مشاهده‌ی هزینه‌ها',
            self::PaymentReview => 'بررسی و پیگیریِ پرداخت‌ها',
            self::Announcements => 'ارسالِ اطلاعیه',
            self::Messenger => 'پیام‌رسان',
            self::Polls => 'نظرسنجی',
            self::ServiceRequests => 'درخواست‌ها و پیگیری',
            self::PhoneBook => 'دفترچه‌ی تلفنِ مجتمع',
            self::PeriodicServices => 'مدیریتِ سرویس‌های دوره‌ای',
            self::Guard => 'مدیریتِ نگهبانی',
            self::Incidents => 'ثبتِ خسارات و حوادث',
            self::Calculator => 'ماشین‌حسابِ مهندسی',
            self::CalendarReminders => 'تقویمِ مدیریتی و یادآورها',
            self::ManagerAccounts => 'مدیرانِ فرعیِ مجتمع',
            self::Incomes => 'ثبت و مدیریتِ درآمدها',
            self::OnlineBillPayment => 'پرداختِ اینترنتیِ قبض برای ساکنان',
            self::BuildingFund => 'صندوقِ ساختمان',
            self::PdfReports => 'گزارش‌گیری در قالبِ PDF',
            self::AiAssistant => 'دستیارِ هوشمند',
            self::ExcelReports => 'گزارش‌گیری در قالبِ Excel',
            self::MeetingMinutes => 'صورت‌جلسات',
            self::Contracts => 'قراردادها و اسناد',
        };
    }

    /** فازِ مرحلهٔ ۱۴ که این قابلیت را می‌سازد؛ null یعنی ساخته شده و سمتِ سرور اعمال می‌شود */
    public function phase(): ?string
    {
        return match ($this) {
            self::PhoneBook => '۱۴/۵',
            self::PeriodicServices, self::Guard, self::Incidents, self::Calculator => '۱۴/۶',
            self::MeetingMinutes, self::Contracts => '۱۴/۷',
            default => null,
        };
    }

    public function built(): bool
    {
        return $this->phase() === null;
    }

    /**
     * قابلیت‌هایی که پیش از ۱۴/۱ برای **همه** باز بودند و حالا به پلن بسته می‌شوند. اشتراکِ فعالِ لحظه‌ی مهاجرت تا
     * پایانِ دوره‌ی خریده‌شده‌اش همان دسترسی را نگه می‌دارد (تصمیمِ د-۱). دستیار، Excel و درگاه پیش از این هم دروازه
     * داشتند و قاعده‌ی قدیمِ خودشان را نگه می‌دارند (`Entitlements::legacyAllows`).
     */
    public function wasOpenToAll(): bool
    {
        // صندوق (مانده در داشبورد) و گزارشِ مالیِ PDF هم تا ۱۴/۳ برای همه باز بودند
        return in_array($this, [self::CalendarReminders, self::ManagerAccounts, self::Incomes, self::BuildingFund, self::PdfReports], true);
    }

    /** @return list<self> قابلیت‌های همین سطح (نه سطح‌های پایین‌تر) */
    public static function introducedIn(PlanTier $tier): array
    {
        return array_values(array_filter(self::cases(), fn (self $f) => $f->tier() === $tier));
    }
}
