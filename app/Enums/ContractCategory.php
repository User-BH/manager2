<?php

namespace App\Enums;

/** نوعِ قرارداد (۱۴/۷؛ سندِ مدیر ۲۲.۱، سندِ واحد ۸۵). «مالک و مستأجر» فقط از مسیرِ خصوصیِ طرفین ساخته می‌شود. */
enum ContractCategory: string
{
    case Insurance = 'insurance';
    case Provider = 'provider';
    case Contractor = 'contractor';
    case Unit = 'unit';
    case Lease = 'lease';
    case Payment = 'payment';
    case Other = 'other';
    case OwnerTenant = 'owner_tenant';

    public function label(): string
    {
        return match ($this) {
            self::Insurance => 'بیمه',
            self::Provider => 'سرویس‌دهنده',
            self::Contractor => 'پیمانکار',
            self::Unit => 'مرتبط با واحد',
            self::Lease => 'اجاره یا استفاده',
            self::Payment => 'چک یا پرداخت',
            self::Other => 'سایر',
            self::OwnerTenant => 'مالک و مستأجر',
        };
    }

    /** @return list<string> آنچه مدیر می‌تواند ثبت کند */
    public static function forManagers(): array
    {
        return array_map(fn (self $c) => $c->value, [self::Insurance, self::Provider, self::Contractor, self::Unit, self::Lease, self::Payment, self::Other]);
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(fn (string $value) => ['value' => $value, 'label' => self::from($value)->label()], self::forManagers());
    }
}
