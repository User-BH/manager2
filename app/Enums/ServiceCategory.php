<?php

namespace App\Enums;

/** دسته‌ی سرویسِ دوره‌ای (۱۴/۶؛ سندِ مدیر ۱۸، سندِ واحد ۶۱). */
enum ServiceCategory: string
{
    case Elevator = 'elevator';
    case Pump = 'pump';
    case Cleaning = 'cleaning';
    case Fire = 'fire';
    case Facilities = 'facilities';
    case Electricity = 'electricity';
    case Water = 'water';
    case Garden = 'garden';
    case Heating = 'heating';
    case Pest = 'pest';
    case Pool = 'pool';
    case Door = 'door';
    case Camera = 'camera';
    case Generator = 'generator';
    case Facade = 'facade';
    case Waste = 'waste';
    case Internet = 'internet';
    case Insurance = 'insurance';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Elevator => 'آسانسور',
            self::Pump => 'موتورخانه و پمپ',
            self::Cleaning => 'نظافت',
            self::Fire => 'آتش‌نشانی',
            self::Facilities => 'تأسیسات',
            self::Electricity => 'برق',
            self::Water => 'آب',
            self::Garden => 'فضای سبز',
            self::Heating => 'سرمایش و گرمایش',
            self::Pest => 'سم‌پاشی',
            self::Pool => 'استخر و سونا',
            self::Door => 'درِ برقی و پارکینگ',
            self::Camera => 'دوربین و امنیت',
            self::Generator => 'ژنراتور',
            self::Facade => 'نما و شیشه‌شویی',
            self::Waste => 'زباله',
            self::Internet => 'اینترنت و آنتن',
            self::Insurance => 'بیمه و بازرسی',
            self::Other => 'سایر',
        };
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(fn (self $c) => ['value' => $c->value, 'label' => $c->label()], self::cases());
    }
}
