<?php

namespace App\Services\Operations;

use App\Exceptions\DomainException;
use App\Models\Amenity;
use App\Models\AmenityBooking;
use App\Models\Complex;
use App\Models\User;
use App\Notifications\OperationNotification;
use App\Support\Jalali;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * رزروِ مشاعات (۱۶/۱۰؛ فایلِ اجرایی، بندِ ۲۷): «رزروِ هم‌زمانِ یک بازه‌ی زمانی نباید برای چند نفر موفق شود، مگر اینکه ظرفیتِ
 * تعریف‌شده اجازه دهد».
 *
 * نوبت‌ها ذخیره نمی‌شوند؛ از برنامه‌ی مشاع حساب می‌شوند و فقط رزرو ردیف دارد. پُربودن از **تداخلِ زمانی** است نه از برابریِ
 * شروع، پس عوض‌شدنِ طولِ نوبت رزروهای پیشین را نادیده نمی‌گیرد. دو سدِ هم‌زمانی: قفلِ ردیفِ مشاع، و `seat_key` یکتا.
 */
final class AmenityDesk
{
    public function __construct(private readonly OperationsDesk $desk) {}

    /**
     * نوبت‌های یک روز از برنامه.
     *
     * @return list<array{start: CarbonImmutable, end: CarbonImmutable}>
     */
    public function slotsOn(Amenity $amenity, CarbonImmutable $day): array
    {
        $hours = $amenity->schedule[$day->dayOfWeek] ?? null;
        if ($hours === null) {
            return [];
        }

        $cursor = $day->setTimeFromTimeString($hours['from']);
        // «۲۳:۵۹» در انتخابگرِ ساعت یعنی تا آخرِ شب
        $close = $hours['to'] === '23:59' ? $day->addDay()->startOfDay() : $day->setTimeFromTimeString($hours['to']);

        $slots = [];
        while (($end = $cursor->addMinutes($amenity->slot_minutes))->lte($close)) {
            $slots[] = ['start' => $cursor, 'end' => $end];
            $cursor = $end->addMinutes($amenity->gap_minutes);
        }

        return $slots;
    }

    /**
     * هفت روز از `$from` برای انتخابِ نوبت: هر نوبت با ظرفیتِ مانده و این‌که مالِ خودِ بیننده است یا نه. نامِ دیگران این‌جا
     * نیست؛ مدیر فهرستِ رزروها را جدا دارد.
     *
     * @return list<array{date: string, label: string, weekday: string, slots: list<array{start: string, end: string, left: int, mine: bool, past: bool}>}>
     */
    public function week(Amenity $amenity, User $viewer, CarbonImmutable $from): array
    {
        $bookings = $this->live($amenity, $from, $from->addDays(8));
        $now = ServiceSchedule::local(now());
        $days = [];

        for ($i = 0; $i < 7; $i++) {
            $day = $from->addDays($i);
            $days[] = [
                'date' => $day->toDateString(),
                'label' => Jalali::date($day->toDateString(), 'j F'),
                'weekday' => ServiceSchedule::WEEKDAYS[$day->dayOfWeek],
                'slots' => array_map(function (array $slot) use ($amenity, $bookings, $viewer, $now): array {
                    $taken = $this->overlapping($bookings, $slot['start'], $slot['end']);

                    return [
                        'start' => $slot['start']->format('H:i'),
                        'end' => $slot['end']->format('H:i'),
                        'left' => max(0, $amenity->capacity - $taken->count()),
                        'mine' => $taken->contains('user_id', $viewer->id),
                        'past' => $slot['start']->lte($now),
                    ];
                }, $day->gt($this->lastDay($amenity)) ? [] : $this->slotsOn($amenity, $day)),
            ];
        }

        return $days;
    }

    /** آخرین روزی که اکنون می‌شود رزرو کرد */
    public function lastDay(Amenity $amenity): CarbonImmutable
    {
        return ServiceSchedule::today()->addDays($amenity->advance_days);
    }

