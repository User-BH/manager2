<?php

namespace App\Enums;

/** دسته‌ی خسارت و حادثه (۱۴/۶؛ سندِ واحد ۷۲). */
enum IncidentCategory: string
{
    case Water = 'water';
    case Fire = 'fire';
    case Electricity = 'electricity';
    case Elevator = 'elevator';
    case Structure = 'structure';
    case Vehicle = 'vehicle';
    case Theft = 'theft';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Water => 'آب و نشتی',
            self::Fire => 'آتش‌سوزی',
            self::Electricity => 'برق',
            self::Elevator => 'آسانسور',
            self::Structure => 'ساختمان و نما',
            self::Vehicle => 'خودرو و پارکینگ',
            self::Theft => 'سرقت',
            self::Other => 'سایر',
        };
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(fn (self $c) => ['value' => $c->value, 'label' => $c->label()], self::cases());
    }
}
