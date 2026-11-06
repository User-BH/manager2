<?php

namespace App\Services\System;

use App\Support\Jalali;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * بازه‌ی زمانیِ نمای کلی و گزارش (۱۴/۹؛ سند ۶): مرزها به وقتِ تهران، ماه و سال شمسی.
 */
final class PlatformRange
{
    public function __construct(public readonly string $key, public readonly CarbonImmutable $from, public readonly CarbonImmutable $to, public readonly string $label) {}

    public static function make(string $key, ?string $from = null, ?string $to = null): self
    {
        $now = CarbonImmutable::now(Jalali::zone());

        return match ($key) {
            'today' => new self($key, $now->startOfDay(), $now, 'امروز'),
            '7d' => new self($key, $now->subDays(6)->startOfDay(), $now, '۷ روزِ اخیر'),
            'month' => new self($key, self::startOfJalaliMonth($now), $now, 'ماهِ جاری'),
            'year' => new self($key, self::startOfJalaliYear($now), $now, 'سالِ جاری'),
            'custom' => new self($key, CarbonImmutable::parse((string) $from, Jalali::zone())->startOfDay(), CarbonImmutable::parse((string) $to, Jalali::zone())->endOfDay(), Jalali::date((string) $from).' تا '.Jalali::date((string) $to)),
            default => new self('30d', $now->subDays(29)->startOfDay(), $now, '۳۰ روزِ اخیر'),
        };
    }

    /** @return array{0: CarbonInterface, 1: CarbonInterface} مرزها در منطقه‌ی ذخیره‌ی دیتابیس */
    public function bounds(): array
    {
        return [$this->from->setTimezone(config('app.timezone')), $this->to->setTimezone(config('app.timezone'))];
    }

    private static function startOfJalaliMonth(CarbonImmutable $now): CarbonImmutable
    {
        // روزِ شمسی را از همان قالبِ «Y-m-d» شمسی می‌خوانیم و عقب می‌رویم
        return $now->subDays(self::jalaliDay($now) - 1)->startOfDay();
    }

    private static function startOfJalaliYear(CarbonImmutable $now): CarbonImmutable
    {
        $cursor = self::startOfJalaliMonth($now);
        while (substr(Jalali::period($cursor), 5) !== '01') {
            $cursor = self::startOfJalaliMonth($cursor->subDay());
        }

        return $cursor;
    }

    private static function jalaliDay(CarbonImmutable $day): int
    {
        $cursor = $day;
        $period = Jalali::period($day);
        $count = 1;
        while (Jalali::period($cursor->subDay()) === $period) {
            $cursor = $cursor->subDay();
            $count++;
        }

        return $count;
    }
}
