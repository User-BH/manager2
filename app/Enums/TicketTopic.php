<?php

namespace App\Enums;

/** موضوعِ تیکت (۱۴/۴؛ سندِ اولیه ۱۱.۱، سندِ سوپر ادمین ۶۴ و ۶۵) — برای فیلترِ صفِ پشتیبانی. */
enum TicketTopic: string
{
    case Account = 'account';
    case Plan = 'plan';
    case Payment = 'payment';
    case Technical = 'technical';
    case Information = 'information';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Account => 'حساب و ورود',
            self::Plan => 'پلن و اشتراک',
            self::Payment => 'پرداخت',
            self::Technical => 'خطا یا مشکلِ فنی',
            self::Information => 'تکمیلِ اطلاعات',
            self::Other => 'سایر',
        };
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(fn (self $t) => ['value' => $t->value, 'label' => $t->label()], self::cases());
    }
}
