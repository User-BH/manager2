<?php

namespace App\Enums;

/** دسته‌ی هزینه‌ی خودِ واحدِ تجاری (۱۶/۹) — جدا از `ExpenseType` ِ مجتمع. */
enum ShopExpenseType: string
{
    case Rent = 'rent';
    case Goods = 'goods';
    case Salary = 'salary';
    case Bills = 'bills';
    case Equipment = 'equipment';
    case Marketing = 'marketing';
    case Transport = 'transport';
    case Tax = 'tax';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Rent => 'اجاره‌بها',
            self::Goods => 'خرید کالا',
            self::Salary => 'حقوق کارکنان',
            self::Bills => 'قبوض و شارژ',
            self::Equipment => 'تجهیزات و تعمیرات',
            self::Marketing => 'تبلیغات',
            self::Transport => 'حمل‌ونقل',
            self::Tax => 'مالیات و بیمه',
            self::Other => 'سایر',
        };
    }
}
