<?php

namespace App\Enums;

/**
 * مجوزهای قابلِ واگذاری به مدیرِ فرعی (مرحلهٔ ۱۴/۱؛ سندِ مدیر ۱۰.۱ و ۱۰.۲).
 *
 * مدیرِ اصلی (خریدارِ اشتراک، تصمیمِ ۱۴/۱-پ۴) همه را دارد و فقط او مجوز می‌دهد. مدیرِ فرعی فقط آنچه صریحاً گرفته —
 * هیچ مجوزی از مجوزِ دیگر استنباط نمی‌شود: «گزارش» تغییرِ پرداخت نیست، «پیام‌رسان» مدیریتِ عضویت نیست و «مشاهده‌ی
 * ساکنان» دسترسی به مالیِ حساس نیست.
 *
 * بیرون از این فهرست و **فقط برای مدیرِ اصلی**: مدیران و مجوزهایشان، انتقالِ مدیریتِ اصلی، تنظیمات و اطلاعاتِ مجتمع،
 * حسابِ تسویه، خرید و تمدید و لغوِ اشتراک، پشتیبان‌گیری، و تأیید یا ردِ هزینه‌ی مدیرانِ فرعی (د-۳).
 */
enum ManagerPermission: string
{
    case ResidentsView = 'residents_view';
    case ResidentsManage = 'residents_manage';
    case Invitations = 'invitations';
    case Bills = 'bills';
    case Payments = 'payments';
    case Reports = 'reports';
    case Expenses = 'expenses';
    case Sms = 'sms';
    case Announcements = 'announcements';
    case Messenger = 'messenger';
    case ServiceRequests = 'service_requests';
    case Operations = 'operations';
    case Documents = 'documents';

    public function label(): string
    {
        return match ($this) {
            self::ResidentsView => 'مشاهده‌ی ساکنان و واحدها',
            self::ResidentsManage => 'مدیریتِ ساکنان و واحدها',
            self::Invitations => 'دعوت، QR و درخواست‌های عضویت',
            self::Bills => 'صدورِ قبض و شارژ، قواعدِ شارژ و تخفیف',
            self::Payments => 'بررسیِ پرداخت‌ها و بازپرداخت‌ها',
            self::Reports => 'مشاهده‌ی گزارش‌ها و وضعیتِ مالی',
            self::Expenses => 'ثبتِ هزینه و درآمد (هزینه با تأییدِ مدیرِ اصلی)',
            self::Sms => 'ارسالِ پیامکِ یادآوری',
            self::Announcements => 'مدیریتِ اطلاعیه‌ها',
            self::Messenger => 'دسترسیِ مدیریتی به پیام‌رسانِ گروه',
            self::ServiceRequests => 'پیگیریِ درخواست‌ها',
            self::Operations => 'مدیریتِ سرویس‌های دوره‌ای، نگهبانی و حوادث',
            self::Documents => 'مدیریتِ صورت‌جلسات و قراردادها',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
