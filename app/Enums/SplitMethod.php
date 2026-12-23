<?php

namespace App\Enums;

/**
 * روشِ تقسیمِ مبلغِ کلِ قبض بین واحدها (۱۶/۸؛ سندِ «مدیر»، مالی ۱). متراژ، نفرات، موقعیت و نبش از «اطلاعات واحد» خوانده
 * می‌شوند؛ موقعیت و نبش فقط در تجاری‌اند و ضریبشان را مدیر در همان فرم می‌نویسد (ت-۴).
 */
enum SplitMethod: string
{
    case Equal = 'equal';
    case Area = 'area';
    case Persons = 'persons';
    case Position = 'position';
    case Corners = 'corners';
    case Custom = 'custom';

    public function label(): string
    {
        return match ($this) {
            self::Equal => 'مساوی بین واحدها',
            self::Area => 'بر اساس متراژ',
            self::Persons => 'بر اساس تعداد نفرات',
            self::Position => 'بر اساس موقعیت واحد',
            self::Corners => 'بر اساس تعداد نبش',
            self::Custom => 'دلخواه (مبلغ هر واحد)',
        };
    }

    public function availableFor(ComplexType $type): bool
    {
        return match ($this) {
            self::Persons => $type === ComplexType::Residential,
            self::Position, self::Corners => $type === ComplexType::Commercial,
            default => true,
        };
    }

    /** ضریبِ هر گزینه را مدیر می‌نویسد */
    public function usesCoefficients(): bool
    {
        return $this === self::Position || $this === self::Corners;
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(ComplexType $type): array
    {
        return array_values(array_map(
            fn (self $m) => ['value' => $m->value, 'label' => $m->label()],
            array_filter(self::cases(), fn (self $m) => $m->availableFor($type)),
        ));
    }
}
