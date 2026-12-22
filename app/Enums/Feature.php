<?php

namespace App\Enums;

/**
 * کاتالوگِ canonical ِ قابلیت‌های پلن — ماتریسِ مرحلهٔ ۱۶ (سندِ «اولیه» ِ ساختار؛ نقشه‌ی راه، فاز ۱).
 *
 * هر قابلیت برای **هر نوعِ مجتمع** سطحِ خودش را دارد (`tierFor`) و سیاست سلسله‌مراتبی است: پایه ⊂ حرفه‌ای ⊂ پیشرفته.
 * `null` یعنی این قابلیت اصلاً به آن نوع عرضه نمی‌شود — اجاره‌بها، هزینه‌ها، درآمدها، قراردادها و فضاهای تبلیغاتی فقط
 * مالِ تجاری‌اند. دسترسی از همین کلید، نوعِ مجتمع و سطحِ اشتراکِ فعالِ **همان مجتمع** حساب می‌شود (`Entitlements`)،
 * نه از نامِ پلن، نه از شرطِ پراکنده در رابط و نه از عددی که کلاینت بفرستد.
 *
 * ماتریس عیناً از متنِ کارت‌های سند است:
 *
 *   پایه      آیین‌نامه و مقررات، ساکنین (مالک و مستأجر)، دفترچه تلفن، [تجاری: اجاره‌بها]، قبوض و شارژ، بررسیِ پرداخت‌ها،
 *             مدیرانِ اصلی و فرعی، سرویس‌های دوره‌ای، نگهبانی، اطلاعیه، پیامک (۱ در ماه)، پیام‌رسان، نظرسنجی
 *   حرفه‌ای   درگاهِ پرداختِ اینترنتیِ قبض، گزارش‌گیریِ کاملِ مالی با نمودار و فایل، [تجاری: هزینه‌ها و درآمدها]،
 *             خسارات و حوادث، شکایات، پیامک (۳ در ماه)
 *   پیشرفته   [تجاری: قراردادها با پوشه‌بندی و فضاهای تبلیغاتی]، رزروِ مشاعات، تقویم و یادآور، هشدارِ خودکارِ روزهای
 *             سرویس و نگهبانی، پیامکِ نامحدود، دستیارِ هوش مصنوعی
 *
 * سهمیه‌ی پیامک عدد است، نه کلید (`PlanTier::smsReminderQuota`). ماشین‌حساب مالِ نوارِ بالاست که دست نمی‌خورد (ت-۱).
 *
 * **بازنشسته** (ت-۱: قوانینِ شارژ، صندوق، تخفیف، ساکنینِ خوش‌حساب، صورت‌جلسات و «درخواست‌ها» از منوها رفتند): کلیدِ
 * بازنشسته به هیچ نوعی عرضه نمی‌شود، پس مسیرهایی که با آن دروازه دارند همین حالا رد می‌شوند؛ کدش در فازی برداشته
 * می‌شود که جایگزینش را می‌سازد (صورت‌جلسه ← قراردادها، فاز ۱۱؛ درخواست‌ها ← شکایات، فاز ۱۰؛ صندوق ← مالی، فاز ۸).
 * داده هرگز پاک نمی‌شود.
 *
 * قابلیتِ «ساخته‌نشده» (`built()` نادرست) در کاتالوگ هست تا کلیدش از امروز ثابت بماند، ولی روی کارتِ پلن «فعال» نشان
 * داده نمی‌شود («نمایشِ قابلیت نباید ادعا کند فعال است در حالی که ساخته نشده»).
 */
enum Feature: string
{
    /* ── پایه ─────────────────────────────────────────────────────────────── */
    case Rules = 'rules';
    case Residents = 'residents';
    case PhoneBook = 'phone_book';
    case Rent = 'rent';
    case Bills = 'bills';
    case PaymentReview = 'payment_review';
    case Managers = 'managers';
    case PeriodicServices = 'periodic_services';
    case Guard = 'guard';
    case Announcements = 'announcements';
    case Messenger = 'messenger';
    case Polls = 'polls';

    /* ── حرفه‌ای ──────────────────────────────────────────────────────────── */
    case OnlineBillPayment = 'online_bill_payment';
    case Reports = 'reports';
    case Expenses = 'expenses';
    case Incomes = 'incomes';
    case Incidents = 'incidents';
    case Complaints = 'complaints';

    /* ── پیشرفته ──────────────────────────────────────────────────────────── */
    case Contracts = 'contracts';
    case AdSpaces = 'ad_spaces';
    case Amenities = 'amenities';
    case CalendarReminders = 'calendar_reminders';
    case AutomaticAlerts = 'automatic_alerts';
    case AiAssistant = 'ai_assistant';

