<?php

namespace App\Enums;

/**
 * مجوزهای قابلِ واگذاری به مدیرِ فرعی — مرحلهٔ ۱۶ (اسنادِ «مسکونی/تجاری - مدیر»، بخشِ «مدیران مجتمع»).
 *
 * مدیرِ فرعی روی **داشبوردِ واحدِ** خودش می‌ماند و فقط همین هفت کار را، اگر صریحاً گرفته باشد، مدیریت می‌کند:
 * سرویس‌های دوره‌ای، نگهبانی، اطلاعیه‌ها، نظرسنجی، خسارات و حوادث، شکایات، رزروِ مشاعات. هیچ مجوزی از مجوزِ دیگر
 * استنباط نمی‌شود.
 *
 * **همه‌ی بقیه فقط با مدیرِ اصلی است** (`manager:primary`): ساکنین، دعوت و درخواستِ عضویت، دفترچه‌ی تلفن، قبوض و شارژ،
 * بررسیِ پرداخت‌ها، اجاره‌بها، هزینه و درآمد، گزارش‌ها، پیامک، قراردادها، فضاهای تبلیغاتی، مدیرانِ مجتمع، اطلاعاتِ
 * مجتمع و بانکی، اشتراک و خرید، و بکاپ.
 *
 * سیزده کلیدِ مرحلهٔ ۱۴/۱ (قبض، پرداخت، ساکنان، …) با تصمیمِ ت-۳ برداشته شدند: نه دوره‌ی گذار، نه مجوزِ قدیمی.
 */
enum ManagerPermission: string
{
    case PeriodicServices = 'periodic_services';
    case Guards = 'guards';
    case Announcements = 'announcements';
    case Polls = 'polls';
    case Incidents = 'incidents';
    case Complaints = 'complaints';
    case Amenities = 'amenities';

    public function label(): string
    {
        return match ($this) {
            self::PeriodicServices => 'مدیریتِ سرویس‌های دوره‌ای',
            self::Guards => 'مدیریتِ نگهبانی',
            self::Announcements => 'مدیریتِ اطلاعیه‌ها',
            self::Polls => 'مدیریتِ نظرسنجی‌ها',
            self::Incidents => 'مدیریتِ خسارات و حوادث',
            self::Complaints => 'مدیریتِ شکایات',
            self::Amenities => 'مدیریتِ رزروِ مشاعات',
        };
    }

    /** توضیحِ یک‌خطی برای مدیرِ اصلی هنگامِ دادنِ دسترسی، و برای واحدها در کارتِ هر مدیر (۱۶/۷) */
    public function description(): string
    {
        return match ($this) {
            self::PeriodicServices => 'ساختن، ویرایش و حذفِ سرویس‌ها',
            self::Guards => 'ثبتِ نگهبان و برنامه‌ی شیفت‌ها',
            self::Announcements => 'فرستادنِ اطلاعیه برای واحدها',
            self::Polls => 'گذاشتن و بستنِ نظرسنجی در پیام‌رسان',
            self::Incidents => 'دیدن و پاسخ به خسارت‌ها و حادثه‌های ثبت‌شده',
            self::Complaints => 'دیدن و پاسخ به شکایت‌ها',
            self::Amenities => 'ساختن و ویرایشِ مشاعات و دیدنِ رزروها',
        };
    }

    /** قابلیتِ پلنی که این مجوز را معنادار می‌کند — مجوزِ کاری که پلن ندارد چیزی باز نمی‌کند */
    public function feature(): Feature
    {
        return match ($this) {
            self::PeriodicServices => Feature::PeriodicServices,
            self::Guards => Feature::Guard,
            self::Announcements => Feature::Announcements,
            self::Polls => Feature::Polls,
            self::Incidents => Feature::Incidents,
            self::Complaints => Feature::Complaints,
            self::Amenities => Feature::Amenities,
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
