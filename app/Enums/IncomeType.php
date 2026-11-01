<?php

namespace App\Enums;

/**
 * نوعِ درآمدِ مجتمع (۱۴/۳؛ سندِ مدیر ۱۵.۱) — فهرستِ قابلِ گسترش؛ نوعِ تازه فقط یک مورد این‌جاست.
 */
enum IncomeType: string
{
    case Rent = 'rent';
    case Parking = 'parking';
    case Advertising = 'advertising';
    case Antenna = 'antenna';
    case Interest = 'interest';
    case Donation = 'donation';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Rent => 'اجاره‌ی فضای مشاع',
            self::Parking => 'پارکینگِ مهمان',
            self::Advertising => 'تبلیغات',
            self::Antenna => 'آنتن و دکل',
            self::Interest => 'سودِ سپرده',
            self::Donation => 'کمکِ داوطلبانه',
            self::Other => 'سایر',
        };
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(fn (self $t) => ['value' => $t->value, 'label' => $t->label()], self::cases());
    }
}
