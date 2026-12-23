<?php

namespace App\Services\Operations;

use App\Models\Complex;
use App\Models\GuardShift;
use App\Models\PeriodicService;
use App\Support\Jalali;
use Carbon\CarbonImmutable;

/**
 * برنامه‌ی عملیاتِ مجتمع روی تقویم (۱۴/۶؛ سندِ مدیر ۱۸.۲–۱۸.۳ و ۱۹.۲، سندِ واحد ۶۲–۶۳ و ۶۹).
 *
 * نمونه‌های سرویس **محاسبه** می‌شوند، نه ذخیره: بارگذاریِ تقویم هیچ ردیفی نمی‌سازد و تغییرِ برنامه همان لحظه همه‌جا درست است.
 * سرویسِ متوقف یا پایان‌یافته و شیفتِ لغوشده روی تقویم نیستند. ساعتِ سرویس و تاریخ‌ها به وقتِ تهران‌اند؛ شیفت لحظه است و
 * به وقتِ برنامه ذخیره می‌شود، پس هنگامِ نمایش با `local()` برمی‌گردد.
 */
final class ServiceSchedule
{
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
            PeriodicService::MONTHLY => 'ماهانه، روزِ '.Jalali::date($service->start_date->toDateString(), 'j'),
            default => 'یک‌باره',
        };
    }

    /**
     * رویدادهای مشترکِ مجتمع در بازه: نمونه‌های سرویس و شیفت‌های برقرار.
     *
     * @return list<array{id: string, kind: string, date: string, time: string, title: string, subtitle: string|null, url: string}>
     */
    public function events(Complex $complex, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $events = [];

        $services = PeriodicService::query()->where('complex_id', $complex->id)->where('status', PeriodicService::ACTIVE)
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

        $shifts = GuardShift::query()->where('complex_id', $complex->id)->where('status', GuardShift::SCHEDULED)
            ->whereBetween('starts_at', [self::stored($from->startOfDay()), self::stored($to->endOfDay())])->with('guardMember:id,name')->get();
        foreach ($shifts as $shift) {
            $events[] = [
                'id' => 'g'.$shift->id, 'kind' => 'shift', 'date' => self::local($shift->starts_at)->toDateString(), 'time' => self::local($shift->starts_at)->format('H:i'),
                'title' => 'نگهبانی: '.($shift->guardMember->name ?? '—'), 'subtitle' => $shift->post ?: 'تا '.self::local($shift->ends_at)->format('H:i'), 'url' => '/guards/list',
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