    public function book(Complex $complex, Amenity $amenity, User $user, string $date, string $time): AmenityBooking
    {
        $day = CarbonImmutable::parse($date, Jalali::zone())->startOfDay();

        try {
            return DB::transaction(function () use ($complex, $amenity, $user, $day, $time): AmenityBooking {
                // قفل روی خودِ مشاع: دو درخواستِ هم‌زمان پشتِ هم می‌ایستند و دومی رزروِ اولی را می‌بیند
                $row = Amenity::query()->where('complex_id', $complex->id)->whereNull('removed_at')->lockForUpdate()->findOrFail($amenity->id);
                $this->assertOpen($row, $day);

                $slot = collect($this->slotsOn($row, $day))->first(fn (array $s) => $s['start']->format('H:i') === $time);
                if ($slot === null) {
                    throw $this->refuse('این ساعت در برنامه‌ی این مشاع نیست؛ صفحه را دوباره بارگذاری کنید.', 'amenity.no_such_slot');
                }
                if ($slot['start']->lte(ServiceSchedule::local(now()))) {
                    throw $this->refuse('زمان این نوبت گذشته است.', 'amenity.past');
                }

                $taken = $this->overlapping($this->live($row, $day->subDay(), $day->addDays(2)), $slot['start'], $slot['end']);
                if ($taken->contains('user_id', $user->id)) {
                    throw DomainException::conflict('این نوبت را پیش‌تر رزرو کرده‌اید.', 'amenity.already_yours');
                }
                if ($taken->count() >= $row->capacity) {
                    throw DomainException::conflict('این نوبت همین حالا پر شد؛ نوبت دیگری انتخاب کنید.', 'amenity.full');
                }
                $this->assertWithinLimits($row, $user, $day);

                $booking = new AmenityBooking;
                $booking->forceFill([
                    'complex_id' => $complex->id, 'amenity_id' => $row->id, 'user_id' => $user->id,
                    'unit_id' => DB::table('unit_user')->where('user_id', $user->id)->where('complex_id', $complex->id)->where('is_current', true)->orderBy('id')->value('unit_id'),
                    'starts_at' => ServiceSchedule::stored($slot['start']), 'ends_at' => ServiceSchedule::stored($slot['end']),
                    'status' => AmenityBooking::BOOKED, 'seat_key' => $this->freeSeat($row, $slot['start']),
                ])->save();

                return $booking;
            }, attempts: 3);
        } catch (UniqueConstraintViolationException) {
            throw DomainException::conflict('این نوبت همین حالا پر شد؛ نوبت دیگری انتخاب کنید.', 'amenity.full');
        }
    }

    /** لغو با خودِ رزروکننده (تا مهلتِ مشاع) یا مدیر؛ دلیلِ مدیر به رزروکننده می‌رسد */
    public function cancel(Complex $complex, AmenityBooking $booking, User $actor, bool $asManager, ?string $reason): void
    {
        $cancelled = DB::transaction(function () use ($booking, $actor, $asManager, $reason): AmenityBooking {
            $row = AmenityBooking::query()->with('amenity')->lockForUpdate()->findOrFail($booking->id);
            if ($row->status !== AmenityBooking::BOOKED) {
                throw DomainException::conflict('این رزرو پیش‌تر لغو شده است.', 'amenity.already_cancelled');
            }
            if ($row->starts_at->lte(now())) {
                throw $this->refuse('نوبتی که شروع شده لغو نمی‌شود.', 'amenity.started');
            }
            $limit = $row->amenity->cancel_hours ?? 0;
            if (! $asManager && $limit > 0 && $row->starts_at->lte(now()->addHours($limit))) {
                throw $this->refuse('لغو فقط تا '.Jalali::digits((string) $limit).' ساعت قبل از نوبت ممکن است؛ با مدیر هماهنگ کنید.', 'amenity.too_late');
            }
            $this->release($row, $actor, $reason);

            return $row;
        }, attempts: 3);

        if ($cancelled->user_id !== $actor->id) {
            $this->tellCancelled($complex, new Collection([$cancelled]), $reason);
        }
    }

    /** حذفِ مشاع: رزروهای پیشِ رو لغو و رزروکننده‌ها باخبر می‌شوند؛ گذشته می‌ماند */
    public function remove(Complex $complex, Amenity $amenity, User $actor): int
    {
        $upcoming = DB::transaction(function () use ($complex, $amenity, $actor): Collection {
            $row = Amenity::query()->lockForUpdate()->findOrFail($amenity->id);
            $row->forceFill(['removed_at' => now(), 'is_active' => false])->save();
            $bookings = $row->bookings()->with('amenity')->where('status', AmenityBooking::BOOKED)->where('starts_at', '>', now())->get();
            $bookings->each(fn (AmenityBooking $b) => $this->release($b, $actor, 'این مشاع برداشته شد.'));
            $this->desk->log($complex, 'amenity', $row->id, $actor, 'حذف مشاع');

            return $bookings;
        }, attempts: 3);
        $this->tellCancelled($complex, $upcoming->where('user_id', '!=', $actor->id), 'این مشاع برداشته شد.');

        return $upcoming->count();
    }

    /** کسی که از مجتمع رفت نوبتی را از دیگران نمی‌گیرد */
    public static function releaseFor(int $complexId, int $userId): void
    {
        AmenityBooking::withoutGlobalScopes()->where('complex_id', $complexId)->where('user_id', $userId)
            ->where('status', AmenityBooking::BOOKED)->where('starts_at', '>', now())
            ->update(['status' => AmenityBooking::CANCELLED, 'seat_key' => null, 'cancel_reason' => 'پایان عضویت', 'cancelled_at' => now(), 'updated_at' => now()]);
    }

