<?php

namespace App\Enums;

/** وضعیتِ گزارشِ مشکلِ سرویس یا نگهبانی (۱۴/۶؛ سندِ واحد ۷۰). */
enum ReportStatus: string
{
    case New = 'new';
    case InReview = 'in_review';
    case Resolved = 'resolved';

    public function label(): string
    {
        return match ($this) {
            self::New => 'ثبت‌شده',
            self::InReview => 'در حال بررسی',
            self::Resolved => 'رسیدگی‌شده',
        };
    }

    /** رنگِ نشان — واژگانِ نشانِ وضعیتِ رابط */
    public function color(): string
    {
        return match ($this) {
            self::New => 'sky',
            self::InReview => 'amber',
            self::Resolved => 'emerald',
        };
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(fn (self $c) => ['value' => $c->value, 'label' => $c->label()], self::cases());
    }
}
