<?php

namespace App\Enums;

/** دسته‌ی هزینه‌ی خودِ واحدِ تجاری (۱۶/۹) — جدا از `ExpenseType` ِ مجتمع. */
enum ShopExpenseType: string
{
    case Rent = 'rent';
    case Bills = 'bills';
    case Goods = 'goods';
    case Materials = 'materials';
    case Packaging = 'packaging';
    case Salary = 'salary';
    case StaffInsurance = 'staff_insurance';
    case Equipment = 'equipment';
    case Decoration = 'decoration';
    case Cleaning = 'cleaning';
    case Marketing = 'marketing';
    case Website = 'website';
    case Internet = 'internet';
    case Software = 'software';
    case Transport = 'transport';
    case Commission = 'commission';
    case Tax = 'tax';
    case License = 'license';
    case Accounting = 'accounting';
    case Loan = 'loan';
    case BankFee = 'bank_fee';
    case Returns = 'returns';
    case Catering = 'catering';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Rent => 'اجاره‌بها',
            self::Bills => 'قبوض و شارژ',
            self::Goods => 'خرید کالا',
            self::Materials => 'مواد اولیه',
            self::Packaging => 'بسته‌بندی',
            self::Salary => 'حقوق کارکنان',
            self::StaffInsurance => 'بیمه‌ی کارکنان',
            self::Equipment => 'تجهیزات و تعمیرات',
            self::Decoration => 'دکوراسیون و چیدمان',
            self::Cleaning => 'نظافت',
            self::Marketing => 'تبلیغات',
            self::Website => 'سایت و فروش آنلاین',
            self::Internet => 'تلفن و اینترنت',
            self::Software => 'نرم‌افزار و کارت‌خوان',
            self::Transport => 'حمل‌ونقل',
            self::Commission => 'پورسانت پرداختی',
            self::Tax => 'مالیات و بیمه',
            self::License => 'مجوز و عضویت صنفی',
            self::Accounting => 'حسابداری و مشاوره',
            self::Loan => 'قسط وام',
            self::BankFee => 'کارمزد بانکی',
            self::Returns => 'مرجوعی و خسارت مشتری',
            self::Catering => 'پذیرایی',
            self::Other => 'سایر',
        };
    }
}
