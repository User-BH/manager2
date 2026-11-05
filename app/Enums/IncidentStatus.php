<?php

namespace App\Enums;

/** وضعیتِ پیگیریِ حادثه (۱۴/۶؛ سندِ مدیر ۲۰.۳، سندِ واحد ۷۳). */
enum IncidentStatus: string
{
    case Registered = 'registered';
    case UnderReview = 'under_review';
    case Resolved = 'resolved';

    public function label(): string
    {
        return match ($this) {
            self::Registered => 'ثبت‌شده',
            self::UnderReview => 'در حال بررسی',
            self::Resolved => 'حل‌شده',
        };
    }

    /** رنگِ نشان — واژگانِ نشانِ وضعیتِ رابط */
    public function color(): string
    {
        return match ($this) {
            self::Registered => 'sky',
            self::UnderReview => 'amber',
            self::Resolved => 'emerald',
        };
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(fn (self $c) => ['value' => $c->value, 'label' => $c->label()], self::cases());
    }
}
