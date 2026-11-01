<?php

namespace App\Enums;

/**
 * چرخه‌ی تیکتِ پشتیبانی (۱۴/۴؛ سندِ اولیه ۱۱.۵، سندِ سوپر ادمین ۶۵ و ۶۷).
 *
 * فقط تیمِ پشتیبانی وضعیت را جابه‌جا می‌کند (`canMoveTo`)؛ کاربر دو کار دارد که خودشان وضعیت را می‌سازند: پاسخ (تیکتِ
 * پاسخ‌داده یا منتظرِ کاربر دوباره «در حال بررسی» می‌شود) و بستنِ تیکتِ خودش. «باز» فیلتر است، نه وضعیت: هر چه بسته نیست.
 */
enum TicketStatus: string
{
    case New = 'new';
    case InProgress = 'in_progress';
    case WaitingUser = 'waiting_user';
    case Answered = 'answered';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::New => 'ثبت‌شده',
            self::InProgress => 'در حال بررسی',
            self::WaitingUser => 'منتظرِ پاسخِ شما',
            self::Answered => 'پاسخ داده‌شده',
            self::Closed => 'بسته‌شده',
        };
    }

    /** برچسبِ صفِ سوپر ادمین — «منتظرِ پاسخِ شما» از دیدِ کاربر است */
    public function staffLabel(): string
    {
        return $this === self::WaitingUser ? 'منتظرِ پاسخِ کاربر' : $this->label();
    }

    /** رنگِ نشان — واژگانِ `StatusBadge` ِ رابط، مثلِ `ServiceRequestStatus::color` */
    public function color(): string
    {
        return match ($this) {
            self::New => 'sky',
            self::InProgress => 'amber',
            self::WaitingUser => 'violet',
            self::Answered => 'emerald',
            self::Closed => 'slate',
        };
    }

    public function isOpen(): bool
    {
        return $this !== self::Closed;
    }

    /**
     * جابه‌جاییِ مجازِ تیم: هر وضعیتِ باز به هر وضعیتِ دیگر؛ بسته فقط با «بازکردنِ دوباره» به «در حال بررسی». «ثبت‌شده»
     * مقصد نیست — تاریخچه به عقب برنمی‌گردد.
     */
    public function canMoveTo(self $to): bool
    {
        if ($to === $this || $to === self::New) {
            return false;
        }

        return $this === self::Closed ? $to === self::InProgress : true;
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(bool $staff = false): array
    {
        return array_map(fn (self $s) => ['value' => $s->value, 'label' => $staff ? $s->staffLabel() : $s->label()], self::cases());
    }
}
