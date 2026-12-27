<?php

namespace App\Enums;

/**
 * نوعِ هزینه (۱۴/۲؛ سندِ مدیر ۱۱.۱): فهرستِ ثابت و قابلِ گسترش — نوعِ تازه فقط یک مورد این‌جاست. «سایر» شرح می‌خواهد.
 * جدا از `ExpenseCategory` (مالکانه/مستأجرانه) که «چه کسی می‌پردازد» است.
 */
enum ExpenseType: string
{
    case Water = 'water';
    case Electricity = 'electricity';
    case Gas = 'gas';
    case Internet = 'internet';
    case Cleaning = 'cleaning';
    case CleaningSupplies = 'cleaning_supplies';
    case Waste = 'waste';
    case Elevator = 'elevator';
    case Escalator = 'escalator';
    case Hvac = 'hvac';
    case Repair = 'repair';
    case Lighting = 'lighting';
    case Plumbing = 'plumbing';
    case Renovation = 'renovation';
    case Painting = 'painting';
    case Security = 'security';
    case Cctv = 'cctv';
    case FireSafety = 'fire_safety';
    case Parking = 'parking';
    case GreenSpace = 'green_space';
    case PestControl = 'pest_control';
    case Salary = 'salary';
    case StaffInsurance = 'staff_insurance';
    case Insurance = 'insurance';
    case Tax = 'tax';
    case Municipality = 'municipality';
    case Equipment = 'equipment';
    case Office = 'office';
    case Accounting = 'accounting';
    case Legal = 'legal';
    case Software = 'software';
    case BankFee = 'bank_fee';
    case Marketing = 'marketing';
    case Events = 'events';
    case Catering = 'catering';
    case Transport = 'transport';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Water => 'آب',
            self::Electricity => 'برق',
            self::Gas => 'گاز',
            self::Internet => 'تلفن و اینترنت',
            self::Cleaning => 'نظافت',
            self::CleaningSupplies => 'مواد شوینده و بهداشتی',
            self::Waste => 'جمع‌آوری زباله',
            self::Elevator => 'آسانسور',
            self::Escalator => 'پله‌برقی',
            self::Hvac => 'تأسیسات، موتورخانه و تهویه',
            self::Repair => 'تعمیرات',
            self::Lighting => 'برق‌کاری و روشنایی',
            self::Plumbing => 'لوله‌کشی و فاضلاب',
            self::Renovation => 'بازسازی و نوسازی',
            self::Painting => 'رنگ و نما',
            self::Security => 'نگهبانی',
            self::Cctv => 'دوربین و سیستم حفاظتی',
            self::FireSafety => 'آتش‌نشانی و ایمنی',
            self::Parking => 'پارکینگ و درب برقی',
            self::GreenSpace => 'فضای سبز',
            self::PestControl => 'سم‌پاشی',
            self::Salary => 'حقوق کارکنان',
            self::StaffInsurance => 'بیمه‌ی کارکنان',
            self::Insurance => 'بیمه',
            self::Tax => 'مالیات',
            self::Municipality => 'عوارض شهرداری',
            self::Equipment => 'خرید تجهیزات',
            self::Office => 'اداری و ملزومات',
            self::Accounting => 'حسابداری و مشاوره',
            self::Legal => 'حقوقی و قرارداد',
            self::Software => 'نرم‌افزار و سامانه',
            self::BankFee => 'کارمزد بانکی',
            self::Marketing => 'تبلیغات',
            self::Events => 'مراسم و مناسبت‌ها',
            self::Catering => 'پذیرایی',
            self::Transport => 'حمل‌ونقل',
            self::Other => 'سایر',
        };
    }
}
