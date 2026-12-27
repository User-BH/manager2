<?php

namespace App\Enums;

/**
 * نوعِ درآمدِ مجتمع (۱۴/۳؛ سندِ مدیر ۱۵.۱) — فهرستِ قابلِ گسترش؛ نوعِ تازه فقط یک مورد این‌جاست.
 */
enum IncomeType: string
{
    case Rent = 'rent';
    case UnitRent = 'unit_rent';
    case Storage = 'storage';
    case Parking = 'parking';
    case ParkingRent = 'parking_rent';
    case Kiosk = 'kiosk';
    case Hall = 'hall';
    case Advertising = 'advertising';
    case Antenna = 'antenna';
    case Vending = 'vending';
    case Services = 'services';
    case Transfer = 'transfer';
    case Penalty = 'penalty';
    case InsuranceClaim = 'insurance_claim';
    case Scrap = 'scrap';
    case CostRefund = 'cost_refund';
    case Interest = 'interest';
    case Subsidy = 'subsidy';
    case Donation = 'donation';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Rent => 'اجاره‌ی فضای مشاع',
            self::UnitRent => 'اجاره‌ی واحد متعلق به مجتمع',
            self::Storage => 'اجاره‌ی انباری',
            self::Parking => 'پارکینگ مهمان',
            self::ParkingRent => 'اجاره‌ی ماهانه‌ی پارکینگ',
            self::Kiosk => 'اجاره‌ی غرفه و کیوسک',
            self::Hall => 'اجاره‌ی سالن و فضای مشترک',
            self::Advertising => 'تبلیغات',
            self::Antenna => 'آنتن و دکل',
            self::Vending => 'دستگاه فروش خودکار',
            self::Services => 'خدمات به واحدها',
            self::Transfer => 'نقل‌وانتقال و جابه‌جایی واحد',
            self::Penalty => 'جریمه و خسارت دریافتی',
            self::InsuranceClaim => 'خسارت بیمه',
            self::Scrap => 'فروش تجهیزات و ضایعات',
            self::CostRefund => 'برگشت هزینه',
            self::Interest => 'سود سپرده',
            self::Subsidy => 'کمک‌هزینه و حمایت',
            self::Donation => 'کمک داوطلبانه',
            self::Other => 'سایر',
        };
    }
}
