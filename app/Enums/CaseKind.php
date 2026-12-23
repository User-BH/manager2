<?php

namespace App\Enums;

/**
 * «خسارات و حوادث» و «شکایات» یک سازوکارند (۱۶/۱۰؛ فایلِ اجرایی، بندِ ۲۷: «شکایات نیز با همین منطق»). هر چه بین این دو فرق
 * دارد همین‌جاست: مجوز، قابلیتِ پلن، نشانی، دسته‌ها و پاسخ‌های آماده.
 */
enum CaseKind: string
{
    case Incident = 'incident';
    case Complaint = 'complaint';

    public function noun(): string
    {
        return $this === self::Incident ? 'حادثه' : 'شکایت';
    }

    public function title(): string
    {
        return $this === self::Incident ? 'خسارات و حوادث' : 'شکایات';
    }

    public function path(): string
    {
        return $this === self::Incident ? '/incidents' : '/complaints';
    }

    public function permission(): ManagerPermission
    {
        return $this === self::Incident ? ManagerPermission::Incidents : ManagerPermission::Complaints;
    }

    public function feature(): Feature
    {
        return $this === self::Incident ? Feature::Incidents : Feature::Complaints;
    }

    public function prefix(): string
    {
        return $this === self::Incident ? 'H-' : 'SH-';
    }

    /** @return array<string, string> */
    public function categories(): array
    {
        if ($this === self::Incident) {
            return array_column(IncidentCategory::options(), 'label', 'value');
        }

        return [
            'noise' => 'سروصدا و مزاحمت',
            'neighbor' => 'رفتارِ همسایه',
            'cleaning' => 'نظافت و زباله',
            'parking' => 'پارکینگ',
            'pets' => 'حیوانِ خانگی',
            'smoke' => 'دود و بو',
            'common_area' => 'استفاده از مشاعات',
            'staff' => 'کارکنان و نگهبانی',
            'services' => 'کیفیتِ سرویس‌ها',
            'finance' => 'امورِ مالی',
            'rules' => 'رعایت‌نکردنِ مقررات',
            'other' => 'سایر',
        ];
    }

    public function categoryLabel(string $category): string
    {
        return $this->categories()[$category] ?? 'سایر';
    }

    /** پاسخ‌های آماده‌ی مدیر («با یک سری کلمات و تگ‌های آماده جواب آن فرد را داد») @return list<string> */
    public function quickReplies(): array
    {
        return $this === self::Incident
            ? ['دریافت شد', 'در حال بررسی است', 'کارشناس اعزام می‌شود', 'لطفاً تصویر بفرستید', 'به بیمه ارجاع شد', 'هزینه برآورد می‌شود', 'تعمیر انجام شد', 'رفع شد']
            : ['دریافت شد', 'در حال بررسی است', 'تذکر داده شد', 'لطفاً توضیحِ بیشتری بدهید', 'با طرفِ مقابل صحبت شد', 'در جلسه مطرح می‌شود', 'خارج از اختیارِ مدیریت است', 'رفع شد'];
    }
}
