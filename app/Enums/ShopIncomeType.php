<?php

namespace App\Enums;

/** دسته‌ی درآمدِ خودِ واحدِ تجاری (۱۶/۹) — جدا از `IncomeType` ِ مجتمع. */
enum ShopIncomeType: string
{
    case Sales = 'sales';
    case OnlineSales = 'online_sales';
    case Wholesale = 'wholesale';
    case Installment = 'installment';
    case Deposit = 'deposit';
    case Services = 'services';
    case Installation = 'installation';
    case Delivery = 'delivery';
    case Subscription = 'subscription';
    case Training = 'training';
    case Commission = 'commission';
    case Agency = 'agency';
    case Rent = 'rent';
    case SupplierBonus = 'supplier_bonus';
    case DebtCollected = 'debt_collected';
    case EquipmentSale = 'equipment_sale';
    case Interest = 'interest';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Sales => 'فروش حضوری',
            self::OnlineSales => 'فروش آنلاین',
            self::Wholesale => 'فروش عمده',
            self::Installment => 'دریافت قسط',
            self::Deposit => 'بیعانه و پیش‌فروش',
            self::Services => 'خدمات',
            self::Installation => 'نصب و تعمیر',
            self::Delivery => 'هزینه‌ی ارسال دریافتی',
            self::Subscription => 'حق اشتراک و عضویت',
            self::Training => 'آموزش',
            self::Commission => 'پورسانت',
            self::Agency => 'نمایندگی و همکاری',
            self::Rent => 'اجاره‌ی دریافتی',
            self::SupplierBonus => 'جایزه و تخفیف تأمین‌کننده',
            self::DebtCollected => 'وصول طلب',
            self::EquipmentSale => 'فروش تجهیزات',
            self::Interest => 'سود سپرده',
            self::Other => 'سایر',
        };
    }
}
