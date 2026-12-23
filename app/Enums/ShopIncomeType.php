<?php

namespace App\Enums;

/** دسته‌ی درآمدِ خودِ واحدِ تجاری (۱۶/۹) — جدا از `IncomeType` ِ مجتمع. */
enum ShopIncomeType: string
{
    case Sales = 'sales';
    case OnlineSales = 'online_sales';
    case Services = 'services';
    case Commission = 'commission';
    case Rent = 'rent';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Sales => 'فروش حضوری',
            self::OnlineSales => 'فروش آنلاین',
            self::Services => 'خدمات',
            self::Commission => 'پورسانت',
            self::Rent => 'اجاره‌ی دریافتی',
            self::Other => 'سایر',
        };
    }
}
