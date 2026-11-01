<?php

namespace App\Enums;

/** اولویتِ تیکت (۱۴/۴؛ سندِ سوپر ادمین ۶۴ و ۶۷) — فقط تیمِ پشتیبانی تعیین می‌کند. */
enum TicketPriority: string
{
    case Low = 'low';
    case Normal = 'normal';
    case High = 'high';
    case Urgent = 'urgent';

    public function label(): string
    {
        return match ($this) {
            self::Low => 'کم',
            self::Normal => 'عادی',
            self::High => 'بالا',
            self::Urgent => 'فوری',
        };
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(fn (self $p) => ['value' => $p->value, 'label' => $p->label()], self::cases());
    }
}
