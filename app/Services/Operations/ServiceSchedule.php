<?php

namespace App\Services\Operations;

use App\Models\Complex;
use App\Models\PeriodicService;
use App\Support\Jalali;
use Carbon\CarbonImmutable;

/**
 * برنامه‌ی عملیاتِ مجتمع روی تقویم (۱۴/۶؛ سندِ مدیر ۱۸.۲–۱۸.۳ و ۱۹.۲، سندِ واحد ۶۲–۶۳ و ۶۹).
 *
 * نمونه‌های سرویس **محاسبه** می‌شوند، نه ذخیره: بارگذاریِ تقویم هیچ ردیفی نمی‌سازد و تغییرِ برنامه همان لحظه همه‌جا درست است.
 * سرویسِ متوقف یا پایان‌یافته روی تقویم نیست. ساعت‌ها و تاریخ‌ها به وقتِ تهران‌اند؛ شیفت‌ها از `GuardRoster` می‌آیند.
 */
final class ServiceSchedule
{
    public function __construct(public readonly GuardRoster $roster) {}

    /** آیا این سرویس در این روز (تاریخِ میلادی) برنامه دارد؟ */
    public function occursOn(PeriodicService $service, CarbonImmutable $day): bool
    {
        $start = CarbonImmutable::parse($service->start_date->toDateString(), $day->getTimezone());

        if ($service->status !== PeriodicService::ACTIVE || $day->lt($start)) {
            return false;
        }
        if ($service->end_date !== null && $day->toDateString() > $service->end_date->toDateString()) {
            return false;
        }

        return match ($service->repeat) {
            PeriodicService::WEEKLY => in_array($day->dayOfWeek, array_map('intval', $service->weekdays ?? []), true),
            PeriodicService::EVERY_DAYS => $service->every_days > 0 && (int) $start->diffInDays($day) % $service->every_days === 0,
            // همان روزِ ماهِ شمسی؛ روزِ شروع حداکثر ۲۹ است تا هر ماهی آن را داشته باشد
            PeriodicService::MONTHLY => Jalali::date($day->toDateString(), 'd') === Jalali::date($start->toDateString(), 'd'),
            PeriodicService::DATES => in_array($day->toDateString(), $service->dates ?? [], true),
            default => $day->isSameDay($start),
        };
    }

    /** @return list<string> تاریخ‌های میلادیِ نمونه‌ها در بازه */
    public function datesBetween(PeriodicService $service, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $dates = [];
        for ($day = $from; $day->lte($to); $day = $day->addDay()) {
            if ($this->occursOn($service, $day)) {
                $dates[] = $day->toDateString();
            }
        }

        return $dates;
    }

    public function repeatLabel(PeriodicService $service): string
    {
        return match ($service->repeat) {
            PeriodicService::WEEKLY => 'هر هفته: '.implode('، ', array_map(fn ($d) => self::WEEKDAYS[(int) $d] ?? '', $service->weekdays ?? [])),
            PeriodicService::EVERY_DAYS => 'هر '.Jalali::digits((string) $service->every_days).' روز',
            PeriodicService::MONTHLY => 'هر ماه، از '.Jalali::longDate($service->start_date->toDateString()),
            PeriodicService::DATES => 'روزهای انتخابی: '.implode('، ', array_map(fn (string $d): string => Jalali::longDate($d), array_slice($service->dates ?? [], 0, 3)))
                .(count($service->dates ?? []) > 3 ? ' و '.Jalali::digits(count($service->dates ?? []) - 3).' روز دیگر' : ''),
            default => 'یک‌باره، '.Jalali::longDate($service->start_date->toDateString()),
        };
    }

    /**
     * رویدادهای مشترکِ مجتمع در بازه: نمونه‌های سرویس و شیفت‌های نگهبانی. سرویسی که مدیر نمایشش را خاموش کرده فقط برای
     * گرداننده‌ی سرویس‌ها می‌آید (`$hidden`).
     *
     * @return list<array{id: string, kind: string, date: string, time: string, title: string, subtitle: string|null, url: string}>
     */
    public function events(Complex $complex, CarbonImmutable $from, CarbonImmutable $to, bool $hidden = false): array
    {
        $events = [];

        $services = PeriodicService::query()->where('complex_id', $complex->id)->where('status', PeriodicService::ACTIVE)
            ->when(! $hidden, fn ($q) => $q->where('visible_to_units', true))
            ->whereDate('start_date', '<=', $to->toDateString())
            ->where(fn ($q) => $q->whereNull('end_date')->orWhereDate('end_date', '>=', $from->toDateString()))
            ->get();
        foreach ($services as $service) {
            foreach ($this->datesBetween($service, $from, $to) as $date) {
                $events[] = [
                    'id' => 's'.$service->id.':'.$date, 'kind' => 'service', 'date' => $date, 'time' => $service->start_time,
                    'title' => $service->title, 'subtitle' => $service->categoryLabel(), 'url' => '/services/list',
                ];
            }
        }

        foreach ($this->roster->between($complex, $from, $to) as $shift) {
            $events[] = [
                'id' => 'g'.$shift['guard']->id.':'.$shift['start']->toDateString(), 'kind' => 'shift', 'date' => $shift['start']->toDateString(), 'time' => $shift['start']->format('H:i'),
                'title' => 'نگهبانی: '.$shift['guard']->name, 'subtitle' => 'تا '.$shift['end']->format('H:i'), 'url' => '/guards/list',
            ];
        }

        usort($events, fn (array $a, array $b) => [$a['date'], $a['time']] <=> [$b['date'], $b['time']]);

        return $events;
    }

    /** لحظه‌ی ذخیره‌شده به وقتِ تهران */
    public static function local(\DateTimeInterface $moment): CarbonImmutable
    {
        return CarbonImmutable::instance($moment)->setTimezone(Jalali::zone());
    }

    /** لحظه‌ای به وقتِ تهران، به وقتِ برنامه برای نوشتن و پرسیدن */
    public static function stored(CarbonImmutable $moment): CarbonImmutable
    {
        return $moment->setTimezone((string) config('app.timezone'));
    }

    /** امروز به وقتِ تهران */
    public static function today(): CarbonImmutable
    {
        return CarbonImmutable::now(Jalali::zone())->startOfDay();
    }

    /** نامِ روزِ هفته، کلید همان `dayOfWeek` ِ Carbon (یکشنبه ۰) */
    public const WEEKDAYS = [6 => 'شنبه', 0 => 'یکشنبه', 1 => 'دوشنبه', 2 => 'سه‌شنبه', 3 => 'چهارشنبه', 4 => 'پنجشنبه', 5 => 'جمعه'];
}
