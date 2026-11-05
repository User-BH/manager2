<?php

namespace App\Enums;

/** دسته‌ی مخاطبِ غیرِ عضو در دفترچه‌ی تلفن (۱۴/۵؛ سندِ مدیر ۷.۱، سندِ واحد ۲۰). */
enum ContactCategory: string
{
    case Emergency = 'emergency';
    case Guard = 'guard';
    case ServiceProvider = 'service_provider';
    case Cleaning = 'cleaning';
    case Maintenance = 'maintenance';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Emergency => 'شماره‌ی ضروری',
            self::Guard => 'نگهبان',
            self::ServiceProvider => 'سرویس‌دهنده',
            self::Cleaning => 'نظافت',
            self::Maintenance => 'تعمیر و نگهداری',
            self::Other => 'سایر',
        };
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(fn (self $c) => ['value' => $c->value, 'label' => $c->label()], self::cases());
    }
}
