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
    case Cleaning = 'cleaning';
    case Elevator = 'elevator';
    case Repair = 'repair';
    case Salary = 'salary';
    case Security = 'security';
    case GreenSpace = 'green_space';
    case Insurance = 'insurance';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Water => 'آب',
            self::Electricity => 'برق',
            self::Gas => 'گاز',
            self::Cleaning => 'نظافت',
            self::Elevator => 'آسانسور',
            self::Repair => 'تعمیرات',
            self::Salary => 'حقوقِ کارکنان',
            self::Security => 'نگهبانی',
            self::GreenSpace => 'فضای سبز',
            self::Insurance => 'بیمه',
            self::Other => 'سایر',
        };
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(fn (self $t) => ['value' => $t->value, 'label' => $t->label()], self::cases());
    }
}
