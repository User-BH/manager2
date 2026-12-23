<?php

namespace App\Enums;

/**
 * نوعِ قبض (۱۶/۸؛ سندِ «مدیر»، مالی ۱: «سلکت‌باکسِ کامل برای تمامی حالاتِ قبوض و شارژ و گزینه‌ی سایر»). نوعِ تازه فقط یک
 * مورد این‌جاست. «سایر» نام می‌خواهد (`BillBatch::title`). «اجاره‌بها» در این فهرست انتخاب‌شدنی نیست: صدورِ خودش را دارد.
 */
enum BillType: string
{
    case Charge = 'charge';
    case Water = 'water';
    case Electricity = 'electricity';
    case Gas = 'gas';
    case Internet = 'internet';
    case Cleaning = 'cleaning';
    case Elevator = 'elevator';
    case Facilities = 'facilities';
    case Climate = 'climate';
    case Repair = 'repair';
    case Renovation = 'renovation';
    case Security = 'security';
    case GreenSpace = 'green_space';
    case Parking = 'parking';
    case Pool = 'pool';
    case Waste = 'waste';
    case PestControl = 'pest_control';
    case Insurance = 'insurance';
    case Municipality = 'municipality';
    case Advertising = 'advertising';
    case Rent = 'rent';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Charge => 'شارژ ماهانه',
            self::Water => 'آب',
            self::Electricity => 'برق',
            self::Gas => 'گاز',
            self::Internet => 'اینترنت و تلفن',
            self::Cleaning => 'نظافت',
            self::Elevator => 'آسانسور',
            self::Facilities => 'تأسیسات و موتورخانه',
            self::Climate => 'سرمایش و گرمایش',
            self::Repair => 'تعمیرات و نگهداری',
            self::Renovation => 'بازسازی و نوسازی',
            self::Security => 'نگهبانی',
            self::GreenSpace => 'فضای سبز',
            self::Parking => 'پارکینگ',
            self::Pool => 'استخر و امکانات رفاهی',
            self::Waste => 'پسماند',
            self::PestControl => 'سم‌پاشی',
            self::Insurance => 'بیمه',
            self::Municipality => 'عوارض شهرداری',
            self::Advertising => 'تبلیغات و بازاریابی مشترک',
            self::Rent => 'اجاره‌بها',
            self::Other => 'سایر',
        };
    }

    public function availableFor(ComplexType $type): bool
    {
        return match ($this) {
            self::Rent => false,
            self::Pool => $type === ComplexType::Residential,
            self::Advertising => $type === ComplexType::Commercial,
            default => true,
        };
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(ComplexType $type): array
    {
        return array_values(array_map(
            fn (self $t) => ['value' => $t->value, 'label' => $t->label()],
            array_filter(self::cases(), fn (self $t) => $t->availableFor($type)),
        ));
    }
}