    /* ── بازنشسته (ت-۱) ───────────────────────────────────────────────────── */
    case ServiceRequests = 'service_requests';
    case BuildingFund = 'building_fund';
    case MeetingMinutes = 'meeting_minutes';

    /** سطحِ این قابلیت برای این نوعِ مجتمع؛ `null` = به این نوع عرضه نمی‌شود */
    public function tierFor(ComplexType $type): ?PlanTier
    {
        if ($this->isRetired()) {
            return null;
        }

        $commercialOnly = in_array($this, [self::Rent, self::Expenses, self::Incomes, self::Contracts, self::AdSpaces], true);
        if ($commercialOnly && $type !== ComplexType::Commercial) {
            return null;
        }

        return match ($this) {
            self::OnlineBillPayment, self::Reports, self::Expenses, self::Incomes,
            self::Incidents, self::Complaints => PlanTier::Professional,
            self::Contracts, self::AdSpaces, self::Amenities, self::CalendarReminders,
            self::AutomaticAlerts, self::AiAssistant => PlanTier::Advanced,
            default => PlanTier::Basic,
        };
    }

    public function availableFor(ComplexType $type): bool
    {
        return $this->tierFor($type) !== null;
    }

    public function isRetired(): bool
    {
        return in_array($this, [self::ServiceRequests, self::BuildingFund, self::MeetingMinutes], true);
    }

    public function label(): string
    {
        return match ($this) {
            self::Rules => 'آیین‌نامه و مقررات، با پست و پیام برای ساکنین',
            self::Residents => 'مدیریتِ همه‌ی واحدها، مالک و مستأجر',
            self::PhoneBook => 'دفترچه‌ی تلفنِ خودکار برای همه',
            self::Rent => 'صدورِ اجاره‌بها برای همه‌ی واحدها، دستی و خودکار',
            self::Bills => 'صدورِ قبض و شارژ با همه‌ی جزئیات',
            self::PaymentReview => 'بررسی و پیگیریِ پرداخت‌ها با تاریخچه‌ی کامل',
            self::Managers => 'مدیرانِ اصلی و فرعیِ مجتمع',
            self::PeriodicServices => 'مدیریتِ سرویس‌های دوره‌ای',
            self::Guard => 'مدیریتِ نگهبانی',
            self::Announcements => 'ارسالِ اطلاعیه به ساکنین',
            self::Messenger => 'پیام‌رسانِ کامل',
            self::Polls => 'نظرسنجی',
            self::OnlineBillPayment => 'درگاهِ پرداختِ اینترنتی برای همه‌ی قبوض و شارژها',
            self::Reports => 'گزارش‌گیریِ کاملِ مالی با نمودار و خروجیِ فایل',
            self::Expenses => 'ثبت و مدیریتِ هزینه‌های هر ماه با تاریخچه',
            self::Incomes => 'ثبت و مدیریتِ درآمدهای هر ماه با تاریخچه',
            self::Incidents => 'ثبت و پیگیریِ خسارات و حوادث',
            self::Complaints => 'ثبت و پیگیریِ شکایات',
            self::Contracts => 'قراردادها با پوشه‌بندی و بارگذاریِ فایل',
            self::AdSpaces => 'مدیریتِ فضاهای تبلیغاتیِ مجتمع',
            self::Amenities => 'تعریف و رزروِ مشاعات',
            self::CalendarReminders => 'تقویم و یادآور',
            self::AutomaticAlerts => 'هشدارِ خودکارِ روزهای سرویس‌های دوره‌ای و نگهبانی',
            self::AiAssistant => 'دستیارِ هوش مصنوعی',
            self::ServiceRequests => 'درخواست‌ها',
            self::BuildingFund => 'صندوقِ ساختمان',
            self::MeetingMinutes => 'صورت‌جلسات',
        };
    }

    /** قابلیتی که صفحه‌اش هنوز ساخته نشده در کارتِ پلن «به‌زودی» می‌آید؛ هر فاز که بسازدش این‌جا `true` می‌شود */
    public function built(): bool
    {
        return ! in_array($this, [
            self::Rules, self::Rent, self::Complaints, self::AdSpaces, self::Amenities, self::AutomaticAlerts,
        ], true);
    }

    /** @return list<self> قابلیت‌هایی که این نوع در همین سطح (نه سطح‌های پایین‌تر) می‌گیرد */
    public static function introducedIn(PlanTier $tier, ComplexType $type): array
    {
        return array_values(array_filter(self::cases(), fn (self $f) => $f->tierFor($type) === $tier));
    }

    /** @return list<self> همه‌ی قابلیت‌هایی که این نوع با این سطح دارد */
    public static function includedIn(PlanTier $tier, ComplexType $type): array
    {
        return array_values(array_filter(
            self::cases(),
            fn (self $f) => ($t = $f->tierFor($type)) !== null && $t->rank() <= $tier->rank(),
        ));
    }
}
