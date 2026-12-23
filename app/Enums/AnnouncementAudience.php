<?php

namespace App\Enums;

enum AnnouncementAudience: string
{
    case All = 'all';
    case Owners = 'owners';
    case Tenants = 'tenants';
    case Units = 'units';
    /** «برای یک نفر یا چند نفر» (۱۶/۱۰) */
    case People = 'people';

    public function label(): string
    {
        return match ($this) {
            self::All => 'همه ساکنین',
            self::Owners => 'فقط مالکین',
            self::Tenants => 'فقط مستاجرین',
            self::Units => 'واحدهای مشخص',
            self::People => 'افرادِ مشخص',
        };
    }

    /** @return array<string,string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all();
    }
}