    private function release(AmenityBooking $booking, User $actor, ?string $reason): void
    {
        $booking->forceFill(['status' => AmenityBooking::CANCELLED, 'seat_key' => null, 'cancelled_by' => $actor->id, 'cancel_reason' => $reason, 'cancelled_at' => now()])->save();
    }

    /** @param  Collection<int, AmenityBooking>  $bookings */
    private function tellCancelled(Complex $complex, Collection $bookings, ?string $reason): void
    {
        foreach ($bookings->load('user') as $booking) {
            if ($booking->user !== null) {
                $title = 'رزرو «'.($booking->amenity->name ?? 'مشاع').'» در '.Jalali::dateTime($booking->starts_at).' لغو شد'.($reason ? ': '.$reason : '.');
                $this->desk->notify([$booking->user], new OperationNotification($complex->id, 'booking_cancelled', $title, '/amenities/mine'));
            }
        }
    }

    private function assertOpen(Amenity $amenity, CarbonImmutable $day): void
    {
        if ($amenity->external_url !== null) {
            throw $this->refuse('رزرو این مشاع از سایت خودش انجام می‌شود.', 'amenity.external');
        }
        if (! $amenity->is_active) {
            throw $this->refuse('این مشاع فعلاً رزرو نمی‌پذیرد.', 'amenity.closed');
        }
        if ($day->gt($this->lastDay($amenity))) {
            throw $this->refuse('از '.Jalali::digits((string) $amenity->advance_days).' روز آینده جلوتر نمی‌شود رزرو کرد.', 'amenity.too_early');
        }
    }

    /**
     * «هر فرد در هر هفته یا دو هفته چند روز را می‌تواند رزرو کند»: هیچ پنجره‌ی `limit_period` روزه‌ای بیش از `limit_days` روزِ
     * رزروشده ندارد — پنجره‌ی لغزان، تا رزروِ آخرِ یک هفته و اولِ هفته‌ی بعد سقف را دور نزند.
     */
    private function assertWithinLimits(Amenity $amenity, User $user, CarbonImmutable $day): void
    {
        $span = max(1, (int) $amenity->limit_period);
        $mine = $this->live($amenity, $day->subDays($span), $day->addDays($span + 1))->where('user_id', $user->id)->toBase()
            ->map(fn (AmenityBooking $b) => ServiceSchedule::local($b->starts_at)->toDateString());

        if ($mine->filter(fn (string $d) => $d === $day->toDateString())->count() >= $amenity->slots_per_day) {
            throw $this->refuse('هر نفر در یک روز حداکثر '.Jalali::digits((string) $amenity->slots_per_day).' نوبت می‌گیرد.', 'amenity.day_limit');
        }
        if ($amenity->limit_days === null || $amenity->limit_period === null) {
            return;
        }

        $days = $mine->push($day->toDateString())->unique();
        for ($start = $day->subDays($span - 1); $start->lte($day); $start = $start->addDay()) {
            $end = $start->addDays($span - 1)->toDateString();
            if ($days->filter(fn (string $d) => $d >= $start->toDateString() && $d <= $end)->count() > $amenity->limit_days) {
                throw $this->refuse('هر نفر در هر '.Jalali::digits((string) $span).' روز حداکثر '.Jalali::digits((string) $amenity->limit_days).' روز رزرو می‌کند.', 'amenity.period_limit');
            }
        }
    }

    private function freeSeat(Amenity $amenity, CarbonImmutable $start): string
    {
        $prefix = $amenity->id.':'.ServiceSchedule::stored($start)->format('YmdHi').':';
        $used = AmenityBooking::query()->where('seat_key', 'like', $prefix.'%')->pluck('seat_key')->all();
        for ($seat = 1; in_array($prefix.$seat, $used, true); $seat++);

        return $prefix.$seat;
    }

    /** @return Collection<int, AmenityBooking> رزروهای زنده‌ای که با این بازه تماس دارند */
    private function live(Amenity $amenity, CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        return AmenityBooking::query()->where('amenity_id', $amenity->id)->where('status', AmenityBooking::BOOKED)
            ->where('starts_at', '<', ServiceSchedule::stored($to))->where('ends_at', '>', ServiceSchedule::stored($from))->get();
    }

    /**
     * @param  Collection<int, AmenityBooking>  $bookings
     * @return Collection<int, AmenityBooking>
     */
    private function overlapping(Collection $bookings, CarbonImmutable $start, CarbonImmutable $end): Collection
    {
        return $bookings->filter(fn (AmenityBooking $b) => $b->starts_at->lt($end) && $b->ends_at->gt($start));
    }

    private function refuse(string $message, string $code): DomainException
    {
        return DomainException::invalid($message, $code);
    }
}
